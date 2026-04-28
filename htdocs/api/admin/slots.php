<?php
/**
 * Admin API: Manage blocked slots
 * GET  /api/admin/slots.php - List all blocked slots
 * POST /api/admin/slots.php - Block a slot
 * DELETE /api/admin/slots.php?id=XXX - Unblock a slot
 * 
 * Requires API key in header: X-Admin-Key
 */

declare(strict_types=1);

require __DIR__ . '/../../lib/appointment_utils.php';

appt_send_headers();

// Simple API key authentication
// In production, use a proper auth system
$adminKey = $_SERVER['HTTP_X_ADMIN_KEY'] ?? '';
$expectedKey = getenv('ADMIN_API_KEY');

if ($expectedKey === false || trim((string)$expectedKey) === '' || $expectedKey === 'change-this-secret-key') {
    appt_json_response(503, ['error' => 'Admin API key not configured']);
}

if (!hash_equals((string)$expectedKey, (string)$adminKey)) {
    appt_json_response(401, ['error' => 'Unauthorized']);
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        // List all blocked slots and bookings
        $blockedSlots = appt_load_blocked_slots();
        $bookings = appt_load_bookings();
        
        appt_json_response(200, [
            'blocked_slots' => $blockedSlots,
            'bookings' => $bookings
        ]);
        break;
        
    case 'POST':
        // Block a new slot
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
        }
        
        $date = $input['date'] ?? '';
        $time = $input['time'] ?? '';
        $duration = (int)($input['duration'] ?? 60);
        $reason = appt_sanitize($input['reason'] ?? '');
        
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            appt_json_response(400, ['error' => 'Ungültiges Datum']);
        }
        
        if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
            appt_json_response(400, ['error' => 'Ungültige Uhrzeit']);
        }
        
        $blockedSlots = appt_load_blocked_slots();
        
        $newSlot = [
            'id' => 'BLOCK-' . strtoupper(bin2hex(random_bytes(4))),
            'date' => $date,
            'time' => $time,
            'duration' => $duration,
            'reason' => $reason,
            'created_at' => date('c')
        ];
        
        $blockedSlots[] = $newSlot;
        appt_save_blocked_slots($blockedSlots);
        
        appt_json_response(201, [
            'ok' => true,
            'message' => 'Zeitslot blockiert',
            'slot' => $newSlot
        ]);
        break;
        
    case 'DELETE':
        // Unblock a slot
        $id = $_GET['id'] ?? '';
        
        if (empty($id)) {
            appt_json_response(400, ['error' => 'ID erforderlich']);
        }
        
        $blockedSlots = appt_load_blocked_slots();
        $found = false;
        
        foreach ($blockedSlots as $key => $slot) {
            if (($slot['id'] ?? '') === $id) {
                unset($blockedSlots[$key]);
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            appt_json_response(404, ['error' => 'Slot nicht gefunden']);
        }
        
        appt_save_blocked_slots(array_values($blockedSlots));
        
        appt_json_response(200, [
            'ok' => true,
            'message' => 'Blockierung aufgehoben'
        ]);
        break;
        
    case 'PATCH':
        // Cancel a booking
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
        }
        
        $bookingId = $input['id'] ?? '';
        $action = $input['action'] ?? '';
        
        if (empty($bookingId)) {
            appt_json_response(400, ['error' => 'Buchungs-ID erforderlich']);
        }
        
        $bookings = appt_load_bookings();
        $found = false;
        
        foreach ($bookings as &$booking) {
            if (($booking['id'] ?? '') === $bookingId) {
                if ($action === 'cancel') {
                    $booking['status'] = 'cancelled';
                    $booking['cancelled_at'] = date('c');
                }
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            appt_json_response(404, ['error' => 'Buchung nicht gefunden']);
        }
        
        appt_save_bookings($bookings);
        
        appt_json_response(200, [
            'ok' => true,
            'message' => 'Buchung aktualisiert'
        ]);
        break;
        
    default:
        appt_json_response(405, ['error' => 'Method not allowed']);
}
