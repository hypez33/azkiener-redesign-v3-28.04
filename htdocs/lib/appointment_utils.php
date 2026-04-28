<?php
declare(strict_types=1);

/**
 * Appointment Booking System - Utility Functions
 * Autozentrum Kiener
 */

// Fallback functions for mbstring extension if not available
if (!function_exists('mb_strlen')) {
    function mb_strlen($string, $encoding = null) {
        return strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        if ($length === null) {
            return substr($string, $start);
        }
        return substr($string, $start, $length);
    }
}

/**
 * Load appointment configuration
 */
function appt_get_config(): array
{
    static $config;
    if (is_array($config)) {
        return $config;
    }

    $configFile = dirname(__DIR__, 2) . '/config/appointments.json';
    if (!is_file($configFile)) {
        $config = ['enabled' => false, '_missing_config' => true];
        return $config;
    }

    $raw = file_get_contents($configFile);
    if ($raw === false) {
        $config = ['enabled' => false, '_missing_config' => true];
        return $config;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $config = ['enabled' => false, '_invalid_config' => true];
        return $config;
    }

    $config = $data;
    return $config;
}

/**
 * Check if the appointment system is enabled
 *
 * @return bool True if enabled, false otherwise
 */
function appt_is_enabled(): bool
{
    $config = appt_get_config();
    return ($config['enabled'] ?? true) === true;
}

/**
 * Enforce appointment system enabled check
 * Returns 503 error if disabled
 */
function appt_require_enabled(): void
{
    if (!appt_is_enabled()) {
        appt_json_response(503, [
            'error' => 'Das Terminbuchungssystem ist derzeit nicht verfügbar.',
            'enabled' => false
        ]);
    }
}

/**
 * Get storage paths
 */
function appt_get_storage_path(): string
{
    $path = dirname(__DIR__, 2) . '/storage/appointments';
    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
    return $path;
}

function appt_get_bookings_file(): string
{
    return appt_get_storage_path() . '/bookings.json';
}

function appt_get_blocked_file(): string
{
    return appt_get_storage_path() . '/blocked_slots.json';
}

function appt_get_rate_limit_file(): string
{
    return appt_get_storage_path() . '/rate_limits.json';
}

/**
 * Load all bookings
 */
