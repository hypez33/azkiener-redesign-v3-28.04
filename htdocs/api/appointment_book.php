<?php
/**
 * API: Book an appointment
 * POST /api/appointment_book.php
 */

declare(strict_types=1);

require __DIR__ . '/../lib/appointment_utils.php';
require_once __DIR__ . '/../lib/site_analytics.php';

appt_send_headers();

// Check if appointment system is enabled
appt_require_enabled();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    appt_json_response(405, ['error' => 'Method not allowed']);
}

// Rate limiting
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if (!appt_check_rate_limit($ip)) {
    appt_json_response(429, [
        'error' => 'Zu viele Anfragen. Bitte warten Sie einige Minuten.'
    ]);
}

// Parse input
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
} else {
    $input = $_POST;
}

// Honeypot check (anti-spam)
if (!empty($input['website']) || !empty($input['url'])) {
    // Bot detected, pretend success but don't save
    sleep(2);
    appt_json_response(200, [
        'ok' => true,
        'message' => 'Termin gebucht',
        'id' => 'AK-FAKE-' . date('ymd')
    ]);
}

// Validate required fields
$errors = [];

$name = appt_sanitize($input['name'] ?? '');
if (mb_strlen($name) < 2) {
    $errors['name'] = 'Bitte geben Sie Ihren Namen ein.';
}

$email = trim($input['email'] ?? '');
if (!appt_validate_email($email)) {
    $errors['email'] = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
}

$phone = appt_sanitize($input['phone'] ?? '');
if ($phone !== '' && !appt_validate_phone($phone)) {
    $errors['phone'] = 'Bitte geben Sie eine gültige Telefonnummer ein.';
}

$date = $input['date'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $errors['date'] = 'Bitte wählen Sie ein gültiges Datum.';
}

$time = $input['time'] ?? '';
if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
    $errors['time'] = 'Bitte wählen Sie eine Uhrzeit.';
}

$type = $input['type'] ?? 'beratung';
$config = appt_get_config();
$validTypes = array_column($config['appointment_types'] ?? [], 'id');
if (!in_array($type, $validTypes)) {
    $errors['type'] = 'Ungültige Terminart.';
}

$privacy = filter_var($input['privacy'] ?? false, FILTER_VALIDATE_BOOL);
if (!$privacy) {
    $errors['privacy'] = 'Bitte akzeptieren Sie die Datenschutzerklärung.';
}

if (!empty($errors)) {
    appt_json_response(422, ['ok' => false, 'errors' => $errors]);
}

// Verify slot is still available
$availableSlots = appt_get_available_slots($date, $type);
$slotAvailable = false;
foreach ($availableSlots as $slot) {
    if ($slot['time'] === $time) {
        $slotAvailable = true;
        break;
    }
}

if (!$slotAvailable) {
    appt_json_response(409, [
        'ok' => false,
        'error' => 'Dieser Zeitslot ist leider nicht mehr verfügbar. Bitte wählen Sie einen anderen Termin.'
    ]);
}

// Get duration for the appointment type
$duration = 30;
foreach ($config['appointment_types'] as $t) {
    if ($t['id'] === $type) {
        $duration = $t['duration'] ?? 30;
        break;
    }
}

// Create booking
$booking = [
    'id' => appt_generate_id(),
    'name' => $name,
    'email' => strtolower($email),
    'phone' => $phone,
    'date' => $date,
    'time' => $time,
    'type' => $type,
    'duration' => $duration,
    'vehicle_id' => appt_sanitize($input['vehicle_id'] ?? ''),
    'message' => appt_sanitize($input['message'] ?? ''),
    'status' => 'confirmed',
    'created_at' => date('c'),
    'ip' => $ip,
    'user_agent' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200)
];

// Save booking
$bookings = appt_load_bookings();
$bookings[] = $booking;
appt_save_bookings($bookings);

// Send emails
$emailConfig = $config['email'] ?? [];

if ($emailConfig['send_confirmation'] ?? true) {
    appt_send_customer_email($booking);
}

if ($emailConfig['notify_admin'] ?? true) {
    appt_send_admin_email($booking);
}

// Conversion Tracking
if (!empty($booking['vehicle_id'])) {
    require_once __DIR__ . '/../lib/vehicle_stats.php';
    vehicle_stats_track('appointment_booked', $booking['vehicle_id'], $booking['name'] ?? '');
}
site_analytics_track_event('appointment_booked');

// Success response
appt_json_response(200, [
    'ok' => true,
    'message' => 'Ihr Termin wurde erfolgreich gebucht! Sie erhalten in Kürze eine Bestätigung per E-Mail.',
    'id' => $booking['id'],
    'booking' => [
        'id' => $booking['id'],
        'date' => $booking['date'],
        'time' => $booking['time'],
        'type' => $booking['type']
    ]
]);
