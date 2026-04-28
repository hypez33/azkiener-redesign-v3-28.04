<?php
/**
 * Site Analytics (privacy-first, cookieless)
 * Aggregated counters only, no IPs, no full UA, no full referrers.
 */

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

const SITE_ANALYTICS_VERSION = 1;
const SITE_ANALYTICS_MAX_DAYS = 400;
const SITE_ANALYTICS_TOP_LIMIT = 300;

function site_analytics_db_enabled(): bool
{
    return db_available() && db();
}

function site_analytics_file(): string
{
    $cfg = cfg();
    $base = rtrim((string)($cfg['STORAGE'] ?? ''), '/');
    if ($base === '') {
        $base = dirname(__DIR__, 2) . '/storage';
    }
    return $base . '/site_analytics.json';
}

function site_analytics_error_file(): string
{
    return dirname(site_analytics_file()) . '/analytics_last_error.txt';
}

function site_analytics_set_last_error(string $message): void
{
    $message = site_analytics_clean_string($message, 500);
    $GLOBALS['SITE_ANALYTICS_LAST_ERROR'] = $message;
    $cfg = cfg();
    $storage = (string)($cfg['STORAGE'] ?? '');
    if ($storage !== '' && is_dir($storage) && is_writable($storage)) {
        @file_put_contents(site_analytics_error_file(), gmdate('c') . ' ' . $message);
    }
}

function site_analytics_clear_last_error(): void
{
    unset($GLOBALS['SITE_ANALYTICS_LAST_ERROR']);
    $file = site_analytics_error_file();
    if (is_file($file)) {
        @unlink($file);
    }
}

function site_analytics_get_last_error(): ?string
{
    if (isset($GLOBALS['SITE_ANALYTICS_LAST_ERROR'])) {
        return (string)$GLOBALS['SITE_ANALYTICS_LAST_ERROR'];
    }
    $file = site_analytics_error_file();
    if (is_file($file)) {
        $raw = trim((string)@file_get_contents($file));
        return $raw !== '' ? $raw : null;
    }
    return null;
}

function site_analytics_default(): array
{
    return [
        'version' => SITE_ANALYTICS_VERSION,
        'updated_at' => null,
        'days' => [],
    ];
}

function site_analytics_load(): array
{
    if (site_analytics_db_enabled()) {
        return [
            'version' => SITE_ANALYTICS_VERSION,
            'updated_at' => db_meta_get('analytics_updated_at'),
            'days' => [],
        ];
    }
    $file = site_analytics_file();
    if (!is_file($file)) {
        return site_analytics_default();
    }

    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return site_analytics_default();
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return site_analytics_default();
    }

    $default = site_analytics_default();
    $data = array_merge($default, $data);
    if (!is_array($data['days'] ?? null)) {
        $data['days'] = [];
    }
    return $data;
}

function site_analytics_save_atomic(string $file, array $data): bool
{
    $data['version'] = SITE_ANALYTICS_VERSION;
    $data['updated_at'] = gmdate('c');

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        site_analytics_set_last_error('json_encode_failed: ' . json_last_error_msg());
        return false;
    }
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        site_analytics_set_last_error('mkdir_failed: ' . $dir);
        return false;
    }
    $tmp = @tempnam($dir, '.tmp_analytics_');
    if ($tmp === false) {
        site_analytics_set_last_error('tempnam_failed: ' . $dir);
        return false;
    }
    $fh = @fopen($tmp, 'wb');
    if ($fh === false) {
        @unlink($tmp);
        site_analytics_set_last_error('fopen_tmp_failed: ' . $tmp);
        return false;
    }
    $written = @fwrite($fh, $json);
    @fflush($fh);
    @fclose($fh);
    @chmod($tmp, 0664);
    if ($written === false) {
        @unlink($tmp);
        site_analytics_set_last_error('write_tmp_failed: ' . $tmp);
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        site_analytics_set_last_error('rename_failed: ' . $tmp . ' -> ' . $file);
        return false;
    }
    return true;
}