function appt_load_bookings(): array
{
    $file = appt_get_bookings_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Save bookings atomically
 */
function appt_save_bookings(array $bookings): void
{
    $file = appt_get_bookings_file();
    $dir = dirname($file);
    $tmp = tempnam($dir, 'book_');
    
    $json = json_encode($bookings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents($tmp, $json);
    rename($tmp, $file);
}

/**
 * Load blocked slots (admin-defined)
 */
function appt_load_blocked_slots(): array
{
    $file = appt_get_blocked_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Save blocked slots
 */
function appt_save_blocked_slots(array $slots): void
{
    $file = appt_get_blocked_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $tmp = tempnam($dir, 'block_');
    $json = json_encode($slots, JSON_PRETTY_PRINT);
    file_put_contents($tmp, $json);
    rename($tmp, $file);
}

/**
 * Check rate limiting
 */
function appt_check_rate_limit(string $ip): bool
{
    $config = appt_get_config();
    $maxRequests = $config['rate_limit']['max_requests_per_ip'] ?? 5;
    $windowMinutes = $config['rate_limit']['window_minutes'] ?? 60;
    
    $file = appt_get_rate_limit_file();
    $limits = [];
    
    if (is_file($file)) {
        $raw = file_get_contents($file);
        $limits = json_decode($raw, true) ?? [];
    }
    
    $now = time();
    $windowStart = $now - ($windowMinutes * 60);
    
    // Clean old entries
    foreach ($limits as $key => $entries) {
        $limits[$key] = array_filter($entries, fn($ts) => $ts > $windowStart);
        if (empty($limits[$key])) {
            unset($limits[$key]);
        }
    }
    
    $ipHash = hash('sha256', $ip);
    $requests = $limits[$ipHash] ?? [];
    
    if (count($requests) >= $maxRequests) {
        return false;
    }
    
    $requests[] = $now;
    $limits[$ipHash] = $requests;
    
    file_put_contents($file, json_encode($limits));
    
    return true;
}

/**
 * Get day name in German
 */
function appt_get_day_name(int $dayOfWeek): string
{
    $days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    return $days[$dayOfWeek] ?? 'monday';
}

/**
 * Check if a date is within business hours
 */
function appt_is_business_day(DateTimeInterface $date): bool
{
    $config = appt_get_config();
    $dayName = appt_get_day_name((int)$date->format('w'));
    $hours = $config['business_hours'][$dayName] ?? null;
    
    return $hours && ($hours['enabled'] ?? false);
}

/**
 * Get available time slots for a specific date
 */
function appt_get_available_slots(string $dateStr, string $appointmentType = 'beratung'): array
{
    $config = appt_get_config();
    
    try {
        $date = new DateTime($dateStr, new DateTimeZone('Europe/Berlin'));
    } catch (Exception $e) {
        return [];
    }
    
    // Check if it's a business day
    $dayName = appt_get_day_name((int)$date->format('w'));
    $hours = $config['business_hours'][$dayName] ?? null;
    
    if (!$hours || !($hours['enabled'] ?? false)) {
        return [];
    }
    
    // Check blocked dates
    $blockedDates = $config['blocked_dates'] ?? [];
    if (in_array($dateStr, $blockedDates)) {
        return [];
    }
    
    // Get appointment type duration
    $types = $config['appointment_types'] ?? [];
    $duration = 30;
    foreach ($types as $type) {
        if ($type['id'] === $appointmentType) {
            $duration = $type['duration'] ?? 30;
            break;
        }
    }
    
    $slotDuration = $config['slot_duration_minutes'] ?? 30;
    $buffer = $config['buffer_minutes'] ?? 15;
    
    // Parse business hours
    $openTime = DateTime::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $hours['open'], new DateTimeZone('Europe/Berlin'));
    $closeTime = DateTime::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $hours['close'], new DateTimeZone('Europe/Berlin'));
    
    if (!$openTime || !$closeTime) {
        return [];
    }
    
    // Load existing bookings and blocked slots
    $bookings = appt_load_bookings();
    $blockedSlots = appt_load_blocked_slots();
    
    // Get booked times for this date
    $bookedTimes = [];
    foreach ($bookings as $booking) {
        if (($booking['date'] ?? '') === $dateStr && ($booking['status'] ?? '') !== 'cancelled') {
            $bookedTimes[] = [
                'start' => $booking['time'],
                'duration' => $booking['duration'] ?? 30
            ];
        }
    }
    
    // Get blocked times for this date
    foreach ($blockedSlots as $blocked) {
        if (($blocked['date'] ?? '') === $dateStr) {
            $bookedTimes[] = [
                'start' => $blocked['time'],
                'duration' => $blocked['duration'] ?? 60
            ];
        }
    }
    
    // Generate available slots
    $slots = [];
    $current = clone $openTime;
    $now = new DateTime('now', new DateTimeZone('Europe/Berlin'));
    $minAdvanceHours = $config['min_advance_hours'] ?? 2;
    $minTime = (clone $now)->modify("+{$minAdvanceHours} hours");
    
    while ($current < $closeTime) {
        $slotEnd = (clone $current)->modify("+{$duration} minutes");
        
        // Check if slot fits within business hours
        if ($slotEnd > $closeTime) {
            break;
        }
        
        // Check minimum advance time
        if ($current < $minTime) {
            $current->modify("+{$slotDuration} minutes");
            continue;
        }
        
        // Check if slot conflicts with existing bookings
        $slotTime = $current->format('H:i');
        $isAvailable = true;
        
        foreach ($bookedTimes as $booked) {
            $bookedStart = DateTime::createFromFormat('Y-m-d H:i', $dateStr . ' ' . $booked['start'], new DateTimeZone('Europe/Berlin'));
            $bookedEnd = (clone $bookedStart)->modify("+{$booked['duration']} minutes")->modify("+{$buffer} minutes");
            
            $slotStart = clone $current;
            $slotEndWithBuffer = (clone $slotEnd)->modify("+{$buffer} minutes");
            
            // Check for overlap
            if ($slotStart < $bookedEnd && $slotEndWithBuffer > $bookedStart) {
                $isAvailable = false;
                break;
            }
        }
        
        if ($isAvailable) {
            $slots[] = [
                'time' => $slotTime,
                'label' => $current->format('H:i') . ' Uhr',
                'available' => true
            ];
        }
        
        $current->modify("+{$slotDuration} minutes");
    }
    
    return $slots;
}

/**
 * Generate unique booking ID
 */
function appt_generate_id(): string
{
    return 'AK-' . strtoupper(bin2hex(random_bytes(4))) . '-' . date('ymd');
}

/**
 * Validate email
 */
function appt_validate_email(?string $email): bool
{
    if ($email === null || $email === '') {
        return false;
    }
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number
 */
function appt_validate_phone(?string $phone): bool
{
    if ($phone === null || $phone === '') {
        return true; // Optional field
    }
    return (bool)preg_match('/^[0-9 +().\/-]{6,30}$/', $phone);
}

/**
 * Sanitize input string
 */
function appt_sanitize(string $input): string
{
    $input = trim($input);
    $input = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $input);
    if (function_exists('mb_substr')) {
        return mb_substr($input, 0, 500);
    }
    return substr($input, 0, 500);
}

/**
 * Generate iCal file content
 */
function appt_generate_ical(array $booking): string
{
    $uid = $booking['id'] . '@azkiener.de';
    $dtStart = DateTime::createFromFormat('Y-m-d H:i', $booking['date'] . ' ' . $booking['time'], new DateTimeZone('Europe/Berlin'));
    $dtEnd = (clone $dtStart)->modify("+{$booking['duration']} minutes");
    
    $typeLabels = [
        'probefahrt' => 'Probefahrt',
        'beratung' => 'Beratungsgespräch',
        'besichtigung' => 'Fahrzeugbesichtigung',
        'finanzierung' => 'Finanzierungsberatung'
    ];
    $typeLabel = $typeLabels[$booking['type']] ?? 'Termin';
    
    $summary = $typeLabel . ' - Autozentrum Kiener';
    $description = "Terminbestätigung\\n\\n";
    $description .= "Typ: {$typeLabel}\\n";
    $description .= "Buchungs-Nr: {$booking['id']}\\n";
    if (!empty($booking['vehicle_id'])) {
        $description .= "Fahrzeug-ID: {$booking['vehicle_id']}\\n";
    }
    if (!empty($booking['message'])) {
        $description .= "\\nNachricht: " . str_replace(["\r\n", "\n", "\r"], "\\n", $booking['message']);
    }
    
    $location = 'Autozentrum Kiener, Wallstadter Straße 49/1, 68526 Ladenburg';
    
    $ical = "BEGIN:VCALENDAR\r\n";
    $ical .= "VERSION:2.0\r\n";
    $ical .= "PRODID:-//Autozentrum Kiener//Terminbuchung//DE\r\n";
    $ical .= "CALSCALE:GREGORIAN\r\n";
    $ical .= "METHOD:REQUEST\r\n";
    $ical .= "BEGIN:VEVENT\r\n";
    $ical .= "UID:{$uid}\r\n";
    $ical .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
    $ical .= "DTSTART;TZID=Europe/Berlin:" . $dtStart->format('Ymd\THis') . "\r\n";
    $ical .= "DTEND;TZID=Europe/Berlin:" . $dtEnd->format('Ymd\THis') . "\r\n";
    $ical .= "SUMMARY:{$summary}\r\n";
    $ical .= "DESCRIPTION:{$description}\r\n";
    $ical .= "LOCATION:{$location}\r\n";
    $ical .= "STATUS:CONFIRMED\r\n";
    $ical .= "SEQUENCE:0\r\n";
    $ical .= "BEGIN:VALARM\r\n";
    $ical .= "TRIGGER:-PT1H\r\n";
    $ical .= "ACTION:DISPLAY\r\n";
    $ical .= "DESCRIPTION:Terminerinnerung: {$typeLabel} in 1 Stunde\r\n";
    $ical .= "END:VALARM\r\n";
    $ical .= "END:VEVENT\r\n";
    $ical .= "END:VCALENDAR\r\n";
    
    return $ical;
}

/**
 * Send confirmation email to customer
 */
function appt_send_customer_email(array $booking): bool
{
    require_once __DIR__ . '/mailer.php';
    
    $typeLabels = [
        'probefahrt' => 'Probefahrt',
        'beratung' => 'Beratungsgespräch',
        'besichtigung' => 'Fahrzeugbesichtigung',
        'finanzierung' => 'Finanzierungsberatung'
    ];
    $typeLabel = $typeLabels[$booking['type']] ?? 'Termin';
    
    $date = DateTime::createFromFormat('Y-m-d', $booking['date']);
    $dateFormatted = $date ? $date->format('d.m.Y') : $booking['date'];
    
    $subject = "Terminbestätigung: {$typeLabel} am {$dateFormatted}";
    
    $html = '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;">';
    $html .= '<div style="background:#ed804d;padding:20px;text-align:center;">';
    $html .= '<h1 style="color:#fff;margin:0;font-size:24px;">Terminbestätigung</h1>';
    $html .= '</div>';
    $html .= '<div style="padding:30px;background:#f9fafb;">';
    $html .= '<p style="font-size:16px;">Guten Tag ' . htmlspecialchars($booking['name']) . ',</p>';
    $html .= '<p>vielen Dank für Ihre Terminbuchung. Wir freuen uns auf Ihren Besuch!</p>';
    $html .= '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;margin:20px 0;">';
    $html .= '<h2 style="margin-top:0;color:#ed804d;font-size:18px;">Ihre Termindetails</h2>';
    $html .= '<table style="width:100%;border-collapse:collapse;">';
    $html .= '<tr><td style="padding:8px 0;color:#6b7280;">Buchungs-Nr:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($booking['id']) . '</td></tr>';
    $html .= '<tr><td style="padding:8px 0;color:#6b7280;">Terminart:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($typeLabel) . '</td></tr>';
    $html .= '<tr><td style="padding:8px 0;color:#6b7280;">Datum:</td><td style="padding:8px 0;font-weight:600;">' . $dateFormatted . '</td></tr>';
    $html .= '<tr><td style="padding:8px 0;color:#6b7280;">Uhrzeit:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($booking['time']) . ' Uhr</td></tr>';
    if (!empty($booking['vehicle_id'])) {
        $html .= '<tr><td style="padding:8px 0;color:#6b7280;">Fahrzeug-ID:</td><td style="padding:8px 0;font-weight:600;">' . htmlspecialchars($booking['vehicle_id']) . '</td></tr>';
    }
    $html .= '</table>';
    $html .= '</div>';
    $html .= '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;margin:20px 0;">';
    $html .= '<h3 style="margin-top:0;font-size:16px;">📍 Anfahrt</h3>';
    $html .= '<p style="margin:0;">Autozentrum Kiener<br>Wallstadter Straße 49/1<br>68526 Ladenburg</p>';
    $html .= '<p style="margin-top:15px;"><a href="https://www.google.com/maps/dir/?api=1&destination=Wallstadter%20Stra%C3%9Fe%2049%2F1%2C%2068526%20Ladenburg" style="color:#ed804d;">Route in Google Maps öffnen →</a></p>';
    $html .= '</div>';
    $html .= '<p style="color:#6b7280;font-size:14px;">Bei Fragen erreichen Sie uns unter:<br>';
    $html .= '📞 <a href="tel:+4962039302450" style="color:#ed804d;">06203 - 9 30 24 50</a><br>';
    $html .= '✉️ <a href="mailto:azkiener@gmx.de" style="color:#ed804d;">azkiener@gmx.de</a></p>';
    $html .= '<p style="color:#6b7280;font-size:12px;margin-top:30px;">Sie können den Termin bis 24 Stunden vorher kostenlos stornieren oder verschieben. Kontaktieren Sie uns dazu einfach telefonisch oder per E-Mail.</p>';
    $html .= '</div>';
    $html .= '</div>';
    
    $text = "Terminbestätigung - Autozentrum Kiener\n\n";
    $text .= "Guten Tag {$booking['name']},\n\n";
    $text .= "vielen Dank für Ihre Terminbuchung.\n\n";
    $text .= "Ihre Termindetails:\n";
    $text .= "- Buchungs-Nr: {$booking['id']}\n";
    $text .= "- Terminart: {$typeLabel}\n";
    $text .= "- Datum: {$dateFormatted}\n";
    $text .= "- Uhrzeit: {$booking['time']} Uhr\n";
    if (!empty($booking['vehicle_id'])) {
        $text .= "- Fahrzeug-ID: {$booking['vehicle_id']}\n";
    }
    $text .= "\nAdresse:\nAutozentrum Kiener\nWallstadter Straße 49/1\n68526 Ladenburg\n";
    $text .= "\nBei Fragen: 06203 - 9 30 24 50 oder azkiener@gmx.de\n";
    
    $config = appt_get_config();
    
    // Generate iCal attachment if enabled
    $icalContent = null;
    if ($config['email']['send_ical'] ?? true) {
        $icalContent = appt_generate_ical($booking);
    }
    
    // Use PHPMailer with iCal attachment
    if ($icalContent && function_exists('mailer_bootstrap_phpmailer') && mailer_bootstrap_phpmailer()) {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            
            $mainConfig = function_exists('cfg') ? cfg() : [];
            $fromEmail = $mainConfig['MAIL_FROM'] ?? $mainConfig['SMTP_USER'] ?? 'noreply@azkiener.de';
            $fromName = $mainConfig['MAIL_FROM_NAME'] ?? 'Autozentrum Kiener';
            
            $mail->setFrom($fromEmail, $fromName);
            $mail->addAddress($booking['email'], $booking['name']);
            
            if (!empty($mainConfig['SMTP_HOST'])) {
                $mail->isSMTP();
                $mail->Host = $mainConfig['SMTP_HOST'];
                $mail->SMTPAuth = !empty($mainConfig['SMTP_USER']);
                $mail->Username = $mainConfig['SMTP_USER'] ?? '';
                $mail->Password = $mainConfig['SMTP_PASS'] ?? '';
                $mail->SMTPSecure = ($mainConfig['SMTP_SECURE'] ?? 'tls') === 'ssl' 
                    ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS 
                    : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = (int)($mainConfig['SMTP_PORT'] ?? 587);
            }
            
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            
            // Add iCal as attachment
            $mail->addStringAttachment($icalContent, 'termin.ics', 'base64', 'text/calendar');
            
            return $mail->send();
        } catch (Exception $e) {
            error_log('Appointment email error: ' . $e->getMessage());
            return false;
        }
    }
    
    // Fallback without iCal
    [$success] = mailer_send($subject, $html, $text, '', '');
    return $success;
}

