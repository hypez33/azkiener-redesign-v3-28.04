<?php
/**
 * Admin Dashboard Data Functions
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once __DIR__ . '/admin_auth.php';

/**
 * Get base storage path
 */
function admin_storage_path(string $subdir = ''): string
{
    $base = dirname(__DIR__, 2) . '/storage';
    return $subdir ? $base . '/' . ltrim($subdir, '/') : $base;
}

/**
 * Get visitor statistics
 */
function admin_get_visitor_stats(): array
{
    $visitorDir = admin_storage_path('visitors');
    
    $stats = [
        'today' => 0,
        'yesterday' => 0,
        'this_week' => 0,
        'this_month' => 0,
        'total' => 0,
        'by_day' => [],
        'by_page' => [],
        'recent' => []
    ];
    
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $monthStart = date('Y-m-01');
    $thirtyDaysAgo = date('Y-m-d', strtotime('-30 days'));
    
    // Read visitor log files
    if (is_dir($visitorDir)) {
        $files = glob($visitorDir . '/visitors_*.json') ?: [];
        
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $entries = json_decode($content, true) ?? [];
            
            foreach ($entries as $entry) {
                $date = $entry['date'] ?? '';
                $stats['total']++;
                
                if ($date === $today) {
                    $stats['today']++;
                }
                if ($date === $yesterday) {
                    $stats['yesterday']++;
                }
                if ($date >= $weekStart) {
                    $stats['this_week']++;
                }
                if ($date >= $monthStart) {
                    $stats['this_month']++;
                }
                
                // Group by day (last 30 days)
                if ($date >= $thirtyDaysAgo) {
                    $stats['by_day'][$date] = ($stats['by_day'][$date] ?? 0) + 1;
                }
                
                // Group by page
                $page = $entry['page'] ?? 'unknown';
                $stats['by_page'][$page] = ($stats['by_page'][$page] ?? 0) + 1;
            }
        }
    }
    
    // Legacy counter (used by public tracker)
    $visitsFile = admin_storage_path('visits.json');
    if (file_exists($visitsFile)) {
        $counter = json_decode(file_get_contents($visitsFile), true) ?? [];
        $days = $counter['days'] ?? [];
        
        foreach ($days as $date => $count) {
            $count = (int)$count;
            $stats['total'] += $count;
            
            if ($date === $today) {
                $stats['today'] += $count;
            }
            if ($date === $yesterday) {
                $stats['yesterday'] += $count;
            }
            if ($date >= $weekStart) {
                $stats['this_week'] += $count;
            }
            if ($date >= $monthStart) {
                $stats['this_month'] += $count;
            }
            
            if ($date >= $thirtyDaysAgo) {
                $stats['by_day'][$date] = ($stats['by_day'][$date] ?? 0) + $count;
            }
        }
        
        if (isset($counter['total'])) {
            $stats['total'] = max($stats['total'], (int)$counter['total']);
        }
    }
    
    // Alternative: Read from counter file if exists
    $counterFile = admin_storage_path('besucher.json');
    if (file_exists($counterFile)) {
        $counter = json_decode(file_get_contents($counterFile), true) ?? [];
        if (isset($counter['total'])) {
            $stats['total'] = max($stats['total'], $counter['total']);
        }
        if (isset($counter['today_count'])) {
            $stats['today'] = max($stats['today'], $counter['today_count']);
        }
    }
    
    // Sort aggregated data
    ksort($stats['by_day']);
    
    // Sort by_page by count
    arsort($stats['by_page']);
    $stats['by_page'] = array_slice($stats['by_page'], 0, 10, true);
    
    return $stats;
}

/**
 * Get contact form submissions
 */
