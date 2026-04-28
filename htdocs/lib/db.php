<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db_cfg(): array
{
    static $cfg = null;
    if (is_array($cfg)) {
        return $cfg;
    }
    $cfg = require __DIR__ . '/config.php';
    return $cfg;
}

function db_set_last_error(string $message): void
{
    $GLOBALS['DB_LAST_ERROR'] = $message;
}

function db_get_last_error(): ?string
{
    return isset($GLOBALS['DB_LAST_ERROR']) ? (string)$GLOBALS['DB_LAST_ERROR'] : null;
}

function db_available(): bool
{
    $ok = extension_loaded('pdo_sqlite') && class_exists('PDO');
    if (!$ok) {
        db_set_last_error('pdo_sqlite_missing');
    }
    return $ok;
}

function db_path(): string
{
    $cfg = db_cfg();
    return (string)($cfg['DB_PATH'] ?? '');
}

function db(): ?PDO
{
    static $pdo = null;
    static $initialized = false;

    if (!db_available()) {
        db_set_last_error('pdo_sqlite_missing');
        return null;
    }

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = db_path();
    if ($path === '') {
        db_set_last_error('db_path_missing');
        return null;
    }

    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    try {
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        db_set_last_error('db_connect_failed: ' . $e->getMessage());
        return null;
    }

    if (!$initialized) {
        $initialized = true;
        db_init_with($pdo);
    }

    return $pdo;
}

function db_exec(string $sql, array $params = []): bool
{
    $pdo = db();
    if (!$pdo) {
        return false;
    }
    $attempts = 0;
    while ($attempts < 2) {
        try {
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            $attempts++;
            if (stripos($e->getMessage(), 'database is locked') !== false && $attempts < 2) {
                usleep(150000);
                continue;
            }
            db_set_last_error('db_exec_failed: ' . $e->getMessage());
            return false;
        }
    }
    return false;
}

function db_one(string $sql, array $params = []): ?array
{
    $pdo = db();
    if (!$pdo) {
        return null;
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    } catch (PDOException $e) {
        db_set_last_error('db_one_failed: ' . $e->getMessage());
        return null;
    }
}

function db_all(string $sql, array $params = []): array
{
    $pdo = db();
    if (!$pdo) {
        return [];
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    } catch (PDOException $e) {
        db_set_last_error('db_all_failed: ' . $e->getMessage());
        return [];
    }
}

function db_meta_get(string $key): ?string
{
    $row = db_one('SELECT value FROM app_meta WHERE key = :key', ['key' => $key]);
    return $row['value'] ?? null;
}

function db_meta_set(string $key, string $value): bool
{
    return db_exec(
        'INSERT INTO app_meta(key, value) VALUES(:key, :value) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
        ['key' => $key, 'value' => $value]
    );
}

function db_init(): bool
{
    $pdo = db();
    if (!$pdo) {
        return false;
    }
    return true;
}

