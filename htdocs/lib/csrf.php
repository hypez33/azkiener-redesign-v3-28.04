<?php
/**
 * CSRF Token Protection
 * Autozentrum Kiener
 */

declare(strict_types=1);

/**
 * Start session if not already started (with secure settings)
 */
function csrf_init_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Sichere Session-Konfiguration
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');

        // Nur HTTPS in Produktion (wenn HTTPS aktiv ist)
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            ini_set('session.cookie_secure', '1');
        }

        session_start();
    }
}

/**
 * Generate a new CSRF token
 */
function csrf_generate_token(): string
{
    csrf_init_session();

    if (!isset($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Get the current CSRF token (generates if not exists)
 */
function csrf_get_token(): string
{
    return csrf_generate_token();
}

/**
 * Validate CSRF token from request
 */
function csrf_validate_token(string $token): bool
{
    csrf_init_session();

    if (!isset($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
        return false;
    }

    // Timing-safe comparison
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate CSRF token from POST request and exit with error if invalid
 */
function csrf_validate_or_die(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !csrf_validate_token($token)) {
        http_response_code(403);
        if (function_exists('json_response')) {
            json_response(['ok' => false, 'error' => 'CSRF token validation failed'], 403);
        } else {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'CSRF token validation failed']);
            exit;
        }
    }
}
