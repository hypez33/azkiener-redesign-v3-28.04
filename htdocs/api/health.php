<?php
require __DIR__ . '/../lib/utils.php';

try {
    $c = cfg();
    $cache = read_cache();
    $age = time() - ($cache['ts'] ?? 0);
    $dbPath = (string)($c['DB_PATH'] ?? '');
    json_response([
        'ok'      => true,
        'cached'  => count($cache['data'] ?? []),
        'ageSec'  => $age,
        'ttlSec'  => $c['CACHE_TTL_SECONDS'],
        'proxied' => $c['PROXY_IMAGES'],
        'db_available' => db_available(),
        'db_configured' => $dbPath !== '',
        'db_file' => $dbPath !== '' ? basename($dbPath) : null,
        'db_ok' => (bool)(db_available() && db()),
        'migration_done' => db_meta_get('migration_done'),
        'db_error' => db_get_last_error(),
    ]);
} catch (Exception $e) {
    json_response(['error' => $e->getMessage()], 500);
}
