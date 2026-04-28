<?php
// lib/utils.php — Kernlogik, HTTP, Normalisierung, Caching
// Variante ohne Rewrite: Bild-Proxy als 'img.php?u=...'

function cfg() {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/config.php';
    }
    return $cfg;
}

require_once __DIR__ . '/db.php';

function write_file_atomic(string $file, string $contents): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return false;
    }

    $tmp = @tempnam($dir, 'tmp_');
    if ($tmp === false) {
        return false;
    }

    $ok = @file_put_contents($tmp, $contents);
    if ($ok === false) {
        @unlink($tmp);
        return false;
    }

    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }

    return true;
}

function request_header(string $name): string
{
    $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$key]) && is_string($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return $_SERVER[$key];
    }
    if (isset($_SERVER[$name]) && is_string($_SERVER[$name]) && $_SERVER[$name] !== '') {
        return $_SERVER[$name];
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (is_string($k) && strcasecmp($k, $name) === 0 && is_string($v)) {
                    return $v;
                }
            }
        }
    }
    return '';
}

function request_bearer_token(): string
{
    $auth = request_header('Authorization');
    if ($auth !== '' && preg_match('/^Bearer\\s+(.+)$/i', trim($auth), $m)) {
        return trim((string)$m[1]);
    }
    return '';
}

function inventory_refresh_expected_token(): string
{
    return (string)(cfg()['INVENTORY_REFRESH_TOKEN'] ?? '');
}

function inventory_refresh_is_authorized(bool $allowQueryToken = true): array
{
    $expected = inventory_refresh_expected_token();

    // Admin session (best-effort; cookie-path may prevent it from being sent to /api/*)
    $adminOk = false;
    if (isset($_COOKIE['AK_ADMIN_SESSION'])) {
        $authFile = __DIR__ . '/admin_auth.php';
        if (is_file($authFile)) {
            require_once $authFile;
            if (function_exists('admin_is_authenticated')) {
                $adminOk = admin_is_authenticated();
            }
        }
    }
    if ($adminOk) {
        return ['ok' => true, 'via' => 'admin', 'is_query' => false];
    }

    if ($expected === '') {
        return ['ok' => false, 'via' => 'none', 'is_query' => false];
    }

    $bearer = request_bearer_token();
    if ($bearer !== '' && hash_equals($expected, $bearer)) {
        return ['ok' => true, 'via' => 'bearer', 'is_query' => false];
    }

    if ($allowQueryToken) {
        $token = $_GET['token'] ?? '';
        if (!is_string($token)) {
            $token = '';
        }
        $token = trim($token);
        if ($token !== '' && hash_equals($expected, $token)) {
            return ['ok' => true, 'via' => 'query', 'is_query' => true];
        }
    }

    return ['ok' => false, 'via' => 'none', 'is_query' => false];
}

