<?php
declare(strict_types=1);

require __DIR__ . '/../lib/utils.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method !== 'POST') {
    json_response([
        'ok' => false,
        'reason' => 'method_not_allowed',
    ], 405);
}

$auth = inventory_refresh_is_authorized(true);
if (empty($auth['ok'])) {
    json_response([
        'ok' => false,
        'reason' => 'unauthorized',
    ], 401);
}

$strict = !empty($auth['is_query']);
$rl = inventory_refresh_rate_limit($strict);
if (empty($rl['ok'])) {
    if (isset($rl['retry_after']) && is_numeric($rl['retry_after'])) {
        header('Retry-After: ' . (int)$rl['retry_after']);
    }
    json_response([
        'ok' => false,
        'reason' => 'rate_limited',
        'retry_after' => (int)($rl['retry_after'] ?? 0),
    ], 429);
}

$result = inventory_refresh_run(true);
$status = isset($result['http_status']) && is_numeric($result['http_status']) ? (int)$result['http_status'] : 200;
unset($result['http_status']);
json_response($result, $status);
