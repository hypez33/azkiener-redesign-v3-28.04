<?php
require __DIR__ . '/lib/utils.php';

ensure_storage();
$c = cfg();

function img_proxy_is_allowed_host(string $host, array $allow): bool
{
    $host = strtolower(rtrim($host, '.'));
    foreach ($allow as $rule) {
        $rule = strtolower(trim($rule));
        if ($rule === '') {
            continue;
        }
        if (str_starts_with($rule, '*.')) {
            $suffix = substr($rule, 2);
            if ($suffix !== '' && str_ends_with($host, '.' . $suffix)) {
                return true;
            }
            continue;
        }
        if ($host === $rule) {
            return true;
        }
    }
    return false;
}

function img_proxy_is_public_ip(string $ip): bool
{
    $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
    return filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false;
}

function img_proxy_resolve_public_ips(string $host): array
{
    $host = strtolower(rtrim($host, '.'));
    $ips = [];

    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $r) {
                if (isset($r['ip']) && is_string($r['ip'])) {
                    $ips[] = $r['ip'];
                }
                if (isset($r['ipv6']) && is_string($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }
    } else {
        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            foreach ($ipv4 as $ip) {
                if (is_string($ip)) {
                    $ips[] = $ip;
                }
            }
        }
    }

    $ips = array_values(array_unique(array_filter($ips, fn($ip) => is_string($ip) && $ip !== '')));
    if (!$ips) {
        return [];
    }

    foreach ($ips as $ip) {
        if (!img_proxy_is_public_ip($ip)) {
            return [];
        }
    }

    return $ips;
}

function img_proxy_normalize_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return null;
    }
    if (!preg_match('~^https?://~i', $url)) {
        return null;
    }
    $p = @parse_url($url);
    if (!is_array($p)) {
        return null;
    }
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    $host = (string)($p['host'] ?? '');
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }
    if ($host === '') {
        return null;
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return null;
    }
    return $url;
}

function img_proxy_join_url(string $base, string $location): ?string
{
    $location = trim($location);
    if ($location === '') {
        return null;
    }
    // absolute
    if (preg_match('~^https?://~i', $location)) {
        return $location;
    }
    $bp = @parse_url($base);
    if (!is_array($bp)) {
        return null;
    }
    $scheme = (string)($bp['scheme'] ?? '');
    $host = (string)($bp['host'] ?? '');
    $port = isset($bp['port']) ? (int)$bp['port'] : null;
    $path = (string)($bp['path'] ?? '/');
    if ($scheme === '' || $host === '') {
        return null;
    }

    // protocol-relative: //example.com/a
    if (str_starts_with($location, '//')) {
        return $scheme . ':' . $location;
    }

    // root-relative: /a/b
    if (str_starts_with($location, '/')) {
        $out = $scheme . '://' . $host;
        if ($port && !in_array($port, [80, 443], true)) {
            $out .= ':' . $port;
        }
        return $out . $location;
    }

    // path-relative: a/b
    $dir = $path;
    if ($dir === '' || !str_starts_with($dir, '/')) {
        $dir = '/';
    }
    if (!str_ends_with($dir, '/')) {
        $dir = substr($dir, 0, strrpos($dir, '/') + 1);
    }

    $out = $scheme . '://' . $host;
    if ($port && !in_array($port, [80, 443], true)) {
        $out .= ':' . $port;
    }
    return $out . $dir . $location;
}

function img_proxy_mime_to_ext(string $mime): ?string
{
    $mime = strtolower(trim(explode(';', $mime, 2)[0]));
    return match ($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => null,
    };
}

function img_proxy_ext_to_mime(string $ext): string
{
    $ext = strtolower($ext);
    return match ($ext) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => 'application/octet-stream',
    };
}