function admin_get_contact_submissions(int $limit = 50): array
{
    $contactDir = admin_storage_path('contact');
    $archiveFile = admin_storage_path('contact_archive.json');
    $submissions = [];
    
    // Load archived IDs for log entries
    $archivedLogIds = [];
    if (file_exists($archiveFile)) {
        $archivedLogIds = json_decode(file_get_contents($archiveFile), true) ?? [];
        $archivedLogIds = array_flip($archivedLogIds); // Use as a hash map for faster lookups
    }

    if (!is_dir($contactDir)) {
        $contactDir = dirname(__DIR__, 2) . '/storage/contact';
    }
    
    $seen = []; // For deduplication

    if (is_dir($contactDir)) {
        $files = glob($contactDir . '/*.json');
        rsort($files);
        
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $data = json_decode($content, true);
            
            if ($data) {
                // Skip soft-deleted entries
                if (!empty($data['deleted'])) {
                    continue;
                }

                $data['_file'] = basename($file);
                $submissions[] = $data;

                $key = crc32(strtolower(trim($data['email'] ?? '')) . ':' . trim($data['message'] ?? ''));
                $seen[$key] = true;
            }
        }
    }
    
    $logFile = dirname(__DIR__, 2) . '/storage/mail.log';
    if (is_file($logFile)) {
        $logLines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $logLines = array_reverse($logLines);

        foreach ($logLines as $line) {
            if (!str_contains($line, 'SMTP Versand erfolgreich')) continue;
            if (!preg_match('/^\[([^\]]+)\]/', $line, $m)) continue;
            
            $timestamp = $m[1];
            $jsonStart = strpos($line, '{');
            if ($jsonStart === false) continue;
            
            $payload = json_decode(substr($line, $jsonStart), true);
            if (!is_array($payload)) continue;
            
            $name = ''; $email = ''; $phone = ''; $message = '';
            $debug = $payload['debug'] ?? [];
            $debugText = is_array($debug) ? implode("\n", $debug) : (string)$debug;
            $lines_p = preg_split('/\r?\n/', $debugText) ?: [];
            $cleanLines = [];
            foreach ($lines_p as $ln) {
                $ln = preg_replace('/^\[\d+\]\s*CLIENT\s*->\s*SERVER:\s*/', '', $ln);
                if ($ln === '' || $ln === '.' || preg_match('/^--b1=/', $ln) || preg_match('/^Content-Type:/i', $ln) || preg_match('/^Content-Transfer-Encoding:/i', $ln)) continue;
                $cleanLines[] = $ln;
            }
            $cleanText = trim(implode("\n", $cleanLines));
            $plainText = strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $cleanText));
            
            if (preg_match('/Name:\s*(.+)/i', $plainText, $mm)) $name = trim($mm[1]);
            if (preg_match('/E-?Mail:\s*([^\s<>]+)/i', $plainText, $mm)) $email = trim($mm[1]);
            elseif (!empty($payload['replyTo'])) $email = trim((string)$payload['replyTo']);
            if (preg_match('/Telefon:\s*(.+)/i', $plainText, $mm)) $phone = trim($mm[1]);
            if (preg_match('/Nachricht:\s*(.+?)(?:\n{2,}|Seite:|$)/is', $plainText, $mm)) $message = trim($mm[1]);

            // Deduplication check against JSON files
            $key = crc32(strtolower(trim($email)) . ':' . trim($message));
            if (isset($seen[$key])) continue;

            // Generate a stable ID for the log entry to check if it's archived
            $logEntryId = md5(($timestamp ?? '') . ($email ?? '') . ($message ?? ''));
            if (isset($archivedLogIds[$logEntryId])) {
                continue;
            }
            
            $submissions[] = [
                'name' => $name ?: 'Unbekannt',
                'email' => $email,
                'phone' => $phone,
                'message' => $message,
                'subject' => 'anfrage',
                'timestamp' => $timestamp,
                'read' => isset($archivedLogIds[$logEntryId]), // Archived items can be considered "read"
                '_source' => 'mail.log',
                '_log_id' => $logEntryId,
            ];
        }
    }
    
    usort($submissions, function($a, $b) {
        $tsA = isset($a['timestamp']) ? strtotime($a['timestamp']) : 0;
        $tsB = isset($b['timestamp']) ? strtotime($b['timestamp']) : 0;
        return $tsB <=> $tsA;
    });

    $total = count($submissions);
    $unread = 0;
    foreach ($submissions as $sub) {
        if (empty($sub['read'])) {
            $unread++;
        }
    }
    
    return [
        'items' => array_slice($submissions, 0, $limit),
        'total' => $total,
        'unread' => $unread
    ];
}

/**
 * Get appointment bookings
 */