/**
 * Send notification email to admin
 */
function appt_send_admin_email(array $booking): bool
{
    require_once __DIR__ . '/mailer.php';
    
    $typeLabels = [
        'probefahrt' => 'Probefahrt',
        'beratung' => 'Beratungsgespräch',
        'besichtigung' => 'Fahrzeugbesichtigung',
        'finanzierung' => 'Finanzierungsberatung'
    ];
    $typeLabel = $typeLabels[$booking['type']] ?? 'Termin';
    
    $date = DateTime::createFromFormat('Y-m-d', $booking['date']);
    $dateFormatted = $date ? $date->format('d.m.Y') : $booking['date'];
    
    $subject = "Neue Terminbuchung: {$typeLabel} am {$dateFormatted}";
    
    $html = '<h2>Neue Terminbuchung eingegangen</h2>';
    $html .= '<table style="border-collapse:collapse;">';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Buchungs-Nr:</strong></td><td>' . htmlspecialchars($booking['id']) . '</td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Terminart:</strong></td><td>' . htmlspecialchars($typeLabel) . '</td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Datum:</strong></td><td>' . $dateFormatted . '</td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Uhrzeit:</strong></td><td>' . htmlspecialchars($booking['time']) . ' Uhr</td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Name:</strong></td><td>' . htmlspecialchars($booking['name']) . '</td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>E-Mail:</strong></td><td><a href="mailto:' . htmlspecialchars($booking['email']) . '">' . htmlspecialchars($booking['email']) . '</a></td></tr>';
    $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Telefon:</strong></td><td>' . htmlspecialchars($booking['phone'] ?? '-') . '</td></tr>';
    if (!empty($booking['vehicle_id'])) {
        $html .= '<tr><td style="padding:5px 15px 5px 0;"><strong>Fahrzeug-ID:</strong></td><td>' . htmlspecialchars($booking['vehicle_id']) . '</td></tr>';
    }
    $html .= '</table>';
    if (!empty($booking['message'])) {
        $html .= '<h3>Nachricht:</h3>';
        $html .= '<p>' . nl2br(htmlspecialchars($booking['message'])) . '</p>';
    }
    $html .= '<hr><p style="font-size:12px;color:#666;">Gebucht am: ' . date('d.m.Y H:i') . ' Uhr<br>';
    $html .= 'IP: ' . htmlspecialchars($booking['ip'] ?? '-') . '</p>';
    
    $text = "Neue Terminbuchung\n\n";
    $text .= "Buchungs-Nr: {$booking['id']}\n";
    $text .= "Terminart: {$typeLabel}\n";
    $text .= "Datum: {$dateFormatted}\n";
    $text .= "Uhrzeit: {$booking['time']} Uhr\n\n";
    $text .= "Name: {$booking['name']}\n";
    $text .= "E-Mail: {$booking['email']}\n";
    $text .= "Telefon: " . ($booking['phone'] ?? '-') . "\n";
    if (!empty($booking['vehicle_id'])) {
        $text .= "Fahrzeug-ID: {$booking['vehicle_id']}\n";
    }
    if (!empty($booking['message'])) {
        $text .= "\nNachricht:\n{$booking['message']}\n";
    }
    
    [$success] = mailer_send($subject, $html, $text, $booking['email'], $booking['name']);
    return $success;
}

/**
 * Send JSON response
 */
function appt_json_response(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Fatal error response
 */
function appt_fatal(string $message): void
{
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

/**
 * Security headers
 */
function appt_send_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
}
