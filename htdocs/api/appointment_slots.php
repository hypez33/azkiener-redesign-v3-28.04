<?php
/**
 * API: Get available appointment slots for a date
 * GET /api/appointment_slots.php?date=YYYY-MM-DD&type=probefahrt
 */

declare(strict_types=1);

require __DIR__ . '/../lib/appointment_utils.php';

appt_send_headers();

// Check if appointment system is enabled
appt_require_enabled();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    appt_json_response(405, ['error' => 'Method not allowed']);
}

$date = $_GET['date'] ?? '';
$type = $_GET['type'] ?? 'beratung';

// Validate date format
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    appt_json_response(400, ['error' => 'Ungültiges Datumsformat. Erwartet: YYYY-MM-DD']);
}

// Check date is in valid range
$config = appt_get_config();
$maxAdvanceDays = $config['max_advance_days'] ?? 60;

try {
    $requestDate = new DateTime($date, new DateTimeZone('Europe/Berlin'));
    $today = new DateTime('today', new DateTimeZone('Europe/Berlin'));
    $maxDate = (clone $today)->modify("+{$maxAdvanceDays} days");
    
    if ($requestDate < $today) {
        appt_json_response(400, ['error' => 'Datum liegt in der Vergangenheit']);
    }
    
    if ($requestDate > $maxDate) {
        appt_json_response(400, ['error' => "Termine können maximal {$maxAdvanceDays} Tage im Voraus gebucht werden"]);
    }
} catch (Exception $e) {
    appt_json_response(400, ['error' => 'Ungültiges Datum']);
}

// Validate appointment type
$validTypes = array_column($config['appointment_types'] ?? [], 'id');
if (!in_array($type, $validTypes)) {
    $type = 'beratung';
}

$slots = appt_get_available_slots($date, $type);

appt_json_response(200, [
    'date' => $date,
    'type' => $type,
    'slots' => $slots,
    'business_day' => !empty($slots) || appt_is_business_day($requestDate)
]);