function inventory_sync_lock_file(): string
{
    return rtrim((string)(cfg()['STORAGE'] ?? ''), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'inventory_sync.lock';
}

function inventory_try_lock()
{
    $lockFile = inventory_sync_lock_file();
    $dir = dirname($lockFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $fp = @fopen($lockFile, 'c+');
    if ($fp === false) {
        return null;
    }
    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        @fclose($fp);
        return null;
    }
    return $fp;
}

function inventory_unlock($fp): void
{
    if (!is_resource($fp)) {
        return;
    }
    @flock($fp, LOCK_UN);
    @fclose($fp);
}

function inventory_extract_http_status(string $message): ?int
{
    if (preg_match('/\\bHTTP\\s+(\\d{3})\\b/i', $message, $m)) {
        return (int)$m[1];
    }
    return null;
}

function inventory_sanitize_error_message(string $message): string
{
    $message = trim($message);
    if ($message === '') {
        return 'unknown_error';
    }
    // Remove URLs (avoid leaking internal URLs/parameters)
    $message = preg_replace('~https?://\\S+~i', '[url]', $message) ?? $message;
    // Remove control characters
    $message = preg_replace('/[\\x00-\\x08\\x0B-\\x1F\\x7F]/u', '', $message) ?? $message;
    $message = trim($message);
    if (strlen($message) > 220) {
        $message = substr($message, 0, 220) . '…';
    }
    return $message;
}

function inventory_refresh_rate_limit(bool $strictQueryToken): array
{
    $globalLimit = $strictQueryToken ? 5 : 20;
    $ipLimit = $strictQueryToken ? 1 : 3;
    $windowSeconds = 300; // 5 minutes

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ipHash = hash('sha256', (string)$ip);
    $bucket = $strictQueryToken ? 'query' : 'default';
    $now = time();

    if (!db_available() || !db()) {
        error_log('inventory_refresh_rate_limit: db unavailable');
        return ['ok' => true, 'retry_after' => 0, 'note' => 'db_unavailable'];
    }

    $cutoff = $now - $windowSeconds;
    db_exec('DELETE FROM rate_limits WHERE scope = :scope AND ts < :cutoff', [
        'scope' => 'inventory_refresh',
        'cutoff' => $cutoff,
    ]);

    $globalRow = db_one('SELECT COUNT(*) as cnt FROM rate_limits WHERE scope = :scope AND bucket = :bucket AND subject_hash = :sub AND ts >= :cutoff', [
        'scope' => 'inventory_refresh',
        'bucket' => $bucket,
        'sub' => 'global',
        'cutoff' => $cutoff,
    ]);
    $ipRow = db_one('SELECT COUNT(*) as cnt FROM rate_limits WHERE scope = :scope AND bucket = :bucket AND subject_hash = :sub AND ts >= :cutoff', [
        'scope' => 'inventory_refresh',
        'bucket' => $bucket,
        'sub' => $ipHash,
        'cutoff' => $cutoff,
    ]);

    $globalHits = (int)($globalRow['cnt'] ?? 0);
    $ipHits = (int)($ipRow['cnt'] ?? 0);

    if ($globalHits >= $globalLimit || $ipHits >= $ipLimit) {
        return ['ok' => false, 'retry_after' => $windowSeconds];
    }

    $stmt = db()->prepare('INSERT INTO rate_limits(scope, bucket, subject_hash, ts) VALUES(:scope, :bucket, :sub, :ts)');
    $stmt->execute(['scope' => 'inventory_refresh', 'bucket' => $bucket, 'sub' => 'global', 'ts' => $now]);
    $stmt->execute(['scope' => 'inventory_refresh', 'bucket' => $bucket, 'sub' => $ipHash, 'ts' => $now]);

    return ['ok' => true, 'retry_after' => 0];
}

/**
 * Runs an inventory refresh and returns a JSON-safe result payload.
 *
 * @return array{ok:bool,reason:string,duration_ms:int,counts:array<string,int>,sync_id:?string,backoff_until_ts:int,last_error_code:int,last_run_at:?string,last_success_at:?string,http_status:int}
 */
function inventory_refresh_run(bool $force = true): array
{
    $lock = inventory_try_lock();
    if (!$lock) {
        $cache = read_cache();
        $sync = is_array($cache['meta']['sync'] ?? null) ? $cache['meta']['sync'] : [];

        $backoffUntilTs = isset($sync['backoff_until_ts']) && is_numeric($sync['backoff_until_ts'])
            ? (int)$sync['backoff_until_ts']
            : (isset($sync['retry_after_ts']) && is_numeric($sync['retry_after_ts']) ? (int)$sync['retry_after_ts'] : 0);

        return [
            'ok' => false,
            'reason' => 'already_running',
            'duration_ms' => 0,
            'counts' => [],
            'sync_id' => isset($sync['run_id']) ? (string)$sync['run_id'] : null,
            'backoff_until_ts' => $backoffUntilTs,
            'last_error_code' => isset($sync['last_error_code']) && is_numeric($sync['last_error_code']) ? (int)$sync['last_error_code'] : 0,
            'last_run_at' => isset($sync['last_run_at']) ? (string)$sync['last_run_at'] : null,
            'last_success_at' => isset($sync['last_success_at']) ? (string)$sync['last_success_at'] : null,
            'http_status' => 409,
        ];
    }

    try {
        $t0 = microtime(true);
        get_inventory_cached($force);
        $t1 = microtime(true);

        $cache = read_cache();
        $sync = is_array($cache['meta']['sync'] ?? null) ? $cache['meta']['sync'] : [];

        $runId = $sync['run_id'] ?? null;
        $successRunId = $sync['last_success_run_id'] ?? null;
        $ok = $runId && $successRunId && hash_equals((string)$runId, (string)$successRunId);

        $durationMs = isset($sync['duration_ms']) && is_numeric($sync['duration_ms'])
            ? (int)$sync['duration_ms']
            : (int)round(($t1 - $t0) * 1000);

        $counts = [];
        foreach (['fetched', 'output', 'added', 'reactivated', 'missing', 'marked_inactive', 'inactive_total', 'hard_deleted'] as $k) {
            if (isset($sync[$k]) && is_numeric($sync[$k])) {
                $counts[$k] = (int)$sync[$k];
            }
        }

        $backoffUntilTs = isset($sync['backoff_until_ts']) && is_numeric($sync['backoff_until_ts'])
            ? (int)$sync['backoff_until_ts']
            : (isset($sync['retry_after_ts']) && is_numeric($sync['retry_after_ts']) ? (int)$sync['retry_after_ts'] : 0);

        $lastErrorCode = isset($sync['last_error_code']) && is_numeric($sync['last_error_code']) ? (int)$sync['last_error_code'] : 0;

        return [
            'ok' => (bool)$ok,
            'reason' => $ok ? 'refreshed' : (string)($sync['last_error'] ?? 'sync_failed'),
            'duration_ms' => $durationMs,
            'counts' => $counts,
            'sync_id' => $runId !== null ? (string)$runId : null,
            'backoff_until_ts' => $backoffUntilTs,
            'last_error_code' => $lastErrorCode,
            'last_run_at' => isset($sync['last_run_at']) ? (string)$sync['last_run_at'] : null,
            'last_success_at' => isset($sync['last_success_at']) ? (string)$sync['last_success_at'] : null,
            'http_status' => $ok ? 200 : 502,
        ];
    } finally {
        inventory_unlock($lock);
    }
}

/**
 * Cache lock (separate lock-file so atomic renames are safe).
 *
 * @return resource|null
 */
function cache_lock_handle()
{
    $c = cfg();
    $lockFile = $c['CACHE_FILE'] . '.lock';
    $dir = dirname($lockFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $fp = @fopen($lockFile, 'c');
    if ($fp === false) {
        return null;
    }
    if (!@flock($fp, LOCK_EX)) {
        @fclose($fp);
        return null;
    }
    return $fp;
}

/**
 * @param resource|null $fp
 */
function cache_unlock_handle($fp): void
{
    if (!is_resource($fp)) {
        return;
    }
    @flock($fp, LOCK_UN);
    @fclose($fp);
}

function cache_read_payload(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return null;
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        return null;
    }

    $json['ts'] = isset($json['ts']) && is_numeric($json['ts']) ? (int)$json['ts'] : 0;
    $json['data'] = isset($json['data']) && is_array($json['data']) ? $json['data'] : [];
    return $json;
}

function inventory_cache_get(): ?array
{
    if (!db_available() || !db()) {
        return null;
    }
    $row = db_one('SELECT ts, payload FROM cache_kv WHERE key = :key', ['key' => 'inventory']);
    if (!is_array($row) || !isset($row['payload'])) {
        return null;
    }
    $decoded = json_decode((string)$row['payload'], true);
    if (!is_array($decoded)) {
        return null;
    }
    $decoded['ts'] = isset($decoded['ts']) && is_numeric($decoded['ts']) ? (int)$decoded['ts'] : 0;
    $decoded['data'] = isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
    return $decoded;
}

function inventory_cache_set(array $payload): bool
{
    if (!db_available() || !db()) {
        backend_log('cache_write_error', ['error' => 'db_unavailable']);
        return false;
    }

    $payload['ts'] = isset($payload['ts']) && is_numeric($payload['ts']) ? (int)$payload['ts'] : time();
    $payload['data'] = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        backend_log('cache_write_error', ['error' => 'json_encode: ' . json_last_error_msg()]);
        return false;
    }

    $ok = db_exec('INSERT INTO cache_kv(key, ts, payload) VALUES(:key, :ts, :payload)
        ON CONFLICT(key) DO UPDATE SET ts = excluded.ts, payload = excluded.payload', [
        'key' => 'inventory',
        'ts' => (int)$payload['ts'],
        'payload' => $json,
    ]);
    if (!$ok) {
        backend_log('cache_write_error', ['error' => 'db_write_failed']);
    }
    return $ok;
}

