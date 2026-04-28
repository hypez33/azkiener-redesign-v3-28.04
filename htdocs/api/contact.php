<?php
require __DIR__ . '/../lib/utils.php';
require __DIR__ . '/../lib/mailer.php';
require __DIR__ . '/../lib/csrf.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';
require_once __DIR__ . '/../lib/site_analytics.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST erforderlich'], 405);
}

// JSON-Body support
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (is_array($body)) {
        foreach ($body as $k => $v) {
            $_POST[$k] = $v;
        }
    }
}

// CSRF Token Validierung
csrf_validate_or_die();

// Honeypot (Bots füllen versteckte Felder aus)
$hpWebsite = trim((string)($_POST['website'] ?? ''));
$hpUrl = trim((string)($_POST['url'] ?? ''));
if ($hpWebsite !== '' || $hpUrl !== '') {
    // still answer OK to avoid probing
    sleep(1);
    json_response(['ok' => true, 'message' => 'Vielen Dank!']);
}

function str_limit(string $value, int $limit): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }
    return substr($value, 0, $limit);
}

function str_len(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value);
    }
    return strlen($value);
}

function input_value(string $key): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    // Steuerzeichen entfernen, um Header-Injection/Log-Muell zu vermeiden
    $value = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value);
    return str_limit($value, 500);
}

$name    = input_value('name');
$email   = input_value('email');
$phone   = input_value('phone');
$message = input_value('message');
$vehicleId = input_value('vehicle_id');
$privacy = array_key_exists('privacy', $_POST)
    ? filter_var($_POST['privacy'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
    : false;

// CAPTCHA validation
$captchaAnswer = isset($_POST['captcha_answer']) ? (int)$_POST['captcha_answer'] : 0;
$captchaNum1 = isset($_POST['captcha_num1']) ? (int)$_POST['captcha_num1'] : 0;
$captchaNum2 = isset($_POST['captcha_num2']) ? (int)$_POST['captcha_num2'] : 0;
$captchaExpected = $captchaNum1 + $captchaNum2;

function contains_disallowed_markup(string $value): bool
{
    return (bool)preg_match('/<\s*\/?(script|style|iframe|svg|math|object|embed|link|img)[^>]*>/i', $value);
}

$errors = [];

// Validate CAPTCHA first
if ($captchaAnswer !== $captchaExpected || $captchaNum1 < 1 || $captchaNum2 < 1 || $captchaNum1 > 10 || $captchaNum2 > 10) {
    $errors['captcha'] = 'Sicherheitsfrage wurde falsch beantwortet.';
}
if ($name === '' || str_len($name) < 2) {
    $errors['name'] = 'Bitte einen Namen eintragen.';
} elseif (contains_disallowed_markup($name)) {
    $errors['name'] = 'HTML/Tags sind nicht erlaubt.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpbrk($email, "\r\n") !== false) {
    $errors['email'] = 'Bitte eine gueltige E-Mail-Adresse verwenden.';
}
if ($phone !== '' && !preg_match('/^[0-9 +().-]{3,30}$/', $phone)) {
    $errors['phone'] = 'Telefonnummer enthaelt unzulaessige Zeichen.';
}
if ($message === '' || str_len($message) < 10) {
    $errors['message'] = 'Bitte eine Nachricht mit mindestens 10 Zeichen senden.';
} elseif (contains_disallowed_markup($message)) {
    $errors['message'] = 'HTML oder Skripte sind nicht erlaubt.';
}
if ($privacy !== true) {
    $errors['privacy'] = 'Bitte die Datenschutzerklaerung akzeptieren.';
}

if (!empty($errors)) {
    $storage = rtrim((string)(cfg()['STORAGE'] ?? ''), '/\\');
    if ($storage === '') {
        $storage = dirname(__DIR__, 2) . '/storage';
    }
    $logDir = $storage . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    @file_put_contents($logDir . '/contact_errors.log', date('c') . ' ' . json_encode($errors) . "\n", FILE_APPEND);
    json_response(['ok' => false, 'errors' => $errors], 422);
}

if (!db_available() || !db()) {
    json_response(['ok' => false, 'error' => 'db_unavailable'], 503);
}

// Save submission (DB only)
try {
    $ok = db_exec('INSERT INTO contacts(created_at, name, email, phone, message, subject, vehicle_id, privacy_accepted, source, read)
        VALUES(:created_at, :name, :email, :phone, :message, :subject, :vehicle_id, :privacy, :source, 0)', [
        'created_at' => gmdate('c'),
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'message' => $message,
        'subject' => !empty($vehicleId) ? 'fahrzeug' : 'anfrage',
        'vehicle_id' => $vehicleId,
        'privacy' => $privacy ? 1 : 0,
        'source' => 'webform',
    ]);
    if (!$ok) {
        json_response(['ok' => false, 'error' => 'db_write_failed'], 500);
    }
} catch (Exception $e) {
    error_log('Failed to save contact submission: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'db_write_failed'], 500);
}

$subject = 'Neue Kontaktanfrage ueber die Website';
$safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safePhone = htmlspecialchars($phone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$html = '<h3>Neue Kontaktanfrage</h3>'
      . '<p><strong>Name:</strong> ' . $safeName . '<br>'
      . '<strong>E-Mail:</strong> ' . $safeEmail . '<br>'
      . '<strong>Telefon:</strong> ' . $safePhone . '</p>'
      . '<p><strong>Nachricht:</strong><br>' . $safeMessage . '</p>'
      . '<hr><p style="font-size:12px;color:#666">'
      . 'Seite: ' . htmlspecialchars($_SERVER['HTTP_REFERER'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>'
      . 'IP: ' . htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br>'
      . 'User-Agent: ' . htmlspecialchars($_SERVER['HTTP_USER_AGENT'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
$text = "Neue Kontaktanfrage\n\n"
      . "Name: $name\n"
      . "E-Mail: $email\n"
      . "Telefon: $phone\n\n"
      . "Nachricht:\n$message\n";

[$success, $error, $trace] = mailer_send($subject, $html, $text, $email, $name);

if ($success) {
    $payload = ['ok' => true, 'message' => 'Vielen Dank! Ihre Nachricht wurde gesendet.'];
    if ($trace) {
        $payload['trace'] = $trace;
    }
    if ($vehicleId !== '') {
        vehicle_stats_track('contact_submitted', $vehicleId, $name);
    }
    site_analytics_track_event('contact_submitted', [
        'has_vehicle' => $vehicleId !== '',
    ]);
    json_response($payload);
}

$detail = $error ?? 'E-Mail Versand fehlgeschlagen. Bitte spaeter erneut versuchen.';
$response = ['ok' => false, 'error' => $detail];
if ($trace) {
    $response['trace'] = $trace;
}
json_response($response, 502);

?>
