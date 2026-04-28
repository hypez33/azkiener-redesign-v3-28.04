<?php
/**
 * Admin Authentication System
 * Autozentrum Kiener - Secure Admin Panel
 */

declare(strict_types=1);

// Start session with secure settings
function admin_init_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    
    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/admin/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    
    session_name('AK_ADMIN_SESSION');
    session_start();
    
    // Regenerate session ID periodically
    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created'] = time();
    } elseif (time() - $_SESSION['_created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }
}

/**
 * Load admin configuration
 */
function admin_get_config(): array
{
    static $config = null;
    
    if ($config !== null) {
        return $config;
    }
    
    $configFile = dirname(__DIR__, 2) . '/config/admin.json';
    
    if (!file_exists($configFile)) {
        error_log('Admin config file not found: ' . $configFile);
        return [];
    }
    
    $content = file_get_contents($configFile);
    $config = json_decode($content, true) ?? [];
    
    return $config;
}

/**
 * Resolve admin storage path from config.
 */
function admin_auth_storage_path(string $subPath = ''): string
{
    static $storage = null;
    if (!is_string($storage) || $storage === '') {
        $cfg = require __DIR__ . '/config.php';
        $storage = rtrim((string)($cfg['STORAGE'] ?? ''), '/\\');
        if ($storage === '') {
            $storage = dirname(__DIR__, 2) . '/storage';
        }
    }

    return $subPath !== '' ? $storage . '/' . ltrim($subPath, '/\\') : $storage;
}

/**
 * Access guard (HTTPS/IP allowlist)
 */
function admin_check_access(): bool
{
    $config = admin_get_config();
    $security = $config['security'] ?? [];

    if (($security['require_https'] ?? false) === true) {
        $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        if (!$isHttps) {
            return false;
        }
    }

    $allowedIps = $security['allowed_ips'] ?? [];
    if (is_array($allowedIps) && count($allowedIps) > 0) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($ip === '' || !in_array($ip, $allowedIps, true)) {
            return false;
        }
    }

    return true;
}

/**
 * Check if user is authenticated
 */
function admin_is_authenticated(): bool
{
    admin_init_session();
    
    if (empty($_SESSION['admin_authenticated'])) {
        return false;
    }

    if (!admin_check_access()) {
        admin_logout();
        return false;
    }
    
    if (empty($_SESSION['admin_ip']) || $_SESSION['admin_ip'] !== $_SERVER['REMOTE_ADDR']) {
        admin_logout();
        return false;
    }
    
    $config = admin_get_config();
    $lifetime = ($config['admin']['session_lifetime_hours'] ?? 8) * 3600;
    
    if (empty($_SESSION['admin_login_time']) || (time() - $_SESSION['admin_login_time']) > $lifetime) {
        admin_logout();
        return false;
    }
    
    return true;
}

/**
 * Require authentication or redirect to login
 */
function admin_require_auth(): void
{
    if (!admin_check_access()) {
        http_response_code(403);
        exit('Zugriff verweigert');
    }
    if (!admin_is_authenticated()) {
        header('Location: /admin/login.php');
        exit;
    }
}

/**
 * Attempt login
 */
function admin_login(string $username, string $password): array
{
    admin_init_session();
    
    $config = admin_get_config();
    $adminConfig = $config['admin'] ?? [];
    
    // Check lockout
    $lockoutKey = 'login_attempts_' . md5($_SERVER['REMOTE_ADDR']);
    $attempts = $_SESSION[$lockoutKey] ?? ['count' => 0, 'time' => 0];
    
    $maxAttempts = $adminConfig['max_login_attempts'] ?? 5;
    $lockoutMinutes = $adminConfig['lockout_minutes'] ?? 30;
    
    if ($attempts['count'] >= $maxAttempts) {
        $lockoutEnd = $attempts['time'] + ($lockoutMinutes * 60);
        if (time() < $lockoutEnd) {
            $remaining = ceil(($lockoutEnd - time()) / 60);
            return [
                'success' => false,
                'error' => "Zu viele Fehlversuche. Bitte warten Sie {$remaining} Minuten."
            ];
        }
        // Reset after lockout period
        $attempts = ['count' => 0, 'time' => 0];
    }
    
    // Verify credentials
    $validUsername = $adminConfig['username'] ?? 'admin';
    $passwordHash = $adminConfig['password_hash'] ?? '';
    
    if ($username !== $validUsername || !password_verify($password, $passwordHash)) {
        $attempts['count']++;
        $attempts['time'] = time();
        $_SESSION[$lockoutKey] = $attempts;
        
        // Log failed attempt
        admin_log('login_failed', [
            'username' => $username,
            'ip' => $_SERVER['REMOTE_ADDR'],
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
        
        $remaining = $maxAttempts - $attempts['count'];
        return [
            'success' => false,
            'error' => "Ungültige Anmeldedaten. Noch {$remaining} Versuche."
        ];
    }
    
    // Success - regenerate session
    session_regenerate_id(true);
    
    $_SESSION['admin_authenticated'] = true;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_login_time'] = time();
    $_SESSION['admin_ip'] = $_SERVER['REMOTE_ADDR'];
    $_SESSION['_created'] = time();
    unset($_SESSION[$lockoutKey]);
    
    // Log successful login
    admin_log('login_success', [
        'username' => $username,
        'ip' => $_SERVER['REMOTE_ADDR']
    ]);
    
    return ['success' => true];
}

/**
 * Logout
 */
function admin_logout(): void
{
    admin_init_session();
    
    $_SESSION = [];
    
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    
    session_destroy();
}

/**
 * Generate CSRF token
 */
function admin_csrf_token(): string
{
    admin_init_session();
    
    if (empty($_SESSION['csrf_token']) || empty($_SESSION['csrf_time'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_time'] = time();
    }
    
    $config = admin_get_config();
    $lifetime = ($config['security']['csrf_token_lifetime_minutes'] ?? 60) * 60;
    
    if ((time() - $_SESSION['csrf_time']) > $lifetime) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_time'] = time();
    }
    
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 */
function admin_verify_csrf(string $token): bool
{
    admin_init_session();
    
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Log admin activity
 */
function admin_log(string $action, array $data = []): void
{
    $config = admin_get_config();
    $logDir = admin_auth_storage_path('logs');
    
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $logFile = $logDir . '/admin_' . date('Y-m') . '.log';
    
    $entry = [
        'timestamp' => date('c'),
        'action' => $action,
        'user' => $_SESSION['admin_username'] ?? 'anonymous',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'data' => $data
    ];
    
    $line = json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n";
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Hash a new password
 */
function admin_hash_password(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Security headers
 */
function admin_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