function inventory_cache_clear(): bool
{
    if (!db_available() || !db()) {
        backend_log('cache_clear_error', ['error' => 'db_unavailable']);
        return false;
    }
    return db_exec('DELETE FROM cache_kv WHERE key = :key', ['key' => 'inventory']);
}

function cache_write_payload(array $payload): array
{
    inventory_cache_set($payload);

    return $payload;
}

function ensure_storage(): bool {
    $c = cfg();
    $storage = (string)($c['STORAGE'] ?? '');
    if ($storage === '') {
        error_log('ensure_storage: STORAGE path missing');
        return false;
    }

    if (!is_dir($storage) && !@mkdir($storage, 0775, true)) {
        error_log('ensure_storage: cannot create storage dir: ' . $storage);
        return false;
    }
    if (!is_writable($storage)) {
        error_log('ensure_storage: storage not writable: ' . $storage);
        return false;
    }

    $imgDir = (string)($c['IMG_CACHE_DIR'] ?? '');
    if ($imgDir !== '') {
        if (!is_dir($imgDir) && !@mkdir($imgDir, 0775, true)) {
            error_log('ensure_storage: cannot create img cache dir: ' . $imgDir);
            return false;
        }
        if (!is_writable($imgDir)) {
            error_log('ensure_storage: img cache dir not writable: ' . $imgDir);
            return false;
        }
    }

    $root = (string)($c['ROOT'] ?? '');
    if ($root !== '' && str_starts_with($storage, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        $htaccess = $storage . '/.htaccess';
        $index = $storage . '/index.html';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
        if (!is_file($index)) {
            @file_put_contents($index, "<!-- storage -->\n");
        }
    }

    if (db_available()) {
        db_init();
        if (!inventory_cache_get()) {
            inventory_cache_set(['ts' => 0, 'data' => []]);
        }
    } else {
        error_log('ensure_storage: PDO_SQLite not available, DB disabled');
    }

    return true;
}

function backend_log(string $event, array $data = []): void {
    try {
        $storage = rtrim((string)(cfg()['STORAGE'] ?? ''), '/\\');
        if ($storage === '') {
            $storage = dirname(__DIR__, 2) . '/storage';
        }
        $dir = $storage . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/backend_' . date('Y-m') . '.log';
        $entry = [
            'timestamp' => date('c'),
            'event' => $event,
            'data' => $data,
        ];
        @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        // swallow logging errors
    }
}

function http_get_json($url, $headers = [], $query = []) {
    if (!empty($query)) {
        $qs = http_build_query($query);
        $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
    }

    $start = microtime(true);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => cfg()['HTTP_TIMEOUT'],
        CURLOPT_TIMEOUT        => cfg()['HTTP_TIMEOUT'],
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $duration = microtime(true) - $start;
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        backend_log('http_error', [
            'url' => $url,
            'code' => $code,
            'error' => $err,
            'duration_ms' => (int)round($duration * 1000),
        ]);
        throw new Exception("HTTP error: $err");
    }
    curl_close($ch);
    if ($code >= 400) {
        backend_log('http_error', [
            'url' => $url,
            'code' => $code,
            'body' => substr($body, 0, 400),
            'duration_ms' => (int)round($duration * 1000),
        ]);
        throw new Exception("HTTP $code: ".substr($body,0,400));
    }
    $json = json_decode($body, true);
    if ($json === null && json_last_error() !== JSON_ERROR_NONE) {
        backend_log('http_error', [
            'url' => $url,
            'code' => $code,
            'error' => 'json_decode: '.json_last_error_msg(),
            'duration_ms' => (int)round($duration * 1000),
        ]);
        throw new Exception("JSON decode error: ".json_last_error_msg());
    }
    backend_log('http_success', [
        'url' => $url,
        'code' => $code,
        'duration_ms' => (int)round($duration * 1000),
    ]);
    return $json;
}

function auth_headers() {
    $c = cfg();
    $auth = base64_encode($c['MOBILE_USER'].':'.$c['MOBILE_PASSWORD']);
    return [
        'Authorization: Basic '.$auth,
        'Accept: '.$c['ACCEPT'],
        'User-Agent: ak-mobile-php/1.0'
    ];
}

function extract_ads($root) {
    if (is_array($root)) {
        if (array_is_list($root)) {
            return $root;
        } else {
            if (isset($root['ads']) && is_array($root['ads'])) return $root['ads'];
            if (isset($root['searchResult']['ads']) && is_array($root['searchResult']['ads'])) return $root['searchResult']['ads'];
            foreach ($root as $k=>$v) {
                if (is_string($k) && strtolower($k)==='ads' && is_array($v)) return $v;
            }
        }
    }
    return [];
}