function site_analytics_with_lock(callable $fn): bool
{
    if (!ensure_storage()) {
        site_analytics_set_last_error('storage_unavailable');
        error_log('site_analytics: storage unavailable');
        return false;
    }
    $file = site_analytics_file();
    $lockFile = $file . '.lock';
    $lockDir = dirname($lockFile);
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0775, true);
    }
    $lockFp = @fopen($lockFile, 'c+');
    if (!$lockFp) {
        site_analytics_set_last_error('lock_open_failed: ' . $lockFile);
        error_log('site_analytics: cannot open lock file: ' . $lockFile);
        return false;
    }
    if (!@flock($lockFp, LOCK_EX)) {
        site_analytics_set_last_error('lock_failed: ' . $lockFile);
        error_log('site_analytics: cannot lock file: ' . $lockFile);
        fclose($lockFp);
        return false;
    }

    $raw = is_file($file) ? @file_get_contents($file) : '';
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) {
        $data = site_analytics_default();
    }

    $ok = false;
    try {
        $ok = (bool)$fn($data);
    } catch (Throwable $e) {
        $ok = false;
    }

    if ($ok) {
        $ok = site_analytics_save_atomic($file, $data);
        if (!$ok) {
            error_log('site_analytics: failed to write: ' . $file);
        } else {
            site_analytics_clear_last_error();
        }
    }

    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
    return $ok;
}

function site_analytics_clean_string(string $value, int $limit = 200): string
{
    $value = trim($value);
    $value = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit);
    }
    return substr($value, 0, $limit);
}

