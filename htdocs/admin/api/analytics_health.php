<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/admin_auth.php';
require_once dirname(__DIR__, 2) . '/lib/site_analytics.php';

admin_security_headers();
admin_require_auth();

header('Content-Type: application/json; charset=utf-8');

$cfg = cfg();
$storagePath = (string)($cfg['STORAGE'] ?? '');
$storageWritable = $storagePath !== '' && is_dir($storagePath) && is_writable($storagePath);
$dbPath = (string)($cfg['DB_PATH'] ?? '');
$dbExists = $dbPath !== '' && is_file($dbPath);
$dbOk = db_available() && db();
$dbError = db_get_last_error();
$analyticsUpdated = null;
$data = site_analytics_load();
$analyticsUpdated = $data['updated_at'] ?? null;
$analyticsLastError = site_analytics_get_last_error() ?? db_get_last_error();
$migrationDone = null;
$inventoryTs = null;
$contactsCount = null;
if ($dbOk) {
    $migrationDone = db_meta_get('migration_done');
    $row = db_one('SELECT ts FROM cache_kv WHERE key = :key', ['key' => 'inventory']);
    $inventoryTs = isset($row['ts']) ? (int)$row['ts'] : null;
    $row = db_one('SELECT COUNT(*) as cnt FROM contacts WHERE deleted = 0', []);
    $contactsCount = isset($row['cnt']) ? (int)$row['cnt'] : null;
}

echo json_encode([
    'ok' => true,
    'storage_path' => $storagePath,
    'storage_writable' => $storageWritable,
    'db_path' => $dbPath,
    'db_exists' => $dbExists,
    'db_ok' => $dbOk,
    'analytics_updated_at' => $analyticsUpdated,
    'analytics_last_error' => $analyticsLastError,
    'db_error' => $dbError,
    'migration_done' => $migrationDone,
    'inventory_ts' => $inventoryTs,
    'contacts_count' => $contactsCount,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