function pick_variant_url($arr) {
    foreach (['xxxl','xxl','xl','l','m','s','icon','url','href','src','originalUrl'] as $k) {
        if (isset($arr[$k]) && is_string($arr[$k]) && preg_match('~^https?://~i', $arr[$k])) {
            return $arr[$k];
        }
    }
    return '';
}
function normalize_year_value($value) {
    if ($value === null || $value === '') {
        return 0;
    }

    if ($value instanceof DateTimeInterface) {
        $value = $value->format('Y');
    }

    $str = trim((string)$value);
    if ($str === '') {
        return 0;
    }

    if (is_numeric($str)) {
        $candidate = strlen($str) >= 4 ? (int)substr($str, 0, 4) : (int)$str;
        if ($candidate >= 1900 && $candidate <= (int)date('Y') + 1) {
            return $candidate;
        }
    }

    if (preg_match('/(19|20)\d{2}/', $str, $m)) {
        $candidate = (int)$m[0];
        if ($candidate >= 1900 && $candidate <= (int)date('Y') + 1) {
            return $candidate;
        }
    }

    return 0;
}

function image_from_detail($ad) {
    if (isset($ad['images']) && is_array($ad['images']) && array_is_list($ad['images'])) {
        foreach ($ad['images'] as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u) return $u;
            } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                return $item;
            }
        }
    }
    if (isset($ad['images']) && is_array($ad['images']) && !array_is_list($ad['images'])) {
        $lst = $ad['images']['images'] ?? ($ad['images']['image'] ?? []);
        if (!is_array($lst)) $lst = [$lst];
        foreach ($lst as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u) return $u;
            } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                return $item;
            }
        }
    }
    if (isset($ad['media']) && is_array($ad['media'])) {
        foreach (['images','image','thumbnails','representations'] as $key) {
            $arr = $ad['media'][$key] ?? null;
            if (!$arr) continue;
            if (!is_array($arr)) $arr = [$arr];
            foreach ($arr as $item) {
                if (is_array($item)) {
                    $u = pick_variant_url($item);
                    if ($u) return $u;
                } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                    return $item;
                }
            }
        }
    }
    if (isset($ad['resources']['images']) && is_array($ad['resources']['images'])) {
        $arr = $ad['resources']['images'];
        if (!is_array($arr)) $arr = [$arr];
        foreach ($arr as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u) return $u;
            }
        }
    }
    foreach (['imageUrl','thumbnailUrl','thumbUrl','pictureUrl','photoUrl'] as $k) {
        if (!empty($ad[$k]) && preg_match('~^https?://~i', $ad[$k])) return $ad[$k];
    }
    $stack = [$ad]; $depth = 0;
    while ($stack && $depth < 6) {
        $next = [];
        foreach ($stack as $node) {
            if (is_array($node)) {
                foreach ($node as $k=>$v) {
                    if (is_string($v) && preg_match('~^https?://~i', $v) && preg_match('~(img|image|photo|thumb|media|repres)~i', (string)$k)) {
                        return $v;
                    }
                    if (is_array($v)) $next[] = $v;
                }
            }
        }
        $stack = $next; $depth++;
    }
    return '';
}

function all_images_from_detail($ad) {
    $images = [];

    // Extrahiere aus images Array
    if (isset($ad['images']) && is_array($ad['images']) && array_is_list($ad['images'])) {
        foreach ($ad['images'] as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u && !in_array($u, $images, true)) $images[] = $u;
            } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                if (!in_array($item, $images, true)) $images[] = $item;
            }
        }
    }

    // Extrahiere aus verschachtelten images
    if (isset($ad['images']) && is_array($ad['images']) && !array_is_list($ad['images'])) {
        $lst = $ad['images']['images'] ?? ($ad['images']['image'] ?? []);
        if (!is_array($lst)) $lst = [$lst];
        foreach ($lst as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u && !in_array($u, $images, true)) $images[] = $u;
            } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                if (!in_array($item, $images, true)) $images[] = $item;
            }
        }
    }

    // Extrahiere aus media
    if (isset($ad['media']) && is_array($ad['media'])) {
        foreach (['images','image','thumbnails','representations'] as $key) {
            $arr = $ad['media'][$key] ?? null;
            if (!$arr) continue;
            if (!is_array($arr)) $arr = [$arr];
            foreach ($arr as $item) {
                if (is_array($item)) {
                    $u = pick_variant_url($item);
                    if ($u && !in_array($u, $images, true)) $images[] = $u;
                } elseif (is_string($item) && preg_match('~^https?://~i', $item)) {
                    if (!in_array($item, $images, true)) $images[] = $item;
                }
            }
        }
    }

    // Extrahiere aus resources
    if (isset($ad['resources']['images']) && is_array($ad['resources']['images'])) {
        $arr = $ad['resources']['images'];
        if (!is_array($arr)) $arr = [$arr];
        foreach ($arr as $item) {
            if (is_array($item)) {
                $u = pick_variant_url($item);
                if ($u && !in_array($u, $images, true)) $images[] = $u;
            }
        }
    }

    return $images;
}

function nf_eur($val) {
    return number_format((int)$val, 0, ',', '.') . ' €';
}

