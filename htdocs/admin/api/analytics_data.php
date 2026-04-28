<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/admin_auth.php';
require_once dirname(__DIR__, 2) . '/lib/site_analytics.php';

admin_security_headers();
admin_require_auth();

header('Content-Type: application/json; charset=utf-8');

$daysParam = $_GET['days'] ?? '';
$days = is_numeric($daysParam) ? (int)$daysParam : 30;
$allowed = [7, 30, 90, 365];
if (!in_array($days, $allowed, true)) {
    $days = 30;
}

if (!db_available() || !db()) {
    echo json_encode(['ok' => false, 'error' => 'db_unavailable'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$data = site_analytics_load();
$summary = site_analytics_get_summary($days, $data);
$topPages = site_analytics_get_top_pages($days, 12, $data);
$distributions = site_analytics_get_distributions($days, $data);
$conversionRate = $summary['pageviews_total'] > 0
    ? round(($summary['events_total'] / $summary['pageviews_total']) * 100, 2)
    : 0.0;

echo json_encode([
    'ok' => true,
    'days' => $days,
    'summary' => [
        'pageviews_total' => $summary['pageviews_total'],
        'events_total' => $summary['events_total'],
        'events' => $summary['events'],
        'conversion_rate' => $conversionRate,
    ],
    'timeseries' => $summary['timeseries'],
    'top_pages' => $topPages,
    'distributions' => $distributions,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