function img_proxy_cache_find(string $dir, string $hash): ?array
{
    $dir = rtrim($dir, DIRECTORY_SEPARATOR);
    foreach (['jpg', 'png', 'webp', 'gif'] as $ext) {
        $file = $dir . DIRECTORY_SEPARATOR . $hash . '.' . $ext;
        if (is_file($file)) {
            return ['path' => $file, 'mime' => img_proxy_ext_to_mime($ext)];
        }
    }
    // legacy cache
    $bin = $dir . DIRECTORY_SEPARATOR . $hash . '.bin';
    $type = $dir . DIRECTORY_SEPARATOR . $hash . '.type';
    if (is_file($bin)) {
        $mime = is_file($type) ? trim((string)@file_get_contents($type)) : '';
        $mime = $mime !== '' ? strtolower(trim(explode(';', $mime, 2)[0])) : 'image/jpeg';
        $ext = img_proxy_mime_to_ext($mime) ? $mime : 'image/jpeg';
        return ['path' => $bin, 'mime' => $ext];
    }
    return null;
}

function img_proxy_send_file(string $path, string $mime): void
{
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$u = $_GET['u'] ?? '';
if (!is_string($u)) {
    $u = '';
}
$u = img_proxy_normalize_url($u);
if ($u === null) {
    http_response_code(400);
    echo 'invalid_url';
    exit;
}

$allow = array_values(array_filter(array_map('trim', explode(',', (string)($c['IMG_PROXY_ALLOW_HOSTS'] ?? '')))));

$hash = sha1($u);
$cacheDir = (string)$c['IMG_CACHE_DIR'];

// Serve from cache if present
$cached = img_proxy_cache_find($cacheDir, $hash);
if ($cached) {
    img_proxy_send_file($cached['path'], $cached['mime']);
}

// Validate host + SSRF protection
$p = parse_url($u);
$host = strtolower((string)($p['host'] ?? ''));
if ($host === '' || !img_proxy_is_allowed_host($host, $allow)) {
    http_response_code(403);
    echo 'host_not_allowed';
    exit;
}

if (!img_proxy_resolve_public_ips($host)) {
    http_response_code(403);
    echo 'ssrf_blocked';
    exit;
}

$lockFile = rtrim($cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $hash . '.lock';
$lockFp = @fopen($lockFile, 'c+');
if ($lockFp !== false) {
    @flock($lockFp, LOCK_EX);
}

try {
    // Re-check cache after acquiring lock
    $cached = img_proxy_cache_find($cacheDir, $hash);
    if ($cached) {
        img_proxy_send_file($cached['path'], $cached['mime']);
    }

    $timeoutMs = max(1000, (int)($c['IMG_PROXY_TIMEOUT_MS'] ?? 5000));
    $maxBytes = max(100_000, (int)($c['IMG_PROXY_MAX_BYTES'] ?? 3_000_000));
    $maxRedirects = max(0, (int)($c['IMG_PROXY_MAX_REDIRECTS'] ?? 3));
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    $currentUrl = $u;
    $finalMime = '';
    $tmpFile = null;
    $downloadBytes = 0;

    for ($i = 0; $i <= $maxRedirects; $i++) {
        $currentUrlNorm = img_proxy_normalize_url($currentUrl);
        if ($currentUrlNorm === null) {
            http_response_code(400);
            echo 'invalid_url';
            exit;
        }

        $cp = parse_url($currentUrlNorm);
        $chost = strtolower((string)($cp['host'] ?? ''));
        if ($chost === '' || !img_proxy_is_allowed_host($chost, $allow) || !img_proxy_resolve_public_ips($chost)) {
            http_response_code(403);
            echo 'redirect_blocked';
            exit;
        }

        $tmpFile = @tempnam($cacheDir, 'img_');
        if ($tmpFile === false) {
            http_response_code(500);
            echo 'cache_error';
            exit;
        }
        $fp = @fopen($tmpFile, 'wb');
        if ($fp === false) {
            @unlink($tmpFile);
            http_response_code(500);
            echo 'cache_error';
            exit;
        }

        $location = '';
        $contentType = '';
        $contentLength = null;
        $abort = false;
        $downloadBytes = 0;

        $ch = curl_init($currentUrlNorm);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'ak-mobile-img-proxy/2.0',
            CURLOPT_HEADERFUNCTION => function ($ch, string $header) use (&$location, &$contentType, &$contentLength, &$abort, $allowedMimes, $maxBytes): int {
                $len = strlen($header);
                $line = trim($header);
                if ($line === '') {
                    return $len;
                }
                if (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                } elseif (stripos($line, 'Content-Type:') === 0) {
                    $contentType = trim(substr($line, 13));
                    $mime = strtolower(trim(explode(';', $contentType, 2)[0]));
                    if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
                        $abort = true;
                    }
                } elseif (stripos($line, 'Content-Length:') === 0) {
                    $v = trim(substr($line, 15));
                    if (is_numeric($v)) {
                        $contentLength = (int)$v;
                        if ($contentLength > $maxBytes) {
                            $abort = true;
                        }
                    }
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use ($fp, &$downloadBytes, $maxBytes, &$abort): int {
                if ($abort) {
                    return 0;
                }
                $len = strlen($data);
                $downloadBytes += $len;
                if ($downloadBytes > $maxBytes) {
                    $abort = true;
                    return 0;
                }
                $w = @fwrite($fp, $data);
                if ($w === false) {
                    $abort = true;
                    return 0;
                }
                return $len;
            },
        ]);

        $ok = curl_exec($ch);
        $curlErrNo = curl_errno($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalMime = (string)(curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: $contentType);
        curl_close($ch);
        @fclose($fp);

        if ($abort) {
            @unlink($tmpFile);
            $mime = strtolower(trim(explode(';', $finalMime, 2)[0]));
            if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
                http_response_code(415);
                echo 'unsupported_media_type';
                exit;
            }
            if ($contentLength !== null && $contentLength > $maxBytes) {
                http_response_code(413);
                echo 'too_large';
                exit;
            }
            http_response_code(413);
            echo 'too_large';
            exit;
        }

        if ($ok === false || $curlErrNo !== 0) {
            @unlink($tmpFile);
            http_response_code(502);
            echo 'upstream_error';
            exit;
        }

        // Redirect?
        if (in_array($code, [301, 302, 303, 307, 308], true) && $location !== '') {
            @unlink($tmpFile);
            if ($i >= $maxRedirects) {
                http_response_code(502);
                echo 'redirect_limit';
                exit;
            }
            $next = img_proxy_join_url($currentUrlNorm, $location);
            if ($next === null) {
                http_response_code(502);
                echo 'redirect_invalid';
                exit;
            }
            $currentUrl = $next;
            continue;
        }

        if ($code >= 400 || !is_file($tmpFile) || filesize($tmpFile) === 0) {
            @unlink($tmpFile);
            http_response_code(502);
            echo 'upstream_error';
            exit;
        }

        $mime = strtolower(trim(explode(';', $finalMime, 2)[0]));
        if (!in_array($mime, $allowedMimes, true)) {
            @unlink($tmpFile);
            http_response_code(415);
            echo 'unsupported_media_type';
            exit;
        }

        $ext = img_proxy_mime_to_ext($mime);
        if ($ext === null) {
            @unlink($tmpFile);
            http_response_code(415);
            echo 'unsupported_media_type';
            exit;
        }

        $finalPath = rtrim($cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $hash . '.' . $ext;
        $typePath = rtrim($cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $hash . '.type';
        if (!@rename($tmpFile, $finalPath)) {
            if (!@copy($tmpFile, $finalPath)) {
                @unlink($tmpFile);
                http_response_code(500);
                echo 'cache_error';
                exit;
            }
            @unlink($tmpFile);
        }
        @file_put_contents($typePath, $mime, LOCK_EX);

        img_proxy_send_file($finalPath, $mime);
    }

    http_response_code(502);
    echo 'upstream_error';
    exit;
} finally {
    if (is_resource($lockFp)) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }
}
