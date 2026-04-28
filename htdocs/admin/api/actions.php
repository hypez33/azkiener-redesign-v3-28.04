<?php
/**
 * Admin API Actions
 * Handles AJAX requests from the admin panel
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/admin_auth.php';
require_once dirname(__DIR__, 2) . '/lib/admin_dashboard.php';

admin_security_headers();
header('Content-Type: application/json; charset=utf-8');

// Require authentication
if (!admin_is_authenticated()) {
    http_response_code(401);
    echo json_encode(['error' => 'Nicht autorisiert']);
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true) ?? [];

// Verify CSRF token
if (empty($input['csrf_token']) || !admin_verify_csrf($input['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Ungültiger Sicherheitstoken. Bitte laden Sie die Seite neu.']);
    exit;
}

$action = $input['action'] ?? '';

function admin_action_rate_limit(string $action, int $minIntervalSeconds): array
{
    $minIntervalSeconds = max(0, $minIntervalSeconds);
    if ($minIntervalSeconds === 0) {
        return ['ok' => true, 'wait' => 0];
    }

    $key = '_rate_' . $action;
    $now = time();
    $last = isset($_SESSION[$key]) && is_numeric($_SESSION[$key]) ? (int)$_SESSION[$key] : 0;
    $wait = ($last > 0) ? ($minIntervalSeconds - ($now - $last)) : 0;
    if ($wait > 0) {
        return ['ok' => false, 'wait' => $wait];
    }
    $_SESSION[$key] = $now;
    return ['ok' => true, 'wait' => 0];
}

switch ($action) {
    case 'clear_cache':
        $rl = admin_action_rate_limit($action, 15);
        if (!$rl['ok']) {
            echo json_encode(['success' => false, 'error' => 'Bitte warten Sie kurz (' . (int)$rl['wait'] . 's).']);
            break;
        }
        $result = admin_clear_cache();
        echo json_encode($result);
        break;
        
    case 'refresh_vehicles':
        $rl = admin_action_rate_limit($action, 20);
        if (!$rl['ok']) {
            echo json_encode(['success' => false, 'error' => 'Bitte warten Sie kurz (' . (int)$rl['wait'] . 's).']);
            break;
        }

        $lockFile = admin_storage_path('inventory_sync.lock');
        $lockDir = dirname($lockFile);
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true)) {
            echo json_encode(['success' => false, 'error' => 'Storage nicht verfügbar']);
            break;
        }
        $fp = fopen($lockFile, 'c+');
        if (!$fp) {
            echo json_encode(['success' => false, 'error' => 'Konnte Lockfile nicht öffnen']);
            break;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            echo json_encode(['success' => false, 'error' => 'Sync bereits aktiv']);
            fclose($fp);
            break;
        }

        try {
            $result = admin_refresh_vehicles();
            echo json_encode($result);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
        break;

    case 'sync_mobile_de_stats':
        $rl = admin_action_rate_limit($action, 60);
        if (!$rl['ok']) {
            echo json_encode(['success' => false, 'error' => 'Bitte warten Sie kurz (' . (int)$rl['wait'] . 's).']);
            break;
        }
        require_once dirname(__DIR__, 2) . '/lib/mobile_de_stats.php';

        $lockFile = admin_storage_path('mobile_de_sync.lock');
        $lockDir = dirname($lockFile);
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0775, true)) {
            echo json_encode(['success' => false, 'error' => 'Storage nicht verfügbar']);
            break;
        }
        $fp = fopen($lockFile, 'c+');
        if (!$fp) {
            echo json_encode(['success' => false, 'error' => 'Konnte Lockfile nicht öffnen']);
            break;
        }

        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            echo json_encode(['success' => false, 'error' => 'Sync bereits aktiv']);
            fclose($fp);
            break;
        }

        try {
            $result = mobile_de_sync_all_vehicles(true);
            if (!$result['success'] && empty($result['error']) && !empty($result['errors'][0])) {
                $result['error'] = $result['errors'][0];
            }
            admin_log('mobile_de_sync_manual', $result);
            echo json_encode($result);
        } catch (\Throwable $e) {
            admin_log('mobile_de_sync_manual_error', ['error' => $e->getMessage()]);
            echo json_encode(['success' => false, 'error' => 'Sync fehlgeschlagen']);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
        break;
        
    case 'block_slot':
        $date = $input['date'] ?? '';
        $time = $input['time'] ?? '';
        $duration = (int)($input['duration'] ?? 60);
        $reason = trim($input['reason'] ?? '');
        
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            echo json_encode(['success' => false, 'error' => 'Ungültiges Datum']);
            break;
        }
        
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
            echo json_encode(['success' => false, 'error' => 'Ungültige Uhrzeit']);
            break;
        }
        
        $result = admin_block_slot($date, $time, $duration, $reason);
        echo json_encode($result);
        break;
        
    case 'unblock_slot':
        $id = $input['id'] ?? '';
        
        if (empty($id)) {
            echo json_encode(['success' => false, 'error' => 'ID erforderlich']);
            break;
        }
        
        $result = admin_unblock_slot($id);
        echo json_encode($result);
        break;
        
    case 'cancel_appointment':
        $id = $input['id'] ?? '';
        
        if (empty($id)) {
            echo json_encode(['success' => false, 'error' => 'Buchungs-ID erforderlich']);
            break;
        }
        
        $result = admin_cancel_appointment($id);
        echo json_encode($result);
        break;
        
    case 'get_stats':
        $stats = [
            'visitors' => admin_get_visitor_stats(),
            'appointments' => admin_get_appointments(10),
            'contacts' => admin_get_contact_submissions(10),
            'newsletter' => admin_get_newsletter_unsubscribes()
        ];
        echo json_encode(['success' => true, 'data' => $stats]);
        break;
        
    case 'get_activity_log':
        $limit = min((int)($input['limit'] ?? 50), 200);
        $log = admin_get_activity_log($limit);
        echo json_encode(['success' => true, 'data' => $log]);
        break;
        
    case 'mark_contact_read':
        $id = $input['id'] ?? '';
        if (!db_available() || !db()) {
            echo json_encode(['success' => false, 'error' => 'Datenbank nicht verfügbar']);
            break;
        }
        if (!is_numeric($id)) {
            echo json_encode(['success' => false, 'error' => 'Ungültige ID']);
            break;
        }
        $id = (int)$id;
        db_exec('UPDATE contacts SET read = 1, read_at = :read_at, read_by = :read_by WHERE id = :id', [
            'read_at' => gmdate('c'),
            'read_by' => $_SESSION['admin_username'] ?? 'admin',
            'id' => $id,
        ]);
        admin_log('contact_marked_read', ['id' => $id]);
        echo json_encode(['success' => true]);
        break;

    case 'delete_contact':
        $payloadId = trim((string)($input['id'] ?? ''));
        if (!db_available() || !db()) {
            echo json_encode(['success' => false, 'error' => 'Datenbank nicht verfügbar']);
            break;
        }
        if (!is_numeric($payloadId)) {
            echo json_encode(['success' => false, 'error' => 'Ungültige ID']);
            break;
        }
        $id = (int)$payloadId;
        db_exec('UPDATE contacts SET deleted = 1, deleted_at = :deleted_at, deleted_by = :deleted_by WHERE id = :id', [
            'deleted_at' => gmdate('c'),
            'deleted_by' => $_SESSION['admin_username'] ?? 'admin',
            'id' => $id,
        ]);
        admin_log('contact_archived', ['id' => $id, 'archived_by' => $_SESSION['admin_username'] ?? 'admin']);
        echo json_encode(['success' => true]);
        break;

    case 'restore_contact':
        $payloadId = trim((string)($input['id'] ?? ''));
        if (!db_available() || !db()) {
            echo json_encode(['success' => false, 'error' => 'Datenbank nicht verfügbar']);
            break;
        }
        if (!is_numeric($payloadId)) {
            echo json_encode(['success' => false, 'error' => 'Ungültige ID']);
            break;
        }
        $id = (int)$payloadId;
        db_exec('UPDATE contacts SET deleted = 0, deleted_at = NULL, deleted_by = NULL WHERE id = :id', [
            'id' => $id,
        ]);
        admin_log('contact_restored', ['id' => $id, 'restored_by' => $_SESSION['admin_username'] ?? 'admin']);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unbekannte Aktion']);
}