function site_analytics_extract_path(string $value): string
{
    $value = site_analytics_clean_string($value, 500);
    if ($value === '') {
        return '/';
    }
    $path = parse_url($value, PHP_URL_PATH);
    $path = $path !== null ? (string)$path : $value;
    $path = trim($path);
    if ($path === '') {
        return '/';
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    $path = preg_replace('/\s+/', ' ', $path);
    return site_analytics_clean_string($path, 200);
}

function site_analytics_extract_ref_host(string $ref): string
{
    $ref = site_analytics_clean_string($ref, 500);
    if ($ref === '') {
        return 'direct';
    }
    $host = parse_url($ref, PHP_URL_HOST);
    $host = $host ? strtolower($host) : '';
    if ($host === '') {
        return 'direct';
    }
    $host = preg_replace('/[^a-z0-9\.-]/i', '', $host);
    return site_analytics_clean_string($host, 120) ?: 'direct';
}

function site_analytics_should_ignore_path(string $path): bool
{
    $path = strtolower($path);
    $ignorePrefixes = [
        '/admin',
        '/api',
        '/assets',
        '/storage',
        '/cron',
    ];
    foreach ($ignorePrefixes as $prefix) {
        if (str_starts_with($path, $prefix)) {
            return true;
        }
    }
    return false;
}

function site_analytics_is_bot(string $ua): bool
{
    if ($ua === '') {
        return false;
    }
    return (bool)preg_match('/bot|crawl|spider|slurp|bingbot|googlebot|duckduckbot|baiduspider|yandex|facebot|ia_archiver/i', $ua);
}

function site_analytics_parse_ua(string $ua): array
{
    $ua = strtolower($ua);

    $device = 'desktop';
    if (str_contains($ua, 'ipad') || str_contains($ua, 'tablet')) {
        $device = 'tablet';
    } elseif (str_contains($ua, 'mobi') || str_contains($ua, 'iphone') || str_contains($ua, 'android')) {
        $device = 'mobile';
    }

    $browser = 'Other';
    if (str_contains($ua, 'edg/')) {
        $browser = 'Edge';
    } elseif (str_contains($ua, 'chrome/') && !str_contains($ua, 'edg/') && !str_contains($ua, 'opr/')) {
        $browser = 'Chrome';
    } elseif (str_contains($ua, 'safari/') && !str_contains($ua, 'chrome/') && !str_contains($ua, 'edg/')) {
        $browser = 'Safari';
    } elseif (str_contains($ua, 'firefox/')) {
        $browser = 'Firefox';
    }

    $os = 'Other';
    if (str_contains($ua, 'windows')) {
        $os = 'Windows';
    } elseif (str_contains($ua, 'mac os x') || str_contains($ua, 'macintosh')) {
        $os = 'macOS';
    } elseif (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ios')) {
        $os = 'iOS';
    } elseif (str_contains($ua, 'android')) {
        $os = 'Android';
    } elseif (str_contains($ua, 'linux')) {
        $os = 'Linux';
    }

    return [
        'device_type' => $device,
        'browser' => $browser,
        'os' => $os,
    ];
}

function site_analytics_trim_top(array $map, int $limit = SITE_ANALYTICS_TOP_LIMIT): array
{
    if ($limit <= 0 || count($map) <= $limit) {
        return $map;
    }
    arsort($map);
    return array_slice($map, 0, $limit, true);
}

function site_analytics_prune_days(array &$days): void
{
    if (empty($days)) {
        return;
    }
    $cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-' . SITE_ANALYTICS_MAX_DAYS . ' days')->format('Y-m-d');
    foreach ($days as $date => $_) {
        if ($date < $cutoff) {
            unset($days[$date]);
        }
    }
}

function site_analytics_track_pageview(string $pagePath, string $referrerHost, string $uaString): bool
{
    site_analytics_clear_last_error();
    $pagePath = site_analytics_extract_path($pagePath);
    if ($pagePath === '' || site_analytics_should_ignore_path($pagePath)) {
        return false;
    }

    $uaString = site_analytics_clean_string($uaString, 300);
    if (site_analytics_is_bot($uaString)) {
        return false;
    }

    $referrerHost = site_analytics_extract_ref_host($referrerHost);
    $ua = site_analytics_parse_ua($uaString);

    $today = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d');

    if (!site_analytics_db_enabled()) {
        site_analytics_set_last_error('db_unavailable');
        return false;
    }

    $ok = db_exec('INSERT INTO analytics_daily(date, path, ref_host, device_type, browser, os, count)
        VALUES(:date, :path, :ref, :device, :browser, :os, 1)
        ON CONFLICT(date, path, ref_host, device_type, browser, os)
        DO UPDATE SET count = count + 1', [
        'date' => $today,
        'path' => $pagePath,
        'ref' => $referrerHost,
        'device' => $ua['device_type'],
        'browser' => $ua['browser'],
        'os' => $ua['os'],
    ]);
    if (!$ok) {
        site_analytics_set_last_error(db_get_last_error() ?: 'db_write_failed');
    } else {
        db_meta_set('analytics_updated_at', gmdate('c'));
    }
    return $ok;
}

function site_analytics_track_event(string $eventName, array $context = []): bool
{
    $eventName = strtolower(site_analytics_clean_string($eventName, 50));
    if ($eventName === '' || !preg_match('/^[a-z0-9_\-]+$/', $eventName)) {
        return false;
    }

    $today = (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d');

    if (!site_analytics_db_enabled()) {
        site_analytics_set_last_error('db_unavailable');
        return false;
    }

    $ok = db_exec('INSERT INTO analytics_events_daily(date, event, count)
        VALUES(:date, :event, 1)
        ON CONFLICT(date, event) DO UPDATE SET count = count + 1', [
        'date' => $today,
        'event' => $eventName,
    ]);
    if (!$ok) {
        site_analytics_set_last_error(db_get_last_error() ?: 'db_write_failed');
    } else {
        db_meta_set('analytics_updated_at', gmdate('c'));
    }
    return $ok;
}