function db_init_with(PDO $pdo): void
{
    $cfg = db_cfg();
    $busy = (int)($cfg['DB_BUSY_TIMEOUT_MS'] ?? 5000);

    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA synchronous = NORMAL;');
    $pdo->exec('PRAGMA busy_timeout = ' . $busy . ';');

    $pdo->exec('CREATE TABLE IF NOT EXISTS app_meta (key TEXT PRIMARY KEY, value TEXT);');
    $pdo->exec('CREATE TABLE IF NOT EXISTS visits_daily (date TEXT PRIMARY KEY, count INTEGER NOT NULL);');
    $pdo->exec('CREATE TABLE IF NOT EXISTS analytics_daily (
        date TEXT NOT NULL,
        path TEXT NOT NULL,
        ref_host TEXT NOT NULL,
        device_type TEXT NOT NULL,
        browser TEXT NOT NULL,
        os TEXT NOT NULL,
        count INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(date, path, ref_host, device_type, browser, os)
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS analytics_events_daily (
        date TEXT NOT NULL,
        event TEXT NOT NULL,
        count INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(date, event)
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS cache_kv (
        key TEXT PRIMARY KEY,
        ts INTEGER NOT NULL,
        payload TEXT NOT NULL
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at TEXT NOT NULL,
        name TEXT,
        email TEXT,
        phone TEXT,
        message TEXT,
        subject TEXT,
        vehicle_id TEXT,
        privacy_accepted INTEGER NOT NULL DEFAULT 0,
        source TEXT,
        read INTEGER NOT NULL DEFAULT 0,
        read_at TEXT,
        read_by TEXT,
        deleted INTEGER NOT NULL DEFAULT 0,
        deleted_at TEXT,
        deleted_by TEXT
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS rate_limits (
        scope TEXT NOT NULL,
        bucket TEXT NOT NULL,
        subject_hash TEXT NOT NULL,
        ts INTEGER NOT NULL
    );');
    $pdo->exec('CREATE INDEX IF NOT EXISTS rate_limits_idx ON rate_limits(scope, bucket, subject_hash, ts);');
    $pdo->exec('CREATE TABLE IF NOT EXISTS newsletter_unsubscribes (
        email TEXT PRIMARY KEY,
        created_at TEXT NOT NULL,
        source TEXT
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS ai_titles (
        item_id TEXT PRIMARY KEY,
        title TEXT NOT NULL,
        updated_at TEXT NOT NULL
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS vehicle_stats_vehicles (
        adId TEXT PRIMARY KEY,
        title TEXT,
        first_seen TEXT,
        last_viewed TEXT,
        mobile_de_json TEXT
    );');
    try {
        $pdo->exec('ALTER TABLE vehicle_stats_vehicles ADD COLUMN mobile_de_json TEXT');
    } catch (Throwable $e) {
        // ignore if column exists
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS vehicle_stats_views_daily (
        adId TEXT NOT NULL,
        date TEXT NOT NULL,
        count INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(adId, date)
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS vehicle_stats_counters (
        adId TEXT PRIMARY KEY,
        views_total INTEGER NOT NULL DEFAULT 0,
        contact_click INTEGER NOT NULL DEFAULT 0,
        appointment_click INTEGER NOT NULL DEFAULT 0,
        phone_click INTEGER NOT NULL DEFAULT 0,
        whatsapp_click INTEGER NOT NULL DEFAULT 0,
        contact_submitted INTEGER NOT NULL DEFAULT 0,
        appointment_booked INTEGER NOT NULL DEFAULT 0
    );');
    $pdo->exec('CREATE TABLE IF NOT EXISTS vehicle_stats_global (
        key TEXT PRIMARY KEY,
        value TEXT
    );');

    $pdo->exec('CREATE INDEX IF NOT EXISTS analytics_daily_date_idx ON analytics_daily(date);');
    $pdo->exec('CREATE INDEX IF NOT EXISTS analytics_daily_path_idx ON analytics_daily(path, date);');
    $pdo->exec('CREATE INDEX IF NOT EXISTS vehicle_stats_views_date_idx ON vehicle_stats_views_daily(date);');

    if (db_meta_get('migration_done') !== '1') {
        $ok = db_migrate_legacy($pdo);
        if ($ok) {
            db_meta_set('migration_done', '1');
            db_meta_set('migration_at', gmdate('c'));
        }
    }
}

function db_legacy_storage_paths(): array
{
    $cfg = db_cfg();
    $root = (string)($cfg['ROOT'] ?? '');
    $primary = (string)($cfg['STORAGE'] ?? '');
    $candidates = [
        $primary,
        $root !== '' ? $root . '/storage' : '',
        $root !== '' ? dirname($root) . '/storage' : '',
        dirname(__DIR__, 2) . '/storage',
    ];
    $paths = [];
    foreach ($candidates as $path) {
        if ($path === '') continue;
        $real = rtrim($path, '/\\');
        if ($real === '' || isset($paths[$real])) continue;
        $paths[$real] = true;
    }
    return array_keys($paths);
}

function db_find_legacy_file(string $relative): ?string
{
    foreach (db_legacy_storage_paths() as $base) {
        $candidate = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . ltrim($relative, '/\\');
        if (is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function db_migrate_legacy(PDO $pdo): bool
{
    $pdo->beginTransaction();

    try {
        // visits.json
        $visitsFile = db_find_legacy_file('visits.json');
        if ($visitsFile) {
            $raw = file_get_contents($visitsFile);
            $visits = json_decode($raw ?: '', true);
            if (is_array($visits) && !empty($visits['days']) && is_array($visits['days'])) {
                $stmt = $pdo->prepare('INSERT INTO visits_daily(date, count) VALUES(:date, :count)
                    ON CONFLICT(date) DO UPDATE SET count = count + excluded.count');
                foreach ($visits['days'] as $date => $count) {
                    if (!is_numeric($count)) continue;
                    $stmt->execute(['date' => $date, 'count' => (int)$count]);
                }
            }
        }

        // site_analytics.json (legacy pages + events)
        $analyticsFile = db_find_legacy_file('site_analytics.json');
        if ($analyticsFile) {
            $raw = file_get_contents($analyticsFile);
            $analytics = json_decode($raw ?: '', true);
            if (is_array($analytics) && !empty($analytics['days']) && is_array($analytics['days'])) {
                $stmt = $pdo->prepare('INSERT INTO analytics_daily(date, path, ref_host, device_type, browser, os, count)
                    VALUES(:date, :path, :ref, :device, :browser, :os, :count)
                    ON CONFLICT(date, path, ref_host, device_type, browser, os) DO UPDATE SET count = count + excluded.count');
                foreach ($analytics['days'] as $date => $day) {
                    if (!is_array($day)) continue;
                    $pages = $day['pages'] ?? [];
                    if (is_array($pages)) {
                        foreach ($pages as $path => $count) {
                            if (!is_numeric($count)) continue;
                            $stmt->execute([
                                'date' => $date,
                                'path' => (string)$path,
                                'ref' => 'legacy',
                                'device' => 'legacy',
                                'browser' => 'legacy',
                                'os' => 'legacy',
                                'count' => (int)$count,
                            ]);
                        }
                    }
                    $events = $day['events'] ?? [];
                    if (is_array($events)) {
                        $evtStmt = $pdo->prepare('INSERT INTO analytics_events_daily(date, event, count)
                            VALUES(:date, :event, :count)
                            ON CONFLICT(date, event) DO UPDATE SET count = count + excluded.count');
                        foreach ($events as $event => $count) {
                            if (!is_numeric($count)) continue;
                            $evtStmt->execute(['date' => $date, 'event' => (string)$event, 'count' => (int)$count]);
                        }
                    }
                }
            }
        }

        // cache.json (inventory)
        $cacheFile = db_find_legacy_file('cache.json');
        $cachePayload = null;
        if ($cacheFile) {
            $cachePayload = file_get_contents($cacheFile);
        } else {
            $cacheBak = db_find_legacy_file('cache.json.bak');
            if ($cacheBak) {
                $cachePayload = file_get_contents($cacheBak);
            }
        }
        if ($cachePayload) {
            $decoded = json_decode($cachePayload, true);
            $ts = is_array($decoded) && isset($decoded['ts']) ? (int)$decoded['ts'] : time();
            $payloadJson = is_string($cachePayload) ? $cachePayload : json_encode($decoded ?? []);
            $stmt = $pdo->prepare('INSERT INTO cache_kv(key, ts, payload) VALUES(:key, :ts, :payload)
                ON CONFLICT(key) DO UPDATE SET ts = excluded.ts, payload = excluded.payload');
            $stmt->execute(['key' => 'inventory', 'ts' => $ts, 'payload' => $payloadJson]);
        }

        // vehicle_stats.json
        $vehicleFile = db_find_legacy_file('vehicle_stats.json');
        if ($vehicleFile) {
            $raw = file_get_contents($vehicleFile);
            $stats = json_decode($raw ?: '', true);
            if (is_array($stats)) {
                $vehicles = $stats['vehicles'] ?? [];
                if (is_array($vehicles)) {
                    $vehStmt = $pdo->prepare('INSERT INTO vehicle_stats_vehicles(adId, title, first_seen, last_viewed, mobile_de_json)
                        VALUES(:id, :title, :first, :last, :mobile)
                        ON CONFLICT(adId) DO UPDATE SET title = excluded.title, first_seen = excluded.first_seen, last_viewed = excluded.last_viewed, mobile_de_json = excluded.mobile_de_json');
                    $cntStmt = $pdo->prepare('INSERT INTO vehicle_stats_counters(adId, views_total, contact_click, appointment_click, phone_click, whatsapp_click, contact_submitted, appointment_booked)
                        VALUES(:id, :views, :contact, :appointment, :phone, :whatsapp, :contact_submitted, :appointment_booked)
                        ON CONFLICT(adId) DO UPDATE SET
                            views_total = excluded.views_total,
                            contact_click = excluded.contact_click,
                            appointment_click = excluded.appointment_click,
                            phone_click = excluded.phone_click,
                            whatsapp_click = excluded.whatsapp_click,
                            contact_submitted = excluded.contact_submitted,
                            appointment_booked = excluded.appointment_booked');
                    $viewStmt = $pdo->prepare('INSERT INTO vehicle_stats_views_daily(adId, date, count)
                        VALUES(:id, :date, :count)
                        ON CONFLICT(adId, date) DO UPDATE SET count = count + excluded.count');
                    foreach ($vehicles as $id => $data) {
                        if (!is_array($data)) continue;
                        $statsEntry = $data['stats'] ?? [];
                        $views = $statsEntry['views'] ?? [];
                        $byDate = $views['by_date'] ?? [];
                        $interactions = $statsEntry['interactions'] ?? [];
                        $conversions = $statsEntry['conversions'] ?? [];
                        $vehStmt->execute([
                            'id' => (string)$id,
                            'title' => (string)($data['title'] ?? ''),
                            'first' => (string)($statsEntry['first_seen'] ?? ''),
                            'last' => (string)($statsEntry['last_viewed'] ?? ''),
                            'mobile' => isset($data['mobile_de']) ? json_encode($data['mobile_de'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                        ]);
                        $cntStmt->execute([
                            'id' => (string)$id,
                            'views' => (int)($views['total'] ?? 0),
                            'contact' => (int)($interactions['contact_click'] ?? 0),
                            'appointment' => (int)($interactions['appointment_click'] ?? 0),
                            'phone' => (int)($interactions['phone_click'] ?? 0),
                            'whatsapp' => (int)($interactions['whatsapp_click'] ?? 0),
                            'contact_submitted' => (int)($conversions['contact_submitted'] ?? 0),
                            'appointment_booked' => (int)($conversions['appointment_booked'] ?? 0),
                        ]);
                        if (is_array($byDate)) {
                            foreach ($byDate as $date => $count) {
                                if (!is_numeric($count)) continue;
                                $viewStmt->execute(['id' => (string)$id, 'date' => (string)$date, 'count' => (int)$count]);
                            }
                        }
                    }
                }
                $global = $stats['global_stats'] ?? null;
                if (is_array($global)) {
                    db_exec('INSERT INTO vehicle_stats_global(key, value) VALUES(:key, :value)
                        ON CONFLICT(key) DO UPDATE SET value = excluded.value', [
                        'key' => 'global_stats',
                        'value' => json_encode($global, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
                $mobileSync = $stats['mobile_de_sync'] ?? null;
                if (is_array($mobileSync)) {
                    db_exec('INSERT INTO vehicle_stats_global(key, value) VALUES(:key, :value)
                        ON CONFLICT(key) DO UPDATE SET value = excluded.value', [
                        'key' => 'mobile_de_sync',
                        'value' => json_encode($mobileSync, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            }
        }

        // unsubscribed.json
        $unsubFile = db_find_legacy_file('unsubscribed.json');
        if ($unsubFile) {
            $raw = file_get_contents($unsubFile);
            $emails = json_decode($raw ?: '', true);
            if (is_array($emails)) {
                $ts = date('c', filemtime($unsubFile) ?: time());
                $stmt = $pdo->prepare('INSERT INTO newsletter_unsubscribes(email, created_at, source)
                    VALUES(:email, :created_at, :source)
                    ON CONFLICT(email) DO UPDATE SET created_at = excluded.created_at');
                foreach ($emails as $email) {
                    if (!is_string($email) || $email === '') continue;
                    $stmt->execute([
                        'email' => strtolower($email),
                        'created_at' => $ts,
                        'source' => 'legacy_json',
                    ]);
                }
            }
        }

        // ai_titles cache directories
        foreach (db_legacy_storage_paths() as $base) {
            $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'ai_titles';
            if (!is_dir($dir)) continue;
            $files = glob($dir . '/*.json') ?: [];
            if (!$files) continue;
            $stmt = $pdo->prepare('INSERT INTO ai_titles(item_id, title, updated_at)
                VALUES(:id, :title, :updated_at)
                ON CONFLICT(item_id) DO UPDATE SET title = excluded.title, updated_at = excluded.updated_at');
            foreach ($files as $file) {
                $raw = file_get_contents($file);
                $data = json_decode($raw ?: '', true);
                if (!is_array($data) || empty($data['text'])) continue;
                $id = pathinfo($file, PATHINFO_FILENAME);
                $updated = $data['cached_at'] ?? date('c', filemtime($file) ?: time());
                $stmt->execute([
                    'id' => (string)$id,
                    'title' => (string)$data['text'],
                    'updated_at' => (string)$updated,
                ]);
            }
            break;
        }

        // contacts (storage/contact/*.json)
        foreach (db_legacy_storage_paths() as $base) {
            $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'contact';
            if (!is_dir($dir)) continue;
            $files = glob($dir . '/*.json') ?: [];
            if (!$files) continue;
            $stmt = $pdo->prepare('INSERT INTO contacts(created_at, name, email, phone, message, subject, vehicle_id, privacy_accepted, source, read, read_at, deleted, deleted_at)
                VALUES(:created_at, :name, :email, :phone, :message, :subject, :vehicle_id, :privacy, :source, :read, :read_at, :deleted, :deleted_at)');
            foreach ($files as $file) {
                $raw = file_get_contents($file);
                $data = json_decode($raw ?: '', true);
                if (!is_array($data)) continue;
                $created = $data['timestamp'] ?? date('c', filemtime($file) ?: time());
                $stmt->execute([
                    'created_at' => (string)$created,
                    'name' => (string)($data['name'] ?? ''),
                    'email' => (string)($data['email'] ?? ''),
                    'phone' => (string)($data['phone'] ?? ''),
                    'message' => (string)($data['message'] ?? ''),
                    'subject' => (string)($data['subject'] ?? ''),
                    'vehicle_id' => (string)($data['vehicle_id'] ?? ''),
                    'privacy' => !empty($data['privacy_accepted']) ? 1 : 0,
                    'source' => (string)($data['source'] ?? 'legacy_json'),
                    'read' => !empty($data['read']) ? 1 : 0,
                    'read_at' => !empty($data['read_at']) ? (string)$data['read_at'] : null,
                    'deleted' => !empty($data['deleted']) ? 1 : 0,
                    'deleted_at' => !empty($data['deleted_at']) ? (string)$data['deleted_at'] : null,
                ]);
            }
            break;
        }

        // rate_limits/inventory_refresh.json
        $rateFile = db_find_legacy_file('rate_limits/inventory_refresh.json');
        if ($rateFile) {
            $raw = file_get_contents($rateFile);
            $rateData = json_decode($raw ?: '', true);
            if (is_array($rateData)) {
                $stmt = $pdo->prepare('INSERT INTO rate_limits(scope, bucket, subject_hash, ts) VALUES(:scope, :bucket, :sub, :ts)');
                $globals = $rateData['global'] ?? [];
                if (is_array($globals)) {
                    foreach ($globals as $bucket => $entries) {
                        if (!is_array($entries)) continue;
                        foreach ($entries as $ts) {
                            if (!is_int($ts)) continue;
                            $stmt->execute(['scope' => 'inventory_refresh', 'bucket' => (string)$bucket, 'sub' => 'global', 'ts' => $ts]);
                        }
                    }
                }
                $ips = $rateData['ips'] ?? [];
                if (is_array($ips)) {
                    foreach ($ips as $bucket => $subjects) {
                        if (!is_array($subjects)) continue;
                        foreach ($subjects as $hash => $entries) {
                            if (!is_array($entries)) continue;
                            foreach ($entries as $ts) {
                                if (!is_int($ts)) continue;
                                $stmt->execute(['scope' => 'inventory_refresh', 'bucket' => (string)$bucket, 'sub' => (string)$hash, 'ts' => $ts]);
                            }
                        }
                    }
                }
            }
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        db_set_last_error('migration_failed: ' . $e->getMessage());
        return false;
    }
}