function admin_get_appointments(int $limit = 50): array
{
    $bookingsFile = admin_storage_path('appointments/bookings.json');
    
    if (!file_exists($bookingsFile)) {
        return ['items' => [], 'total' => 0, 'upcoming' => 0, 'today' => 0];
    }
    
    $content = file_get_contents($bookingsFile);
    $bookings = json_decode($content, true) ?? [];
    
    // Sort by date (newest first for display, but count upcoming)
    usort($bookings, function($a, $b) {
        $dateA = ($a['date'] ?? '') . ' ' . ($a['time'] ?? '');
        $dateB = ($b['date'] ?? '') . ' ' . ($b['time'] ?? '');
        return $dateB <=> $dateA;
    });
    
    $today = date('Y-m-d');
    $todayCount = 0;
    $upcomingCount = 0;
    
    foreach ($bookings as $booking) {
        $date = $booking['date'] ?? '';
        $status = $booking['status'] ?? 'confirmed';
        
        if ($status === 'cancelled') {
            continue;
        }
        
        if ($date === $today) {
            $todayCount++;
        }
        if ($date >= $today) {
            $upcomingCount++;
        }
    }
    
    return [
        'items' => array_slice($bookings, 0, $limit),
        'total' => count($bookings),
        'upcoming' => $upcomingCount,
        'today' => $todayCount
    ];
}

/**
 * Get blocked time slots
 */
function admin_get_blocked_slots(): array
{
    $blockedFile = admin_storage_path('appointments/blocked_slots.json');
    
    if (!file_exists($blockedFile)) {
        return [];
    }
    
    $content = file_get_contents($blockedFile);
    return json_decode($content, true) ?? [];
}

/**
 * Block a time slot
 */
