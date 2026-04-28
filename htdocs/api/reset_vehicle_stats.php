<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin_auth.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';

admin_init_session();
admin_security_headers();

if (!admin_is_authenticated()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$resetData = [
    'vehicles' => [],
    'global_stats' => [
        'total_views' => 0,
        'total_interactions' => 0,
        'total_conversions' => 0,
    ],
    'mobile_de_sync' => [
        'mobile_seller_id' => null,
        'seller_id_cached_at' => null,
        'last_sync' => null,
        'sync_status' => 'idle',
        'vehicles_synced' => 0,
        'errors' => [],
    ],
];

$ok = vehicle_stats_save($resetData);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => $ok,
    'error' => $ok ? null : 'Speichern fehlgeschlagen',
]);