function site_analytics_collect_event_names(array $data): array
{
    $names = [];
    foreach (($data['days'] ?? []) as $day) {
        foreach (($day['events'] ?? []) as $name => $_count) {
            $names[$name] = true;
        }
    }
    $default = ['contact_submitted', 'appointment_booked'];
    foreach ($default as $name) {
        $names[$name] = true;
    }
    return array_values(array_keys($names));
}

function site_analytics_get_summary(int $days, ?array $data = null): array
{
    $days = max(1, min(3650, $days));
    if (site_analytics_db_enabled()) {
        $labels = [];
        $pageviewsSeries = [];
        $eventsSeries = [];
        $eventsTotal = [];
        $pageviewsTotal = 0;

        $eventNames = site_analytics_collect_event_names(['days' => []]);
        $eventRows = db_all('SELECT DISTINCT event FROM analytics_events_daily', []);
        foreach ($eventRows as $row) {
            if (!empty($row['event'])) {
                $eventNames[] = (string)$row['event'];
            }
        }
        $eventNames = array_values(array_unique($eventNames));
        foreach ($eventNames as $name) {
            $eventsSeries[$name] = [];
            $eventsTotal[$name] = 0;
        }

        $now = new DateTime('now', new DateTimeZone('UTC'));
        $cutoff = (clone $now)->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

        $rows = db_all('SELECT date, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY date', [
            'cutoff' => $cutoff,
        ]);
        $map = [];
        foreach ($rows as $row) {
            $map[$row['date']] = (int)$row['total'];
        }

        $eventRows = db_all('SELECT date, event, count FROM analytics_events_daily WHERE date >= :cutoff', [
            'cutoff' => $cutoff,
        ]);
        $eventMap = [];
        foreach ($eventRows as $row) {
            $eventMap[$row['date']][$row['event']] = (int)$row['count'];
            $eventsTotal[$row['event']] = ($eventsTotal[$row['event']] ?? 0) + (int)$row['count'];
            if (!isset($eventsSeries[$row['event']])) {
                $eventsSeries[$row['event']] = [];
            }
        }

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = (clone $now)->modify("-{$i} days")->format('Y-m-d');
            $labels[] = $date;
            $pv = (int)($map[$date] ?? 0);
            $pageviewsSeries[] = $pv;
            $pageviewsTotal += $pv;
            foreach ($eventsSeries as $name => $_) {
                $eventsSeries[$name][] = (int)($eventMap[$date][$name] ?? 0);
            }
        }

        $eventsAll = array_sum($eventsTotal);

        return [
            'days' => $days,
            'pageviews_total' => $pageviewsTotal,
            'events' => $eventsTotal,
            'events_total' => $eventsAll,
            'timeseries' => [
                'labels' => $labels,
                'pageviews' => $pageviewsSeries,
                'events' => $eventsSeries,
            ],
        ];
    }
    $data = $data ?? site_analytics_load();
    $labels = [];
    $pageviewsSeries = [];
    $eventsSeries = [];
    $eventsTotal = [];
    $pageviewsTotal = 0;

    $eventNames = site_analytics_collect_event_names($data);
    foreach ($eventNames as $name) {
        $eventsSeries[$name] = [];
        $eventsTotal[$name] = 0;
    }

    $now = new DateTime('now', new DateTimeZone('UTC'));
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = (clone $now)->modify("-{$i} days")->format('Y-m-d');
        $labels[] = $date;
        $day = $data['days'][$date] ?? [];
        $pv = (int)($day['pageviews_total'] ?? 0);
        $pageviewsSeries[] = $pv;
        $pageviewsTotal += $pv;

        foreach ($eventNames as $name) {
            $count = (int)($day['events'][$name] ?? 0);
            $eventsSeries[$name][] = $count;
            $eventsTotal[$name] += $count;
        }
    }

    $eventsAll = array_sum($eventsTotal);

    return [
        'days' => $days,
        'pageviews_total' => $pageviewsTotal,
        'events' => $eventsTotal,
        'events_total' => $eventsAll,
        'timeseries' => [
            'labels' => $labels,
            'pageviews' => $pageviewsSeries,
            'events' => $eventsSeries,
        ],
    ];
}

