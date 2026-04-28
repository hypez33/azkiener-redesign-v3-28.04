<?php
// lib/config.php — Konfiguration
// Zugangsdaten werden aus Umgebungsvariablen oder einer .env-Datei im Projektwurzelverzeichnis gelesen.

$root = dirname(__DIR__, 1);
$envFile = $root . '/../.env';

/**
 * Laedt einfache KEY=VALUE-Zeilen aus .env und setzt sie als Environment Variablen,
 * sofern sie noch nicht vorhanden sind.
 */
if (!function_exists('cfg_load_env')) {
    function cfg_load_env(string $path): void
    {
        if (!is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $value = trim($value, "\"'");
            if ($key === '') {
                continue;
            }
            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
    }
}

if (!function_exists('cfg_env')) {
    function cfg_env(string $key, $default = null)
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        return $val;
    }
}

cfg_load_env($envFile);

$storageDir = '';
$storageEnv = (string)cfg_env('STORAGE_PATH', '');
if ($storageEnv !== '') {
    $storageDir = rtrim($storageEnv, DIRECTORY_SEPARATOR);
} else {
    $primary = $root . '/storage';
    if (is_dir($primary)) {
        if (is_writable($primary)) {
            $storageDir = $primary;
        }
    } else {
        @mkdir($primary, 0775, true);
        if (is_dir($primary) && is_writable($primary)) {
            $storageDir = $primary;
        }
    }
}

if ($storageDir === '') {
    $storageDir = $root . '/../storage';
}

