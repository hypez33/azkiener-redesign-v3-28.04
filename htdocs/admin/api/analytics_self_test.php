<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/admin_auth.php';
require_once dirname(__DIR__, 2) . '/lib/site_analytics.php';
require_once dirname(__DIR__, 2) . '/lib/utils.php';

admin_security_headers();
admin_require_auth();

header('Content-Type: application/json; charset=utf-8');

$countParam = $_GET['count'] ?? $_POST['count'] ?? 3;
$count = is_numeric($countParam) ? (int)$countParam : 3;
$count = max(1, min(10, $count));

if (!ensure_storage()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'storage_unavailable']);
    exit;
}

if (!db_available() || !db()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'db_unavailable', 'db_error' => db_get_last_error()]);
    exit;
}

$today = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d');
for ($i = 0; $i < $count; $i++) {
    $ok = db_exec('INSERT INTO visits_daily(date, count) VALUES(:date, 1)
        ON CONFLICT(date) DO UPDATE SET count = count + 1', ['date' => $today]);
    if (!$ok) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'db_write_failed', 'db_error' => db_get_last_error()]);
        exit;
    }
    $analyticsOk = site_analytics_track_pageview('/self-test', 'direct', 'AdminSelfTest/1.0');
    if (!$analyticsOk && site_analytics_get_last_error()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'analytics_write_failed', 'analytics_error' => site_analytics_get_last_error()]);
        exit;
    }
}

$cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-29 days')->format('Y-m-d');
$row = db_one('SELECT SUM(count) as total FROM visits_daily WHERE date >= :cutoff', ['cutoff' => $cutoff]);
$sum30 = (int)($row['total'] ?? 0);
$row = db_one('SELECT SUM(count) as total FROM visits_daily', []);
$total = (int)($row['total'] ?? 0);

echo json_encode([
    'ok' => true,
    'count' => $count,
    'total' => $total,
    'last30' => $sum30
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
