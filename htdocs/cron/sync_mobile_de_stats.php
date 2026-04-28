#!/usr/bin/env php
<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../lib/mobile_de_stats.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';

$lockFile = __DIR__ . '/../../storage/mobile_de_sync.lock';
$fp = fopen($lockFile, 'c+');
if (!$fp) {
    echo "✗ Lockfile konnte nicht geöffnet werden\n";
    exit(1);
}

if (!flock($fp, LOCK_EX | LOCK_NB)) {
    echo "Sync already running\n";
    fclose($fp);
    exit(1);
}

try {
    echo "[" . date('c') . "] Starting mobile.de sync...\n";
    $result = mobile_de_sync_all_vehicles();

    if (!empty($result['success'])) {
        echo "✓ Synced " . ($result['synced'] ?? 0) . " vehicles\n";
    } else {
        echo "✗ Sync failed: " . ($result['error'] ?? 'Unknown error') . "\n";
    }

    if (!empty($result['errors'])) {
        echo "Errors:\n";
        foreach ($result['errors'] as $error) {
            echo "  - {$error}\n";
        }
    }
} catch (\Throwable $e) {
    echo "✗ Unexpected error: " . $e->getMessage() . "\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