function parse_price_value($price) {
    // mobile.de kann verschiedene Formen liefern; wir probieren mehrere:
    // Beispiele:
    // 1) price: { gross: 19900 }
    // 2) price: { gross: { amount: 19900 } }
    // 3) price: { amount: 19900 }
    // 4) price: 19900
    // 5) price: { consumerPriceGross: 19900 } (Fallback)
    if (!is_array($price)) {
        if (is_numeric($price)) return (int)$price;
        return 0;
    }
    if (isset($price['gross'])) {
        if (is_numeric($price['gross'])) return (int)$price['gross'];
        if (is_array($price['gross']) && isset($price['gross']['amount']) && is_numeric($price['gross']['amount']))
            return (int)$price['gross']['amount'];
    }
    if (isset($price['amount']) && is_numeric($price['amount'])) return (int)$price['amount'];
    if (isset($price['consumerPriceGross']) && is_numeric($price['consumerPriceGross'])) return (int)$price['consumerPriceGross'];
    // weitere Fallbacks
    foreach (['value','total','brutto','net'] as $k) {
        if (isset($price[$k]) && is_numeric($price[$k])) return (int)$price[$k];
    }
    return 0;
}

function normalize_ad($ad) {
    if (isset($ad['ad']) && is_array($ad['ad'])) $ad = $ad['ad'];

    $adId      = $ad['mobileAdId'] ?? ($ad['id'] ?? ($ad['adKey'] ?? null));
    $detailUrl = $ad['detailPageUrl'] ?? ($ad['adUrl'] ?? ($ad['url'] ?? '#'));

    $specifics = $ad['specifics'] ?? [];
    $tech      = $specifics['technical'] ?? [];

    $make   = trim((string)($ad['make'] ?? ''));
    $model  = trim((string)($ad['model'] ?? ''));
    $variant= trim((string)($ad['modelDescription'] ?? ($ad['variant'] ?? '')));
    // Doppelte Modell-/Markennamen im Variantenteil entfernen (z.B. "SEAT Leon Leon ST")
    if ($variant !== '') {
        if ($make !== '') {
            $variant = preg_replace('~^' . preg_quote($make, '~') . '\b[\s\-_/]*~i', '', $variant) ?? $variant;
        }
        if ($model !== '') {
            $variant = preg_replace('~^' . preg_quote($model, '~') . '\b[\s\-_/]*~i', '', $variant) ?? $variant;
        }
        $variant = trim($variant);
    }
    $title  = trim(implode(' ', array_filter([$make,$model,$variant]))) ?: ($ad['title'] ?? 'Fahrzeug');

    $mileage = $specifics['mileage'] ?? ($ad['mileage'] ?? 0);

    $yearSources = [
        $specifics['firstRegistrationDate'] ?? null,
        $ad['firstRegistrationDate'] ?? null,
        $ad['firstRegistration'] ?? null,
        $ad['modelYear'] ?? null,
        $ad['constructionYear'] ?? null,
        $ad['registrationDate'] ?? null,
    ];
    $year = 0;
    foreach ($yearSources as $candidate) {
        $year = normalize_year_value($candidate);
        if ($year) {
            break;
        }
    }

    $fuel    = $tech['fuel'] ?? ($ad['fuel'] ?? '');
    $gearbox = $tech['gearbox'] ?? ($ad['gearbox'] ?? '');
    $powerKW = $tech['power'] ?? ($ad['powerKW'] ?? null);

    $specs = [];
    if ($year) $specs[] = (string)$year;
    if ($mileage) $specs[] = number_format((int)$mileage, 0, ',', '.') . ' km';
    if ($fuel) $specs[] = ucfirst(strtolower((string)$fuel));
    if ($gearbox) $specs[] = ucfirst(strtolower((string)$gearbox));
    if ($powerKW) {
        $kw = floatval($powerKW); $ps = intval(round($kw * 1.35962));
        $specs[] = intval($kw) . " kW ($ps PS)";
    }

    $priceBlock = $ad['price'] ?? [];
    $pval = parse_price_value($priceBlock);
    $plabel = $pval > 0 ? nf_eur($pval) : 'Preis auf Anfrage';

    return [
        'adId'       => $adId,
        'url'        => $detailUrl,
        'title'      => $title,
        'make'       => $make,
        'model'      => $model,
        'variant'    => $variant,
        'price'      => $pval,
        'priceLabel' => $plabel,
        'specs'      => implode(' · ', $specs),
        'fuel'       => $fuel ? ucfirst(strtolower($fuel)) : '',
        'km'         => $mileage ? (int)$mileage : 0,
        'year'       => $year,
        'img'        => '',
    ];
}

function fetch_inventory() {
    $c = cfg();
    $params = [
        'customerNumber' => $c['CUSTOMER_NUMBERS'],
        'page.size'      => '100',
        'sort.field'     => 'modificationTime',
        'sort.order'     => 'DESCENDING',
        'country'        => 'DE',
    ];
    $data = http_get_json($c['BASE_URL'], auth_headers(), $params);
    $ads  = extract_ads($data);

    $out = [];
    foreach ($ads as $ad) {
        if (isset($ad['ad']) && is_array($ad['ad'])) $ad = $ad['ad'];
        $normalized = normalize_ad($ad);
        if (!function_exists('ai_get_cached_title')) {
            require_once __DIR__ . '/ai_helpers.php';
        }
        if (function_exists('ai_get_cached_title') && !empty($normalized['adId'])) {
            $normalized['title'] = ai_get_cached_title((string)$normalized['adId'], $normalized['title']);
        }
        $out[] = $normalized;
    }
    return $out;
}

function fetch_ad_detail($adKey) {
    $c = cfg();
    $url = str_replace('{adKey}', urlencode($adKey), $c['DETAIL_URL']);
    return http_get_json($url, auth_headers());
}

