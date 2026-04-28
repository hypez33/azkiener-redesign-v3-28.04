<?php
/**
 * Fahrzeug-Statistiken (Views, Interaktionen, Conversions)
 * SQLite-Backend (Legacy JSON nur als Read-Fallback).
 */

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

const VEHICLE_STATS_FILE = __DIR__ . '/../../storage/vehicle_stats.json';
const VEHICLE_STATS_VERSION = '1.0';

/**
 * Laden der Statistiken mit Fallback
 */
function vehicle_stats_load(): array
{
    $default = [
        'version' => VEHICLE_STATS_VERSION,
        'updated_at' => null,
        'vehicles' => [],
        'mobile_de_sync' => [
            'mobile_seller_id' => null,
            'seller_id_cached_at' => null,
            'last_sync' => null,
            'sync_status' => 'idle',
            'vehicles_synced' => 0,
            'errors' => [],
        ],
        'global_stats' => [
            'total_views' => 0,
            'total_interactions' => 0,
            'total_conversions' => 0,
        ],
    ];

    if (db_available() && db()) {
        $out = $default;
        $out['updated_at'] = db_meta_get('vehicle_stats_updated_at');

        $mobileSync = db_one('SELECT value FROM vehicle_stats_global WHERE key = :key', ['key' => 'mobile_de_sync']);
        if (!empty($mobileSync['value'])) {
            $decoded = json_decode((string)$mobileSync['value'], true);
            if (is_array($decoded)) {
                $out['mobile_de_sync'] = array_merge($default['mobile_de_sync'], $decoded);
                if (!is_array($out['mobile_de_sync']['errors'])) {
                    $out['mobile_de_sync']['errors'] = [];
                }
            }
        }

        $viewMap = [];
        $viewRows = db_all('SELECT adId, date, count FROM vehicle_stats_views_daily', []);
        foreach ($viewRows as $row) {
            $viewMap[$row['adId']][$row['date']] = (int)$row['count'];
        }

        $rows = db_all('SELECT v.adId, v.title, v.first_seen, v.last_viewed, v.mobile_de_json,
            c.views_total, c.contact_click, c.appointment_click, c.phone_click, c.whatsapp_click,
            c.contact_submitted, c.appointment_booked
            FROM vehicle_stats_vehicles v
            LEFT JOIN vehicle_stats_counters c ON v.adId = c.adId', []);

        $totalViews = 0;
        $totalInteractions = 0;
        $totalConversions = 0;

        foreach ($rows as $row) {
            $adId = (string)$row['adId'];
            $viewsTotal = (int)($row['views_total'] ?? 0);
            $interactions = [
                'contact_click' => (int)($row['contact_click'] ?? 0),
                'appointment_click' => (int)($row['appointment_click'] ?? 0),
                'phone_click' => (int)($row['phone_click'] ?? 0),
                'whatsapp_click' => (int)($row['whatsapp_click'] ?? 0),
            ];
            $conversions = [
                'contact_submitted' => (int)($row['contact_submitted'] ?? 0),
                'appointment_booked' => (int)($row['appointment_booked'] ?? 0),
            ];

            $entry = [
                'adId' => $adId,
                'title' => $row['title'] ?? $adId,
                'stats' => [
                    'views' => [
                        'total' => $viewsTotal,
                        'by_date' => $viewMap[$adId] ?? [],
                    ],
                    'interactions' => $interactions,
                    'conversions' => $conversions,
                    'first_seen' => $row['first_seen'] ?? null,
                    'last_viewed' => $row['last_viewed'] ?? null,
                ],
            ];

            if (!empty($row['mobile_de_json'])) {
                $mobile = json_decode((string)$row['mobile_de_json'], true);
                if (is_array($mobile)) {
                    $entry['mobile_de'] = $mobile;
                }
            }

            $out['vehicles'][$adId] = $entry;
            $totalViews += $viewsTotal;
            $totalInteractions += array_sum($interactions);
            $totalConversions += array_sum($conversions);
        }

        $out['global_stats'] = [
            'total_views' => $totalViews,
            'total_interactions' => $totalInteractions,
            'total_conversions' => $totalConversions,
        ];

        return $out;
    }

    if (!is_file(VEHICLE_STATS_FILE)) {
        return $default;
    }

    $json = file_get_contents(VEHICLE_STATS_FILE);
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return $default;
    }
    $data = array_merge($default, $data);
    $data['mobile_de_sync'] = array_merge($default['mobile_de_sync'], $data['mobile_de_sync'] ?? []);
    if (!is_array($data['mobile_de_sync']['errors'])) {
        $data['mobile_de_sync']['errors'] = [];
    }
    return $data;
}