return [
    // API-Zugang
    'MOBILE_USER'        => cfg_env('MOBILE_USER', ''),
    'MOBILE_PASSWORD'    => cfg_env('MOBILE_PASSWORD', ''),
    'CUSTOMER_NUMBERS'   => cfg_env('CUSTOMER_NUMBERS', ''), // mehrere per Komma moeglich

    // Caching / Verhalten
    'CACHE_TTL_SECONDS'  => (int)cfg_env('CACHE_TTL_SECONDS', 10 * 60), // 10 Minuten
    'DETAIL_ENRICH'      => filter_var(cfg_env('DETAIL_ENRICH', true), FILTER_VALIDATE_BOOLEAN),
    'DETAIL_LIMIT'       => (int)cfg_env('DETAIL_LIMIT', 200),          // max. Detail-Calls pro Refresh (Schutz)
    'HTTP_TIMEOUT'       => (int)cfg_env('HTTP_TIMEOUT', 25),           // Sekunden Timeout je Request
    
    // Inventory Sync Safety (dateibasiert, ohne Architekturwechsel)
    'INVENTORY_MISSING_RUNS'      => (int)cfg_env('INVENTORY_MISSING_RUNS', 2),          // erst nach N fehlenden Syncs inaktiv
    'INVENTORY_GRACE_SECONDS'     => (int)cfg_env('INVENTORY_GRACE_SECONDS', 6 * 3600),  // oder nach X Sekunden seit last_seen
    'INVENTORY_HARD_DELETE_SECONDS' => (int)cfg_env('INVENTORY_HARD_DELETE_SECONDS', 7 * 24 * 3600), // optionales Entfernen alter Tombstones
    'INVENTORY_SYNC_RETRY_SECONDS'  => (int)cfg_env('INVENTORY_SYNC_RETRY_SECONDS', 120), // Backoff nach Fehlern
    'INVENTORY_EMPTY_ACCEPT_RUNS'   => (int)cfg_env('INVENTORY_EMPTY_ACCEPT_RUNS', 2),    // "0 Fahrzeuge" erst nach N leeren Syncs akzeptieren

    // Basis
    'BASE_URL'           => cfg_env('BASE_URL', 'https://services.mobile.de/search-api/search'),
    'DETAIL_URL'         => cfg_env('DETAIL_URL', 'https://services.mobile.de/search-api/ad/{adKey}'),
    'ACCEPT'             => cfg_env('ACCEPT', 'application/vnd.de.mobile.api+json'),

    // Seller-API
    'SELLER_API_BASE'        => cfg_env('SELLER_API_BASE', 'https://services.mobile.de'),
    'SELLER_API_RATE_LIMIT_MS' => (int)cfg_env('SELLER_API_RATE_LIMIT_MS', 500),
    'SELLER_API_SYNC_TTL'      => (int)cfg_env('SELLER_API_SYNC_TTL', 24 * 3600),
    'MOBILE_DE_RATING_CACHE_TTL' => (int)cfg_env('MOBILE_DE_RATING_CACHE_TTL', 12 * 3600),
    'MOBILE_DE_RATING_USE_SELLER_API' => filter_var(cfg_env('MOBILE_DE_RATING_USE_SELLER_API', false), FILTER_VALIDATE_BOOLEAN),
    'MOBILE_DE_RATING_FALLBACK_SCORE' => (float)cfg_env('MOBILE_DE_RATING_FALLBACK_SCORE', 4.9),
    'MOBILE_DE_RATING_FALLBACK_COUNT' => (int)cfg_env('MOBILE_DE_RATING_FALLBACK_COUNT', 339),
    'MOBILE_DE_RATING_URL' => cfg_env('MOBILE_DE_RATING_URL', 'https://www.mobile.de/bewertungen/FAMAutohausKienerGmbHCoKG'),

    // Pfade
    'ROOT'               => $root,
    'STORAGE'            => cfg_env('STORAGE_PATH', $storageDir),
    'CACHE_FILE'         => cfg_env('CACHE_FILE', $storageDir . '/cache.json'),
    'IMG_CACHE_DIR'      => cfg_env('IMG_CACHE_DIR', $storageDir . '/img'),
    'DB_PATH'            => cfg_env('DB_PATH', rtrim($storageDir, '/\\') . '/site.sqlite'),
    'DB_BUSY_TIMEOUT_MS' => (int)cfg_env('DB_BUSY_TIMEOUT_MS', 5000),

    // Proxy
    'PROXY_IMAGES'       => filter_var(cfg_env('PROXY_IMAGES', true), FILTER_VALIDATE_BOOLEAN), // /img?u=… im Frontend verwenden

    // Mail/Kontaktformular
    'MAIL_TO'            => cfg_env('MAIL_TO', ''),
    'MAIL_FROM'          => cfg_env('MAIL_FROM', ''),
    'MAIL_FROM_NAME'     => cfg_env('MAIL_FROM_NAME', 'Autozentrum Kiener Website'),
    // Optional: SMTP (PHPMailer). Wenn Host gesetzt ist, wird SMTP genutzt.
    'SMTP_HOST'          => cfg_env('SMTP_HOST', ''),
    'SMTP_USER'          => cfg_env('SMTP_USER', ''),
    'SMTP_PASS'          => cfg_env('SMTP_PASS', ''),
    'SMTP_PORT'          => (int)cfg_env('SMTP_PORT', 587), // 587 (TLS) oder 465 (SSL)
    'SMTP_SECURE'        => cfg_env('SMTP_SECURE', 'tls'),  // 'tls' oder 'ssl'

    // OpenAI / KI
    'OPENAI_API_KEY'     => cfg_env('OPENAI_API_KEY', ''),
    'OPENAI_MODEL'       => cfg_env('OPENAI_MODEL', 'gpt-4o-mini'),
    'OPENAI_TIMEOUT'     => (int)cfg_env('OPENAI_TIMEOUT', 30),
    'OPENAI_BASE_URL'    => cfg_env('OPENAI_BASE_URL', 'https://api.openai.com'),
    'OPENAI_RATE_LIMIT_MS' => (int)cfg_env('OPENAI_RATE_LIMIT_MS', 8000),

    // Inventory Refresh Auth (Public Endpoint /api/refresh.php)
    'INVENTORY_REFRESH_TOKEN' => cfg_env('INVENTORY_REFRESH_TOKEN', ''),

    // Image Proxy Hardening (img.php)
    'IMG_PROXY_ALLOW_HOSTS'   => cfg_env('IMG_PROXY_ALLOW_HOSTS', 'img.classistatic.de'),
    'IMG_PROXY_TIMEOUT_MS'    => (int)cfg_env('IMG_PROXY_TIMEOUT_MS', 5000),
    'IMG_PROXY_MAX_BYTES'     => (int)cfg_env('IMG_PROXY_MAX_BYTES', 3_000_000),
    'IMG_PROXY_MAX_REDIRECTS' => (int)cfg_env('IMG_PROXY_MAX_REDIRECTS', 3),
];