function enrich_images(&$items) {
    $c = cfg();
    if (!$c['DETAIL_ENRICH']) return;

    $count = 0;
    foreach ($items as &$v) {
        $adId = $v['adId'] ?? null;
        if (!$adId) continue;

        $needsMainImage = empty($v['img']);
        $needsAllImages = empty($v['images']);

        if (!$needsMainImage && !$needsAllImages) continue;

        try {
            $detail = fetch_ad_detail($adId);
            $ad = isset($detail['ad']) && is_array($detail['ad']) ? $detail['ad'] : $detail;

            // Hauptbild setzen falls nicht vorhanden
            if ($needsMainImage) {
                $img = image_from_detail($ad);
                if ($img) {
                    // *** Ohne Rewrite: IMMER 'img.php?u=' nutzen ***
                    if ($c['PROXY_IMAGES'] && preg_match('~^https?://~i', $img)) {
                        $v['img'] = 'img.php?u=' . urlencode($img); // KEIN führender Slash!
                    } else {
                        $v['img'] = $img;
                    }
                }
            }

            // Alle Bilder setzen falls nicht vorhanden
            if ($needsAllImages) {
                $allImages = all_images_from_detail($ad);
                if (!empty($allImages)) {
                    $proxiedImages = [];
                    foreach ($allImages as $imgUrl) {
                        if ($c['PROXY_IMAGES'] && preg_match('~^https?://~i', $imgUrl)) {
                            $proxiedImages[] = 'img.php?u=' . urlencode($imgUrl);
                        } else {
                            $proxiedImages[] = $imgUrl;
                        }
                    }
                    $v['images'] = $proxiedImages;
                }
            }
        } catch (Exception $e) {
            // still weiter
        }

        $count++;
        if ($count >= $c['DETAIL_LIMIT']) break;
    }
}

function read_cache() {
    $dbPayload = inventory_cache_get();
    if (is_array($dbPayload)) {
        return $dbPayload;
    }

    if (!db_available() || !db()) {
        $c = cfg();
        $file = $c['CACHE_FILE'];
        $payload = cache_read_payload($file);
        if (is_array($payload)) {
            return $payload;
        }

        $bak = $file . '.bak';
        $payload = cache_read_payload($bak);
        if (is_array($payload)) {
            backend_log('cache_read_fallback', ['file' => basename($bak)]);
            return $payload;
        }

        backend_log('cache_read_error', ['file' => basename($file)]);
    }
    return ['ts'=>0,'data'=>[]];
}

function write_cache($data, array $meta = null) {
    $payload = ['ts' => time(), 'data' => $data];
    if (is_array($meta)) {
        $payload['meta'] = $meta;
    }
    inventory_cache_set($payload);
    return $payload;
}

function enrich_ai_titles(&$items) {
    if (db_available() && db()) {
        foreach ($items as &$item) {
            $adId = $item['adId'] ?? null;
            if ($adId) {
                $row = db_one('SELECT title FROM ai_titles WHERE item_id = :id', ['id' => (string)$adId]);
                if (!empty($row['title'])) {
                    $item['aiTitle'] = (string)$row['title'];
                }
            }
        }
        return;
    }
    if (!function_exists('ai_title_cache_file')) {
        if (file_exists(__DIR__ . '/ai_helpers.php')) {
            require_once __DIR__ . '/ai_helpers.php';
        } else {
            return; // AI helpers nicht verfügbar
        }
    }

    foreach ($items as &$item) {
        $adId = $item['adId'] ?? null;
        $originalTitle = $item['title'] ?? '';
        if ($adId && $originalTitle) {
            // Prüfe ob AI-Titel gecacht ist
            $cacheFile = ai_title_cache_file($adId);
            if (file_exists($cacheFile)) {
                $cached = json_decode(file_get_contents($cacheFile), true);
                if (!empty($cached['text'])) {
                    $item['aiTitle'] = $cached['text'];
                }
            }
        }
    }
}

function trigger_ai_title_generation() {
    $scriptPath = __DIR__ . '/../cron/generate_ai_titles.php';
    if (!file_exists($scriptPath)) {
        return;
    }

    // Prüfe ob das Script bereits läuft (einfacher Lock-Mechanismus)
    $storage = rtrim((string)(cfg()['STORAGE'] ?? ''), '/\\');
    if ($storage === '') {
        $storage = dirname(__DIR__, 2) . '/storage';
    }
    $lockFile = $storage . '/ai_titles.lock';
    if (file_exists($lockFile)) {
        $lockAge = time() - filemtime($lockFile);
        // Wenn Lock älter als 10 Minuten, als "stale" betrachten und löschen
        if ($lockAge < 600) {
            return; // Script läuft bereits
        }
        @unlink($lockFile);
    }

    // Starte Script im Hintergrund (non-blocking)
    $phpBinary = PHP_BINARY ?: 'php';
    $logFile = $storage . '/logs/ai_titles.log';

    // Stelle sicher, dass logs Verzeichnis existiert
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }

    // Führe Script im Hintergrund aus
    $cmd = sprintf(
        '%s %s > %s 2>&1 & echo $!',
        escapeshellarg($phpBinary),
        escapeshellarg($scriptPath),
        escapeshellarg($logFile)
    );

    if (function_exists('exec')) {
        @exec($cmd);
    }
}

