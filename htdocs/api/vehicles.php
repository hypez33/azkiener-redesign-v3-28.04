<?php
require __DIR__ . '/../lib/utils.php';

try {
    $forceRequested = !empty($_GET['force']) || !empty($_GET['refresh']);
    $force = false;
    if ($forceRequested) {
        $auth = inventory_refresh_is_authorized(true);
        $force = !empty($auth['ok']);
    }
    $cache = get_inventory_cached($force);
    json_response($cache['data']);
} catch (\Throwable $e) {
    backend_log('api_vehicles_error', ['error' => inventory_sanitize_error_message($e->getMessage())]);
    json_response(['error' => 'internal_error'], 500);
}
