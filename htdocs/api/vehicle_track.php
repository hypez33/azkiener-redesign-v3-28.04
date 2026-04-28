<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/vehicle_stats.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?? [];

$event = $input['event'] ?? '';
$vehicleId = trim((string)($input['vehicle_id'] ?? ''));
$vehicleTitle = trim((string)($input['vehicle_title'] ?? ''));

$allowed = [
    'view',
    'contact_click',
    'appointment_click',
    'phone_click',
    'whatsapp_click',
];

if (!in_array($event, $allowed, true) || $vehicleId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid event or vehicle_id']);
    exit;
}

// Simple rate limit: ignore if too many events quickly from same session
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$sessionKey = 'veh_rate_' . $event;
$lastTs = $_SESSION[$sessionKey] ?? 0;
if ((time() - (int)$lastTs) < 1) {
    echo json_encode(['ok' => true, 'tracked' => false, 'rate_limited' => true]);
    exit;
}
$_SESSION[$sessionKey] = time();

$ok = vehicle_stats_track($event, $vehicleId, $vehicleTitle);

echo json_encode(['ok' => (bool)$ok, 'tracked' => (bool)$ok]);