function get_inventory_cached($force=false) {
    ensure_storage();
    if (!db_available() || !db()) {
        $cache = read_cache();
        if (!empty($cache['data'])) {
            enrich_ai_titles($cache['data']);
        }
        backend_log('inventory_sync_skip', ['reason' => 'db_unavailable']);
        return $cache;
    }
    $c = cfg();
    $cache = read_cache();
    $now = time();
    $age = $now - (int)($cache['ts'] ?? 0);

    $meta = is_array($cache['meta'] ?? null) ? $cache['meta'] : [];
    $syncMeta = is_array($meta['sync'] ?? null) ? $meta['sync'] : [];

    $backoffUntilTs = isset($syncMeta['backoff_until_ts']) && is_numeric($syncMeta['backoff_until_ts'])
        ? (int)$syncMeta['backoff_until_ts']
        : (isset($syncMeta['retry_after_ts']) && is_numeric($syncMeta['retry_after_ts']) ? (int)$syncMeta['retry_after_ts'] : 0);

    if (!$force) {
        // Backoff nach Fehlern: Cache ausliefern, ohne erneut zu synchronisieren.
        if ($backoffUntilTs > 0 && $now < $backoffUntilTs && !empty($cache['data'])) {
            enrich_ai_titles($cache['data']);
            return $cache;
        }

        if ($age < $c['CACHE_TTL_SECONDS'] && !empty($cache['data'])) {
            enrich_ai_titles($cache['data']); // AI-Titel auch bei gecachten Daten anfügen
            return $cache;
        }
    }

    $runId = '';
    try {
        $runId = bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        $runId = substr(sha1(uniqid('', true)), 0, 12);
    }

    $startedAt = microtime(true);
    $syncMeta['run_id'] = $runId;
    $syncMeta['last_run_at'] = gmdate('c');

    $missingRunsRequired = max(1, (int)($c['INVENTORY_MISSING_RUNS'] ?? 2));
    $graceSeconds = max(0, (int)($c['INVENTORY_GRACE_SECONDS'] ?? 6 * 3600));
    $hardDeleteSeconds = max(0, (int)($c['INVENTORY_HARD_DELETE_SECONDS'] ?? 7 * 24 * 3600));
    $retrySeconds = max(15, (int)($c['INVENTORY_SYNC_RETRY_SECONDS'] ?? 120));
    $acceptEmptyAfter = max(1, (int)($c['INVENTORY_EMPTY_ACCEPT_RUNS'] ?? $missingRunsRequired));

    $prevData = is_array($cache['data'] ?? null) ? $cache['data'] : [];
    $prevById = [];
    foreach ($prevData as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = trim((string)($item['adId'] ?? ''));
        if ($id === '') {
            continue;
        }
        $prevById[$id] = $item;
    }
    $prevActiveCount = count($prevById);

    try {
        $items = fetch_inventory();
    } catch (Exception $e) {
        $rawError = $e->getMessage();
        $errCode = inventory_extract_http_status($rawError);
        $syncMeta['last_error_at'] = gmdate('c');
        $syncMeta['last_error'] = inventory_sanitize_error_message($rawError);
        $syncMeta['last_error_code'] = $errCode ?? 0;
        $syncMeta['last_error_run_id'] = $runId;
        $syncMeta['consecutive_failures'] = (int)($syncMeta['consecutive_failures'] ?? 0) + 1;
        $syncMeta['backoff_until_ts'] = $now + $retrySeconds;
        $syncMeta['retry_after_ts'] = $syncMeta['backoff_until_ts']; // backward compat

        $meta['sync'] = $syncMeta;

        // Nur Meta aktualisieren (ts bleibt unverändert), keine Deletes/Schreibfehlerkaskaden.
        cache_write_payload([
            'ts' => (int)($cache['ts'] ?? 0),
            'data' => $prevData,
            'meta' => $meta,
        ]);

        backend_log('inventory_sync_error', [
            'run_id' => $runId,
            'error' => $syncMeta['last_error'],
            'code' => $syncMeta['last_error_code'],
        ]);

        enrich_ai_titles($cache['data']);
        return $cache;
    }

    // Minimal-Validierung: jedes Item braucht eine stabile ID.
    $validItems = [];
    foreach ((array)$items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = trim((string)($item['adId'] ?? ''));
        if ($id === '') {
            continue;
        }
        $validItems[] = $item;
    }

    $fetchedCount = count($validItems);
    $emptyStreakPrev = (int)($syncMeta['empty_fetch_streak'] ?? 0);
    $emptyStreak = $fetchedCount === 0 ? ($emptyStreakPrev + 1) : 0;

    // Schutz gegen "leere Antwort" (z.B. transienter API-Fehler): nicht sofort alles entfernen.
    // Erst nach N leeren Syncs in Folge akzeptieren wir "0 Fahrzeuge" als echten Zustand.
    if ($fetchedCount === 0 && $prevActiveCount > 0 && $emptyStreak < $acceptEmptyAfter) {
        $syncMeta['empty_fetch_streak'] = $emptyStreak;
        $syncMeta['last_error_at'] = gmdate('c');
        $syncMeta['last_error'] = 'empty_inventory_response';
        $syncMeta['last_error_code'] = 0;
        $syncMeta['last_error_run_id'] = $runId;
        $syncMeta['consecutive_failures'] = (int)($syncMeta['consecutive_failures'] ?? 0) + 1;
        $syncMeta['backoff_until_ts'] = $now + $retrySeconds;
        $syncMeta['retry_after_ts'] = $syncMeta['backoff_until_ts']; // backward compat

        $meta['sync'] = $syncMeta;
        cache_write_payload([
            'ts' => (int)($cache['ts'] ?? 0),
            'data' => $prevData,
            'meta' => $meta,
        ]);

        backend_log('inventory_sync_skip', [
            'run_id' => $runId,
            'reason' => 'empty_inventory_response',
            'prev_count' => $prevActiveCount,
            'empty_streak' => $emptyStreak,
            'accept_after' => $acceptEmptyAfter,
        ]);

        enrich_ai_titles($cache['data']);
        return $cache;
    }

    $syncMeta['empty_fetch_streak'] = $emptyStreak;
    $syncMeta['consecutive_failures'] = 0;
    $syncMeta['backoff_until_ts'] = 0;
    $syncMeta['retry_after_ts'] = 0;
    unset($syncMeta['last_error']);
    unset($syncMeta['last_error_at']);
    unset($syncMeta['last_error_code']);
    unset($syncMeta['last_error_run_id']);

    $items = $validItems;
    enrich_images($items);
    enrich_ai_titles($items);

    // State (Soft-Delete) Tracking
    $state = [];
    if (is_array($meta['state']['vehicles'] ?? null)) {
        $state = $meta['state']['vehicles'];
    }

    // Ensure state for previously known vehicles
    foreach ($prevById as $id => $_v) {
        if (!isset($state[$id]) || !is_array($state[$id])) {
            $state[$id] = [
                'first_seen_ts' => (int)($cache['ts'] ?? $now),
                'last_seen_ts' => (int)($cache['ts'] ?? $now),
                'missing_runs' => 0,
                'status' => 'active',
                'inactive_since_ts' => null,
            ];
        }
    }

    $currentById = [];
    $added = 0;
    $reactivated = 0;
    foreach ($items as $item) {
        $id = trim((string)($item['adId'] ?? ''));
        $currentById[$id] = $item;

        $prevStatus = is_array($state[$id] ?? null) ? ($state[$id]['status'] ?? 'active') : 'active';

        if (!isset($state[$id]) || !is_array($state[$id])) {
            $state[$id] = [
                'first_seen_ts' => $now,
                'last_seen_ts' => $now,
                'missing_runs' => 0,
                'status' => 'active',
                'inactive_since_ts' => null,
            ];
            $added++;
        } else {
            $state[$id]['last_seen_ts'] = $now;
            $state[$id]['missing_runs'] = 0;
            $state[$id]['status'] = 'active';
            $state[$id]['inactive_since_ts'] = null;
            if ($prevStatus === 'inactive') {
                $reactivated++;
            }
        }
    }

    // Missing detection (active -> missing -> inactive after N runs or grace period)
    $markedInactive = 0;
    $missingThisRun = 0;

    foreach ($state as $id => &$s) {
        if (!is_array($s)) {
            continue;
        }
        $status = (string)($s['status'] ?? 'active');
        if ($status !== 'active') {
            continue;
        }
        if (isset($currentById[$id])) {
            continue;
        }

        $missingThisRun++;
        $s['missing_runs'] = (int)($s['missing_runs'] ?? 0) + 1;
        $lastSeen = (int)($s['last_seen_ts'] ?? 0);
        $staleSeconds = $lastSeen > 0 ? ($now - $lastSeen) : PHP_INT_MAX;

        if ($s['missing_runs'] >= $missingRunsRequired || ($graceSeconds > 0 && $staleSeconds >= $graceSeconds)) {
            $s['status'] = 'inactive';
            $s['inactive_since_ts'] = $now;
            $markedInactive++;
        }
    }
    unset($s);

    // Optional Hard-Delete: entferne sehr alte Tombstones aus dem State (nicht aus Logs).
    $hardDeleted = 0;
    if ($hardDeleteSeconds > 0) {
        foreach ($state as $id => $s) {
            if (!is_array($s)) {
                continue;
            }
            if (($s['status'] ?? '') !== 'inactive') {
                continue;
            }
            $inactiveSince = (int)($s['inactive_since_ts'] ?? 0);
            if ($inactiveSince > 0 && ($now - $inactiveSince) >= $hardDeleteSeconds) {
                unset($state[$id]);
                $hardDeleted++;
            }
        }
    }

    // Build output list:
    // - take current items in API order
    // - append still-active-but-missing items from previous cache (grace window)
    $out = [];
    $outById = [];

    foreach ($items as $item) {
        $id = trim((string)($item['adId'] ?? ''));
        if ($id === '' || !is_array($state[$id] ?? null)) {
            continue;
        }
        if (($state[$id]['status'] ?? 'active') !== 'active') {
            continue;
        }
        $out[] = $item;
        $outById[$id] = true;
    }

    foreach ($prevData as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = trim((string)($item['adId'] ?? ''));
        if ($id === '' || isset($outById[$id])) {
            continue;
        }
        if (!is_array($state[$id] ?? null)) {
            continue;
        }
        if (($state[$id]['status'] ?? 'active') !== 'active') {
            continue;
        }
        // Keep vehicle visible until it becomes inactive.
        $out[] = $item;
        $outById[$id] = true;
    }

    $inactiveTotal = 0;
    foreach ($state as $s) {
        if (is_array($s) && ($s['status'] ?? '') === 'inactive') {
            $inactiveTotal++;
        }
    }

    // Trigger AI-Titel-Generierung im Hintergrund, wenn neue Fahrzeuge/reaktivierte hinzugekommen sind.
    if (($added + $reactivated) > 0 || $force) {
        trigger_ai_title_generation();
    }

    $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
    $syncMeta['last_success_at'] = gmdate('c');
    $syncMeta['last_success_run_id'] = $runId;
    $syncMeta['duration_ms'] = $durationMs;
    $syncMeta['fetched'] = $fetchedCount;
    $syncMeta['output'] = count($out);
    $syncMeta['added'] = $added;
    $syncMeta['reactivated'] = $reactivated;
    $syncMeta['missing'] = $missingThisRun;
    $syncMeta['marked_inactive'] = $markedInactive;
    $syncMeta['inactive_total'] = $inactiveTotal;
    $syncMeta['hard_deleted'] = $hardDeleted;

    $meta['sync'] = $syncMeta;
    $meta['state'] = [
        'updated_at' => gmdate('c'),
        'vehicles' => $state,
    ];

    backend_log('inventory_sync_success', [
        'run_id' => $runId,
        'duration_ms' => $durationMs,
        'fetched' => $fetchedCount,
        'output' => count($out),
        'added' => $added,
        'reactivated' => $reactivated,
        'missing' => $missingThisRun,
        'marked_inactive' => $markedInactive,
        'inactive_total' => $inactiveTotal,
        'hard_deleted' => $hardDeleted,
    ]);

    return cache_write_payload([
        'ts' => $now,
        'data' => $out,
        'meta' => $meta,
    ]);
}

function json_response($data, $code=200) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
