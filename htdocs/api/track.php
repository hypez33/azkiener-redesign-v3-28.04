<?php
require __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/site_analytics.php';

// Simple visit counter: aggregates per day and a total.
// Privacy: stores no IPs or personal data.

if (!ensure_storage()) {
    json_response(['ok' => false, 'error' => 'storage_unavailable'], 500);
}

if (!db_available() || !db()) {
    json_response(['ok' => false, 'error' => 'db_unavailable', 'db_error' => db_get_last_error()], 500);
}

$mode = strtolower($_GET['mode'] ?? $_POST['mode'] ?? 'hit');

$analyticsOk = null;
$analyticsError = null;

if ($mode === 'hit' || $mode === '') {
    $today = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d');
    $ok = db_exec('INSERT INTO visits_daily(date, count) VALUES(:date, 1)
        ON CONFLICT(date) DO UPDATE SET count = count + 1', [
        'date' => $today,
    ]);
    if (!$ok) {
        json_response(['ok' => false, 'error' => 'db_write_failed', 'db_error' => db_get_last_error()], 500);
    }

    $page = $_GET['page'] ?? $_POST['page'] ?? '';
    $ref = $_GET['ref'] ?? $_POST['ref'] ?? '';
    $page = is_string($page) ? trim($page) : '';
    $ref = is_string($ref) ? trim($ref) : '';
    if ($page === '') {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $page = is_string($referer) && $referer !== '' ? (parse_url($referer, PHP_URL_PATH) ?? '') : '';
    }
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $analyticsOk = site_analytics_track_pageview($page, $ref, (string)$ua);
    if (!$analyticsOk) {
        $lastError = site_analytics_get_last_error();
        if ($lastError !== null && $lastError !== '') {
            $analyticsError = $lastError;
            json_response(['ok' => false, 'error' => 'analytics_write_failed', 'analytics_error' => $analyticsError], 500);
        }
        $analyticsOk = true;
    }
}

// compute last 30 days sum (UTC-based)
$cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-29 days')->format('Y-m-d');
$row = db_one('SELECT SUM(count) as total FROM visits_daily WHERE date >= :cutoff', ['cutoff' => $cutoff]);
$sum30 = (int)($row['total'] ?? 0);
$row = db_one('SELECT SUM(count) as total FROM visits_daily', []);
$total = (int)($row['total'] ?? 0);

json_response([
    'ok' => true,
    'total' => $total,
    'last30' => $sum30,
    'analytics_ok' => $analyticsOk === null ? true : (bool)$analyticsOk,
    'analytics_error' => $analyticsError,
]);