function site_analytics_get_top_pages(int $days, int $limit = 10, ?array $data = null): array
{
    $days = max(1, min(3650, $days));
    $limit = max(1, min(500, $limit));
    if (site_analytics_db_enabled()) {
        $cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $rows = db_all('SELECT path, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY path ORDER BY total DESC LIMIT ' . (int)$limit, [
            'cutoff' => $cutoff,
        ]);
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['page' => (string)$row['path'], 'views' => (int)$row['total']];
        }
        return $out;
    }
    $data = $data ?? site_analytics_load();
    $totals = [];

    $cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
    foreach (($data['days'] ?? []) as $date => $day) {
        if ($date < $cutoff) {
            continue;
        }
        foreach (($day['pages'] ?? []) as $page => $count) {
            $totals[$page] = (int)($totals[$page] ?? 0) + (int)$count;
        }
    }

    arsort($totals);
    $totals = array_slice($totals, 0, $limit, true);
    $out = [];
    foreach ($totals as $page => $count) {
        $out[] = ['page' => $page, 'views' => (int)$count];
    }
    return $out;
}

function site_analytics_get_distributions(int $days, ?array $data = null): array
{
    $days = max(1, min(3650, $days));
    if (site_analytics_db_enabled()) {
        $cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

        $devices = [];
        $browsers = [];
        $os = [];
        $referrers = [];

        $rows = db_all('SELECT device_type, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY device_type', ['cutoff' => $cutoff]);
        foreach ($rows as $row) {
            $devices[$row['device_type']] = (int)$row['total'];
        }
        $rows = db_all('SELECT browser, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY browser', ['cutoff' => $cutoff]);
        foreach ($rows as $row) {
            $browsers[$row['browser']] = (int)$row['total'];
        }
        $rows = db_all('SELECT os, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY os', ['cutoff' => $cutoff]);
        foreach ($rows as $row) {
            $os[$row['os']] = (int)$row['total'];
        }
        $rows = db_all('SELECT ref_host, SUM(count) as total FROM analytics_daily WHERE date >= :cutoff GROUP BY ref_host', ['cutoff' => $cutoff]);
        foreach ($rows as $row) {
            $referrers[$row['ref_host']] = (int)$row['total'];
        }

        arsort($devices);
        arsort($browsers);
        arsort($os);
        arsort($referrers);

        return [
            'devices' => $devices,
            'browsers' => $browsers,
            'os' => $os,
            'referrers' => $referrers,
        ];
    }
    $data = $data ?? site_analytics_load();
    $cutoff = (new DateTime('now', new DateTimeZone('UTC')))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');

    $devices = [];
    $browsers = [];
    $os = [];
    $referrers = [];

    foreach (($data['days'] ?? []) as $date => $day) {
        if ($date < $cutoff) {
            continue;
        }
        foreach (($day['devices'] ?? []) as $k => $v) {
            $devices[$k] = (int)($devices[$k] ?? 0) + (int)$v;
        }
        foreach (($day['browsers'] ?? []) as $k => $v) {
            $browsers[$k] = (int)($browsers[$k] ?? 0) + (int)$v;
        }
        foreach (($day['os'] ?? []) as $k => $v) {
            $os[$k] = (int)($os[$k] ?? 0) + (int)$v;
        }
        foreach (($day['referrers'] ?? []) as $k => $v) {
            $referrers[$k] = (int)($referrers[$k] ?? 0) + (int)$v;
        }
    }

    arsort($devices);
    arsort($browsers);
    arsort($os);
    arsort($referrers);

    return [
        'devices' => $devices,
        'browsers' => $browsers,
        'os' => $os,
        'referrers' => $referrers,
    ];
}