function admin_block_slot(string $date, string $time, int $duration, string $reason = ''): array
{
    $blockedFile = admin_storage_path('appointments/blocked_slots.json');
    $dir = dirname($blockedFile);
    
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    
    $blocked = [];
    if (file_exists($blockedFile)) {
        $blocked = json_decode(file_get_contents($blockedFile), true) ?? [];
    }
    
    $id = 'BLOCK-' . strtoupper(bin2hex(random_bytes(4)));
    
    $newSlot = [
        'id' => $id,
        'date' => $date,
        'time' => $time,
        'duration' => $duration,
        'reason' => $reason,
        'created_at' => date('c'),
        'created_by' => $_SESSION['admin_username'] ?? 'admin'
    ];
    
    $blocked[] = $newSlot;
    
    file_put_contents($blockedFile, json_encode($blocked, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    admin_log('slot_blocked', $newSlot);
    
    return ['success' => true, 'slot' => $newSlot];
}

/**
 * Unblock a time slot
 */
function admin_unblock_slot(string $id): array
{
    $blockedFile = admin_storage_path('appointments/blocked_slots.json');
    
    if (!file_exists($blockedFile)) {
        return ['success' => false, 'error' => 'Keine blockierten Slots gefunden'];
    }
    
    $blocked = json_decode(file_get_contents($blockedFile), true) ?? [];
    $found = false;
    
    foreach ($blocked as $key => $slot) {
        if (($slot['id'] ?? '') === $id) {
            unset($blocked[$key]);
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        return ['success' => false, 'error' => 'Slot nicht gefunden'];
    }
    
    $blocked = array_values($blocked);
    file_put_contents($blockedFile, json_encode($blocked, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    admin_log('slot_unblocked', ['id' => $id]);
    
    return ['success' => true];
}

/**
 * Cancel an appointment
 */
function admin_cancel_appointment(string $id): array
{
    $bookingsFile = admin_storage_path('appointments/bookings.json');
    
    if (!file_exists($bookingsFile)) {
        return ['success' => false, 'error' => 'Keine Buchungen gefunden'];
    }
    
    $bookings = json_decode(file_get_contents($bookingsFile), true) ?? [];
    $found = false;
    
    foreach ($bookings as &$booking) {
        if (($booking['id'] ?? '') === $id) {
            $booking['status'] = 'cancelled';
            $booking['cancelled_at'] = date('c');
            $booking['cancelled_by'] = $_SESSION['admin_username'] ?? 'admin';
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        return ['success' => false, 'error' => 'Buchung nicht gefunden'];
    }
    
    file_put_contents($bookingsFile, json_encode($bookings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    admin_log('appointment_cancelled', ['id' => $id]);
    
    return ['success' => true];
}

/**
 * Get newsletter unsubscribes
 */
function admin_get_newsletter_unsubscribes(): array
{
    $unsubFile = admin_storage_path('newsletter/unsubscribes.json');
    
    if (!file_exists($unsubFile)) {
        // Try configured unsubscribe JSON from app_config
        $configFile = dirname(__DIR__, 2) . '/config/app_config.json';
        if (file_exists($configFile)) {
            $appConfig = json_decode(file_get_contents($configFile), true) ?? [];
            $configPath = $appConfig['unsub_json_path'] ?? '';
            if (is_string($configPath) && $configPath !== '') {
                $candidate = $configPath;
                if (!preg_match('#^([A-Za-z]:[\\\\/]|/)#', $candidate)) {
                    $candidate = dirname(__DIR__, 2) . '/' . ltrim($candidate, '/');
                }
                $candidate = str_replace('\\', '/', $candidate);
                if (file_exists($candidate)) {
                    $unsubFile = $candidate;
                }
            }
        }
    }
    
    if (!file_exists($unsubFile)) {
        $fallback = dirname(__DIR__) . '/newsletter_abmeldungen.json';
        if (file_exists($fallback)) {
            $unsubFile = $fallback;
        }
    }
    
    if (!file_exists($unsubFile)) {
        return ['items' => [], 'total' => 0];
    }
    
    $content = file_get_contents($unsubFile);
    $data = json_decode($content, true) ?? [];
    
    // Handle both array formats
    if (isset($data['unsubscribes'])) {
        $items = $data['unsubscribes'];
    } else {
        $items = $data;
    }

    // Normalize string entries to associative arrays
    $items = array_map(function ($item) use ($unsubFile) {
        if (is_string($item)) {
            return [
                'email' => $item,
                'timestamp' => date('c', @filemtime($unsubFile) ?: time())
            ];
        }
        return $item;
    }, $items);
    
    // Sort by date (newest first)
    usort($items, function($a, $b) {
        $dateA = $a['timestamp'] ?? $a['date'] ?? '';
        $dateB = $b['timestamp'] ?? $b['date'] ?? '';
        return $dateB <=> $dateA;
    });
    
    return [
        'items' => $items,
        'total' => count($items)
    ];
}

/**
 * Clear cache
 */
function admin_clear_cache(): array
{
    $cacheDir = admin_storage_path('cache');
    $cleared = 0;
    
    if (is_dir($cacheDir)) {
        $files = glob($cacheDir . '/*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
                $cleared++;
            }
        }
    }
    
    // Clear main inventory cache files used by the site
    $cacheFiles = array_unique([
        dirname(__DIR__, 2) . '/storage/cache.json',
        dirname(__DIR__) . '/storage/cache.json',
    ]);

    foreach ($cacheFiles as $base) {
        foreach (['', '.bak', '.lock'] as $suffix) {
            $file = $base . $suffix;
            if (is_file($file) && @unlink($file)) {
                $cleared++;
            }
        }
    }
    
    // Also clear any PHP opcache if available
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    
    admin_log('cache_cleared', ['files' => $cleared]);
    
    return ['success' => true, 'cleared' => $cleared];
}

/**
 * Refresh vehicle data from mobile.de API
 */
function admin_refresh_vehicles(): array
{
    $flagFile = admin_storage_path('cache/vehicle_refresh_requested');
    file_put_contents($flagFile, date('c'));
    
    // Try to trigger a refresh directly using the shared utils
    $utilsFile = __DIR__ . '/utils.php';
    if (file_exists($utilsFile)) {
        require_once $utilsFile;
    }
    
    if (function_exists('get_inventory_cached')) {
        try {
            $result = get_inventory_cached(true);
            $count = is_array($result['data'] ?? null) ? count($result['data']) : 0;
            
            admin_log('vehicle_refresh_requested', ['count' => $count]);
            
            return [
                'success' => true,
                'message' => 'Fahrzeugdaten wurden aktualisiert.',
                'count' => $count
            ];
        } catch (\Throwable $e) {
            admin_log('vehicle_refresh_failed', ['error' => $e->getMessage()]);
            
            return [
                'success' => false,
                'error' => 'Aktualisierung fehlgeschlagen: ' . $e->getMessage()
            ];
        }
    }
    
    admin_log('vehicle_refresh_requested');
    
    return [
        'success' => true,
        'message' => 'Aktualisierungs-Anfrage wurde gespeichert. Die Fahrzeuge werden beim nächsten Seitenaufruf aktualisiert.'
    ];
}

/**
 * Calculate size of a file or directory (non-recursive for performance on flat caches)
 */
function admin_path_size(string $path): int
{
    if (!file_exists($path)) {
        return 0;
    }
    if (is_file($path)) {
        return (int)filesize($path);
    }
    
    $size = 0;
    $items = scandir($path);
    if ($items === false) {
        return 0;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $full = $path . DIRECTORY_SEPARATOR . $item;
        if (is_file($full)) {
            $size += (int)filesize($full);
        }
    }
    return $size;
}

/**
 * Get system information
 */
function admin_get_system_info(): array
{
    $cacheCandidates = array_unique([
        admin_storage_path('cache'),
        admin_storage_path('img'), // image cache inside storage
        dirname(__DIR__, 2) . '/storage/cache.json',
        dirname(__DIR__) . '/storage/cache.json',
        dirname(__DIR__, 2) . '/storage/img',
        dirname(__DIR__) . '/storage/img'
    ]);
    
    $cacheSize = 0;
    foreach ($cacheCandidates as $path) {
        $cacheSize += admin_path_size($path);
    }
    
    return [
        'php_version' => PHP_VERSION,
        'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
        'disk_free' => disk_free_space('/'),
        'disk_total' => disk_total_space('/'),
        'cache_size' => $cacheSize,
        'memory_limit' => ini_get('memory_limit'),
        'max_execution_time' => ini_get('max_execution_time'),
        'upload_max_filesize' => ini_get('upload_max_filesize')
    ];
}

/**
 * Inventory Sync Status (aus storage/cache.json meta.sync)
 *
 * @return array<string,mixed>
 */
function admin_get_inventory_sync_status(): array
{
    $candidates = array_unique([
        admin_storage_path('cache.json'),
        dirname(__DIR__, 2) . '/storage/cache.json',
        dirname(__DIR__) . '/storage/cache.json',
    ]);

    $file = null;
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            $file = $candidate;
            break;
        }
    }

    $default = [
        'file' => $file,
        'cache_ts' => null,
        'cache_age_sec' => null,
        'run_id' => null,
        'last_success_run_id' => null,
        'last_error_run_id' => null,
        'last_run_at' => null,
        'last_success_at' => null,
        'last_error_at' => null,
        'last_error' => null,
        'last_error_code' => null,
        'duration_ms' => null,
        'fetched' => null,
        'output' => null,
        'added' => null,
        'reactivated' => null,
        'missing' => null,
        'marked_inactive' => null,
        'inactive_total' => null,
        'hard_deleted' => null,
        'backoff_until_ts' => null,
        'retry_after_ts' => null,
        'consecutive_failures' => null,
        'empty_fetch_streak' => null,
    ];

    if ($file === null) {
        return $default;
    }

    $raw = @file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return $default;
    }

    $ts = isset($json['ts']) && is_numeric($json['ts']) ? (int)$json['ts'] : null;
    $sync = is_array($json['meta']['sync'] ?? null) ? $json['meta']['sync'] : [];

    $out = $default;
    $out['cache_ts'] = $ts;
    $out['cache_age_sec'] = $ts !== null ? (max(0, time() - $ts)) : null;
    $out['run_id'] = isset($sync['run_id']) ? (string)$sync['run_id'] : null;
    $out['last_success_run_id'] = isset($sync['last_success_run_id']) ? (string)$sync['last_success_run_id'] : null;
    $out['last_error_run_id'] = isset($sync['last_error_run_id']) ? (string)$sync['last_error_run_id'] : null;
    $out['last_run_at'] = isset($sync['last_run_at']) ? (string)$sync['last_run_at'] : null;
    $out['last_success_at'] = isset($sync['last_success_at']) ? (string)$sync['last_success_at'] : null;
    $out['last_error_at'] = isset($sync['last_error_at']) ? (string)$sync['last_error_at'] : null;
    $out['last_error'] = isset($sync['last_error']) ? (string)$sync['last_error'] : null;
    $out['last_error_code'] = isset($sync['last_error_code']) && is_numeric($sync['last_error_code']) ? (int)$sync['last_error_code'] : null;
    $out['duration_ms'] = isset($sync['duration_ms']) && is_numeric($sync['duration_ms']) ? (int)$sync['duration_ms'] : null;
    $out['fetched'] = isset($sync['fetched']) && is_numeric($sync['fetched']) ? (int)$sync['fetched'] : null;
    $out['output'] = isset($sync['output']) && is_numeric($sync['output']) ? (int)$sync['output'] : null;
    $out['added'] = isset($sync['added']) && is_numeric($sync['added']) ? (int)$sync['added'] : null;
    $out['reactivated'] = isset($sync['reactivated']) && is_numeric($sync['reactivated']) ? (int)$sync['reactivated'] : null;
    $out['missing'] = isset($sync['missing']) && is_numeric($sync['missing']) ? (int)$sync['missing'] : null;
    $out['marked_inactive'] = isset($sync['marked_inactive']) && is_numeric($sync['marked_inactive']) ? (int)$sync['marked_inactive'] : null;
    $out['inactive_total'] = isset($sync['inactive_total']) && is_numeric($sync['inactive_total']) ? (int)$sync['inactive_total'] : null;
    $out['hard_deleted'] = isset($sync['hard_deleted']) && is_numeric($sync['hard_deleted']) ? (int)$sync['hard_deleted'] : null;
    $out['backoff_until_ts'] = isset($sync['backoff_until_ts']) && is_numeric($sync['backoff_until_ts'])
        ? (int)$sync['backoff_until_ts']
        : (isset($sync['retry_after_ts']) && is_numeric($sync['retry_after_ts']) ? (int)$sync['retry_after_ts'] : null);
    $out['retry_after_ts'] = isset($sync['retry_after_ts']) && is_numeric($sync['retry_after_ts']) ? (int)$sync['retry_after_ts'] : null;
    $out['consecutive_failures'] = isset($sync['consecutive_failures']) && is_numeric($sync['consecutive_failures']) ? (int)$sync['consecutive_failures'] : null;
    $out['empty_fetch_streak'] = isset($sync['empty_fetch_streak']) && is_numeric($sync['empty_fetch_streak']) ? (int)$sync['empty_fetch_streak'] : null;

    return $out;
}

/**
 * Get activity log
 */
function admin_get_activity_log(int $limit = 100): array
{
    $logDir = admin_storage_path('logs');
    $entries = [];
    
    if (!is_dir($logDir)) {
        return [];
    }
    
    $files = glob($logDir . '/admin_*.log');
    rsort($files);
    
    foreach ($files as $file) {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach (array_reverse($lines) as $line) {
            $entry = json_decode($line, true);
            if ($entry) {
                $entries[] = $entry;
                if (count($entries) >= $limit) {
                    break 2;
                }
            }
        }
    }
    
    return $entries;
}

/**
 * Format bytes to human readable
 */
function admin_format_bytes(float|int $bytes, int $precision = 2): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = (float)$bytes;
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}

/**
 * Vehicle stats summary (for dashboard widgets)
 */
function admin_get_vehicle_stats_summary(): array
{
    $file = dirname(__DIR__, 2) . '/storage/vehicle_stats.json';
    if (!file_exists($file)) {
        return ['total_views' => 0, 'total_interactions' => 0, 'total_conversions' => 0, 'top' => []];
    }
    $json = json_decode(file_get_contents($file), true) ?? [];
    $vehicles = $json['vehicles'] ?? [];
    $summary = ['total_views' => 0, 'total_interactions' => 0, 'total_conversions' => 0, 'top' => []];

    foreach ($vehicles as $data) {
        $summary['total_views'] += (int)($data['stats']['views']['total'] ?? 0);
        $summary['total_interactions'] += array_sum($data['stats']['interactions'] ?? []);
        $summary['total_conversions'] += array_sum($data['stats']['conversions'] ?? []);
    }

    // Build top list
    $list = [];
    foreach ($vehicles as $id => $data) {
        $views = (int)($data['stats']['views']['total'] ?? 0);
        $conversions = array_sum($data['stats']['conversions'] ?? []);
        $rate = $views > 0 ? round(($conversions / $views) * 100, 2) : 0;
        $list[] = [
            'adId' => $id,
            'title' => $data['title'] ?? $id,
            'views' => $views,
            'conversions' => $conversions,
            'conversion_rate' => $rate,
        ];
    }
    usort($list, fn($a, $b) => $b['views'] <=> $a['views']);
    $summary['top'] = array_slice($list, 0, 5);

    return $summary;
}
