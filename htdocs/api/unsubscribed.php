<?php
declare(strict_types=1);

require __DIR__ . '/../lib/unsubscribe_utils.php';

unsub_send_security_headers();
header('Cache-Control: no-store');

function unsub_remove_email(string $email, string $jsonPath): bool
{
    $email = strtolower($email);
    if (db_available() && db()) {
        $exists = db_one('SELECT email FROM newsletter_unsubscribes WHERE email = :email', ['email' => $email]);
        if (!$exists) {
            return false;
        }
        db_exec('DELETE FROM newsletter_unsubscribes WHERE email = :email', ['email' => $email]);
        return true;
    }
    unsub_set_last_error('db_unavailable');
    return false;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$config = unsub_get_config();
$jsonPath = $config['unsub_json_path'];
$secret = $config['unsub_secret'];
$ttl = (int) $config['api_sig_ttl_seconds'];

$params = array_change_key_case($_GET, CASE_LOWER);
$tsParam = $params['ts'] ?? null;
$sig = isset($params['sig']) ? trim((string) $params['sig']) : '';
$scope = isset($params['scope']) ? strtolower(trim((string) $params['scope'])) : 'list';
if (!in_array($scope, ['list', 'update', 'add', 'remove'], true)) {
    unsub_send_json(400, ['error' => 'invalid_scope']);
}

if ($tsParam === null || !preg_match('/^\d+$/', (string) $tsParam)) {
    unsub_send_json(400, ['error' => 'invalid_timestamp']);
}

$timestamp = (int) $tsParam;
$now = unsub_now();
if ($ttl > 0 && abs($now - $timestamp) > $ttl) {
    unsub_send_json(401, ['error' => 'signature_expired']);
}

if ($sig === '') {
    unsub_send_json(401, ['error' => 'missing_signature']);
}

if ($scope === 'list') {
    if ($method !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit;
    }
    $expectedSig = hash_hmac('sha256', $scope . '|' . $timestamp, $secret);
    if (!unsub_hash_equals($expectedSig, $sig)) {
        unsub_send_json(403, ['error' => 'invalid_signature']);
    }

    $emails = unsub_load_emails($jsonPath);
    unsub_send_json(200, ['count' => count($emails), 'emails' => $emails]);
}

if ($scope === 'update') {
    if ($method !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit;
    }
    $expectedSig = hash_hmac('sha256', $scope . '|' . $timestamp, $secret);
    if (!unsub_hash_equals($expectedSig, $sig)) {
        unsub_send_json(403, ['error' => 'invalid_signature']);
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '', true);
    if (!is_array($payload)) {
        unsub_send_json(400, ['error' => 'invalid_payload']);
    }

    $emails = [];
    $isList = array_keys($payload) === range(0, count($payload) - 1);
    if ($isList) {
        foreach ($payload as $value) {
            if (!is_string($value)) {
                continue;
            }
            $normalized = unsub_normalize_email($value);
            if ($normalized !== null) {
                $emails[] = $normalized;
            }
        }
    } else {
        foreach ($payload as $key => $value) {
            if (!is_string($key) || !$value) {
                continue;
            }
            $normalized = unsub_normalize_email($key);
            if ($normalized !== null) {
                $emails[] = $normalized;
            }
        }
    }

    $emails = array_values(array_unique($emails));
    unsub_write_emails($jsonPath, $emails);
    if (unsub_get_last_error() === 'db_unavailable') {
        unsub_send_json(503, ['error' => 'db_unavailable']);
    }
    unsub_send_json(200, ['count' => count($emails), 'updated' => true]);
}

$email = unsub_normalize_email($params['email'] ?? null);
if ($email === null) {
    unsub_send_json(400, ['error' => 'invalid_email']);
}

if ($method !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$expectedSig = hash_hmac('sha256', $scope . '|' . $email . '|' . $timestamp, $secret);
if (!unsub_hash_equals($expectedSig, $sig)) {
    unsub_send_json(403, ['error' => 'invalid_signature']);
}

if ($scope === 'add') {
    $added = unsub_add_email($email, $jsonPath);
    if (unsub_get_last_error() === 'db_unavailable') {
        unsub_send_json(503, ['error' => 'db_unavailable']);
    }
    unsub_send_json(200, ['added' => $added, 'email' => $email]);
}

$removed = unsub_remove_email($email, $jsonPath);
if (unsub_get_last_error() === 'db_unavailable') {
    unsub_send_json(503, ['error' => 'db_unavailable']);
}
unsub_send_json(200, ['removed' => $removed, 'email' => $email]);
