<?php
/**
 * API: Get appointment types and configuration
 * GET /api/appointment_config.php
 */

declare(strict_types=1);

require __DIR__ . '/../lib/appointment_utils.php';

appt_send_headers();
header('Cache-Control: public, max-age=300');

// Check if appointment system is enabled
appt_require_enabled();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    appt_json_response(405, ['error' => 'Method not allowed']);
}

$config = appt_get_config();

// Only expose public configuration
$publicConfig = [
    'enabled' => appt_is_enabled(),
    'appointment_types' => $config['appointment_types'] ?? [],
    'business_hours' => $config['business_hours'] ?? [],
    'max_advance_days' => $config['max_advance_days'] ?? 60,
    'min_advance_hours' => $config['min_advance_hours'] ?? 2,
    'slot_duration_minutes' => $config['slot_duration_minutes'] ?? 30,
    'blocked_dates' => $config['blocked_dates'] ?? []
];

appt_json_response(200, $publicConfig);