/**
 * Speichern der Statistiken (atomic)
 */
function vehicle_stats_save(array $data): bool
{
    if (db_available() && db()) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM vehicle_stats_views_daily');
            $pdo->exec('DELETE FROM vehicle_stats_counters');
            $pdo->exec('DELETE FROM vehicle_stats_vehicles');

            $vehicles = $data['vehicles'] ?? [];
            if (is_array($vehicles)) {
                $vehStmt = $pdo->prepare('INSERT INTO vehicle_stats_vehicles(adId, title, first_seen, last_viewed, mobile_de_json)
                    VALUES(:id, :title, :first, :last, :mobile)');
                $cntStmt = $pdo->prepare('INSERT INTO vehicle_stats_counters(adId, views_total, contact_click, appointment_click, phone_click, whatsapp_click, contact_submitted, appointment_booked)
                    VALUES(:id, :views, :contact, :appointment, :phone, :whatsapp, :contact_submitted, :appointment_booked)');
                $viewStmt = $pdo->prepare('INSERT INTO vehicle_stats_views_daily(adId, date, count) VALUES(:id, :date, :count)');

                foreach ($vehicles as $id => $entry) {
                    if (!is_array($entry)) continue;
                    $stats = $entry['stats'] ?? [];
                    $views = $stats['views'] ?? [];
                    $byDate = $views['by_date'] ?? [];
                    $interactions = $stats['interactions'] ?? [];
                    $conversions = $stats['conversions'] ?? [];
                    $vehStmt->execute([
                        'id' => (string)$id,
                        'title' => (string)($entry['title'] ?? $id),
                        'first' => (string)($stats['first_seen'] ?? ''),
                        'last' => (string)($stats['last_viewed'] ?? ''),
                        'mobile' => isset($entry['mobile_de']) ? json_encode($entry['mobile_de'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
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
                            $viewStmt->execute([
                                'id' => (string)$id,
                                'date' => (string)$date,
                                'count' => (int)$count,
                            ]);
                        }
                    }
                }
            }

            if (is_array($data['mobile_de_sync'] ?? null)) {
                db_exec('INSERT INTO vehicle_stats_global(key, value) VALUES(:key, :value)
                    ON CONFLICT(key) DO UPDATE SET value = excluded.value', [
                    'key' => 'mobile_de_sync',
                    'value' => json_encode($data['mobile_de_sync'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }

            if (is_array($data['global_stats'] ?? null)) {
                db_exec('INSERT INTO vehicle_stats_global(key, value) VALUES(:key, :value)
                    ON CONFLICT(key) DO UPDATE SET value = excluded.value', [
                    'key' => 'global_stats',
                    'value' => json_encode($data['global_stats'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            }

            db_meta_set('vehicle_stats_updated_at', gmdate('c'));
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            return false;
        }
    }
    error_log('vehicle_stats_save: db unavailable');
    return false;
}

/**
 * Track ein Event
 */
function vehicle_stats_track(string $event, string $vehicleId, string $vehicleTitle = ''): bool
{
    $allowed = [
        'view',
        'contact_click',
        'appointment_click',
        'phone_click',
        'whatsapp_click',
        'contact_submitted',
        'appointment_booked',
    ];
    if (!in_array($event, $allowed, true) || $vehicleId === '') {
        return false;
    }

    // Session-basierte Deduplizierung für Views
    if ($event === 'view') {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $seen = $_SESSION['veh_viewed'] ?? [];
        if (in_array($vehicleId, $seen, true)) {
            return true;
        }
        $seen[] = $vehicleId;
        $_SESSION['veh_viewed'] = $seen;
    }

    $today = date('Y-m-d');
    $now = gmdate('c');

    if (db_available() && db()) {
        if ($event === 'view') {
            db_exec('INSERT INTO vehicle_stats_vehicles(adId, title, first_seen, last_viewed)
                VALUES(:id, :title, :first, :last)
                ON CONFLICT(adId) DO UPDATE SET title = CASE WHEN excluded.title != "" THEN excluded.title ELSE title END,
                last_viewed = excluded.last_viewed', [
                'id' => $vehicleId,
                'title' => $vehicleTitle,
                'first' => $now,
                'last' => $now,
            ]);
            db_exec('INSERT INTO vehicle_stats_counters(adId, views_total) VALUES(:id, 1)
                ON CONFLICT(adId) DO UPDATE SET views_total = views_total + 1', ['id' => $vehicleId]);
            db_exec('INSERT INTO vehicle_stats_views_daily(adId, date, count) VALUES(:id, :date, 1)
                ON CONFLICT(adId, date) DO UPDATE SET count = count + 1', [
                'id' => $vehicleId,
                'date' => $today,
            ]);
        } else {
            db_exec('INSERT INTO vehicle_stats_vehicles(adId, title, first_seen, last_viewed)
                VALUES(:id, :title, :first, NULL)
                ON CONFLICT(adId) DO UPDATE SET title = CASE WHEN excluded.title != "" THEN excluded.title ELSE title END', [
                'id' => $vehicleId,
                'title' => $vehicleTitle,
                'first' => $now,
            ]);
        }

        $columnMap = [
            'contact_click' => 'contact_click',
            'appointment_click' => 'appointment_click',
            'phone_click' => 'phone_click',
            'whatsapp_click' => 'whatsapp_click',
            'contact_submitted' => 'contact_submitted',
            'appointment_booked' => 'appointment_booked',
        ];
        if ($event !== 'view' && isset($columnMap[$event])) {
            $col = $columnMap[$event];
            db_exec('INSERT INTO vehicle_stats_counters(adId, ' . $col . ') VALUES(:id, 1)
                ON CONFLICT(adId) DO UPDATE SET ' . $col . ' = ' . $col . ' + 1', ['id' => $vehicleId]);
        }

        db_meta_set('vehicle_stats_updated_at', gmdate('c'));
        return true;
    }
    error_log('vehicle_stats_track: db unavailable');
    return false;
}

/**
 * Top Fahrzeuge nach Views (zeitlicher Filter optional)
 */
function vehicle_stats_top(int $limit = 10, int $days = 0): array
{
    $stats = vehicle_stats_load();
    $vehicles = $stats['vehicles'] ?? [];
    $list = [];
    $cutoff = $days > 0 ? date('Y-m-d', strtotime("-{$days} days")) : null;

    foreach ($vehicles as $id => $data) {
        $viewsTotal = (int)($data['stats']['views']['total'] ?? 0);
        if ($cutoff) {
            $recent = 0;
            foreach ($data['stats']['views']['by_date'] ?? [] as $d => $cnt) {
                if ($d >= $cutoff) {
                    $recent += (int)$cnt;
                }
            }
            $viewsTotal = $recent;
        }

        $interactions = array_sum($data['stats']['interactions'] ?? []);
        $conversions = array_sum($data['stats']['conversions'] ?? []);
        $rate = $viewsTotal > 0 ? round(($conversions / $viewsTotal) * 100, 2) : 0.0;

        $list[] = [
            'adId' => $id,
            'title' => $data['title'] ?? $id,
            'views' => $viewsTotal,
            'interactions' => $interactions,
            'conversions' => $conversions,
            'conversion_rate' => $rate,
            'last_viewed' => $data['stats']['last_viewed'] ?? null,
        ];
    }

    usort($list, fn($a, $b) => $b['views'] <=> $a['views']);
    return array_slice($list, 0, $limit);
}

/**
 * Zusammenfassung für Dashboard
 */
function vehicle_stats_summary(): array
{
    $stats = vehicle_stats_load();
    $vehicles = $stats['vehicles'] ?? [];

    $totalViews = 0;
    $totalInteractions = 0;
    $totalConversions = 0;
    $last7 = 0;
    $last30 = 0;
    $cut7 = date('Y-m-d', strtotime('-7 days'));
    $cut30 = date('Y-m-d', strtotime('-30 days'));

    foreach ($vehicles as $data) {
        $totalViews += (int)($data['stats']['views']['total'] ?? 0);
        $totalInteractions += array_sum($data['stats']['interactions'] ?? []);
        $totalConversions += array_sum($data['stats']['conversions'] ?? []);
        foreach ($data['stats']['views']['by_date'] ?? [] as $d => $cnt) {
            if ($d >= $cut7) $last7 += (int)$cnt;
            if ($d >= $cut30) $last30 += (int)$cnt;
        }
    }

    $rate = $totalViews > 0 ? round(($totalConversions / $totalViews) * 100, 2) : 0.0;

    return [
        'total_views' => $totalViews,
        'total_interactions' => $totalInteractions,
        'total_conversions' => $totalConversions,
        'last7' => $last7,
        'last30' => $last30,
        'conversion_rate' => $rate,
        'top' => vehicle_stats_top(10, 30),
    ];
}
