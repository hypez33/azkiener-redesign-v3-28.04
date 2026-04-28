<?php
declare(strict_types=1);

require_once __DIR__ . '/utils.php';
require_once __DIR__ . '/vehicle_stats.php';

/**
 * Seller-API configuration bundle
 */
function mobile_de_config(): array
{
    $c = cfg();
    return [
        'base' => rtrim($c['SELLER_API_BASE'] ?? 'https://services.mobile.de', '/'),
        'rate_limit_ms' => max(0, (int)($c['SELLER_API_RATE_LIMIT_MS'] ?? 500)),
        'sync_ttl' => max(0, (int)($c['SELLER_API_SYNC_TTL'] ?? 24 * 3600)),
    ];
}

function mobile_de_normalize_seller_id($value): ?string
{
    if (is_int($value) || is_float($value)) {
        $value = (string)(int)$value;
    }
    if (is_string($value)) {
        $value = trim($value);
        if ($value !== '' && preg_match('/^\d+$/', $value)) {
            return $value;
        }
    }
    return null;
}

function mobile_de_extract_seller_id_from_ad(array $ad): ?string
{
    $candidates = [];
    if (isset($ad['seller']) && is_array($ad['seller'])) {
        $seller = $ad['seller'];
        $candidates[] = $seller['id'] ?? null;
        $candidates[] = $seller['sellerId'] ?? null;
        $candidates[] = $seller['mobileSellerId'] ?? null;
        $candidates[] = $seller['customerId'] ?? null;
        $candidates[] = $seller['customerID'] ?? null;
    }
    $candidates[] = $ad['sellerId'] ?? null;
    $candidates[] = $ad['sellerID'] ?? null;
    $candidates[] = $ad['mobileSellerId'] ?? null;
    $candidates[] = $ad['sellerCustomerId'] ?? null;
    $candidates[] = $ad['customerId'] ?? null;
    $candidates[] = $ad['customerID'] ?? null;

    foreach ($candidates as $candidate) {
        $normalized = mobile_de_normalize_seller_id($candidate);
        if ($normalized !== null) {
            return $normalized;
        }
    }
    return null;
}

function mobile_de_extract_seller_id_from_payload(array $data): ?string
{
    if (isset($data['mobileSellerId'])) {
        $id = mobile_de_normalize_seller_id($data['mobileSellerId']);
        if ($id !== null) {
            return $id;
        }
    }

    if ($id = mobile_de_extract_seller_id_from_ad($data)) {
        return $id;
    }

    $searchResult = $data['searchResult'] ?? null;
    if (is_array($searchResult)) {
        if ($id = mobile_de_extract_seller_id_from_ad($searchResult)) {
            return $id;
        }
    }

    $ads = [];
    if (isset($data['ads']) && is_array($data['ads'])) {
        $ads = $data['ads'];
    }
    if (is_array($searchResult) && isset($searchResult['ads']) && is_array($searchResult['ads'])) {
        $ads = $searchResult['ads'];
    }
    if (empty($ads)) {
        $ads = extract_ads($data);
    }

    foreach ($ads as $ad) {
        if (!is_array($ad)) {
            continue;
        }
        if ($id = mobile_de_extract_seller_id_from_ad($ad)) {
            return $id;
        }
        if (isset($ad['ad']) && is_array($ad['ad'])) {
            if ($id = mobile_de_extract_seller_id_from_ad($ad['ad'])) {
                return $id;
            }
        }
    }

    return null;
}

function mobile_de_extract_status_code(string $message): ?int
{
    if (preg_match('/HTTP\\s+(\\d{3})/i', $message, $m)) {
        return (int)$m[1];
    }
    return null;
}

/**
 * Resolve and cache the seller ID using a lightweight search call.
 */
function mobile_de_get_seller_id(?array &$stats = null): ?string
{
    $ownStats = false;
    if ($stats === null) {
        $stats = vehicle_stats_load();
        $ownStats = true;
    }

    $mobileDefault = [
        'mobile_seller_id' => null,
        'seller_id_cached_at' => null,
        'last_sync' => null,
        'sync_status' => 'idle',
        'vehicles_synced' => 0,
        'errors' => [],
    ];

    $mobileSync = array_merge($mobileDefault, $stats['mobile_de_sync'] ?? []);
    if (!is_array($mobileSync['errors'])) {
        $mobileSync['errors'] = [];
    }

    $cfg = mobile_de_config();
    $now = time();
    $cachedAt = isset($mobileSync['seller_id_cached_at']) ? strtotime((string)$mobileSync['seller_id_cached_at']) : 0;

    if (!empty($mobileSync['mobile_seller_id']) && $cachedAt && ($now - $cachedAt) < $cfg['sync_ttl']) {
        return (string)$mobileSync['mobile_seller_id'];
    }

    $sellerId = null;
    try {
        $c = cfg();
        $params = [
            'customerNumber' => $c['CUSTOMER_NUMBERS'],
            'page.size' => '1',
            'sort.field' => 'modificationTime',
            'sort.order' => 'DESCENDING',
            'country' => 'DE',
        ];
        $payload = http_get_json($c['BASE_URL'], auth_headers(), $params);
        if (is_array($payload)) {
            $sellerId = mobile_de_extract_seller_id_from_payload($payload);

            if (!$sellerId) {
                $ads = extract_ads($payload);
                $first = $ads[0] ?? null;
                if (is_array($first)) {
                    $ad = $first;
                    if (isset($ad['ad']) && is_array($ad['ad'])) {
                        $ad = $ad['ad'];
                    }
                    $adKey = $ad['mobileAdId'] ?? ($ad['id'] ?? ($ad['adKey'] ?? null));
                    if ($adKey) {
                        try {
                            $detail = fetch_ad_detail((string)$adKey);
                            if (is_array($detail)) {
                                $sellerId = mobile_de_extract_seller_id_from_payload($detail);
                            }
                        } catch (\Throwable $e) {
                            // ignore and fall back to cache
                        }
                    }
                }
            }
        }
    } catch (\Throwable $e) {
        // ignore API errors and fall back to cached seller ID
    }

    if (!$sellerId && !empty($mobileSync['mobile_seller_id'])) {
        return (string)$mobileSync['mobile_seller_id'];
    }

    if ($sellerId) {
        $mobileSync['mobile_seller_id'] = $sellerId;
        $mobileSync['seller_id_cached_at'] = gmdate('c');
        $mobileSync['errors'] = [];
        $mobileSync['sync_status'] = 'idle';
        $stats['mobile_de_sync'] = $mobileSync;

        if ($ownStats) {
            vehicle_stats_save($stats);
        }
    }

    return $sellerId;
}

/**
 * Fetch statistics for a single ad. Returns null on error.
 */
function mobile_de_fetch_vehicle_stats(string $sellerId, string $adId, ?int &$statusCode = null): ?array
{
    $statusCode = null;
    $cfg = mobile_de_config();
    $url = $cfg['base'] . '/seller-api/sellers/' . rawurlencode($sellerId) . '/ads/' . rawurlencode($adId) . '/statistic';

    try {
        $data = http_get_json($url, auth_headers());
    } catch (\Exception $e) {
        $statusCode = mobile_de_extract_status_code($e->getMessage());
        return null;
    }

    return [
        'impressions' => (int)($data['impressions'] ?? 0),
        'parkings' => (int)($data['parkings'] ?? 0),
        'emails' => (int)($data['emails'] ?? 0),
        'calls' => (int)($data['calls'] ?? 0),
    ];
}

/**
 * Sync all vehicles from vehicle_stats.json with seller statistics.
 */
function mobile_de_sync_all_vehicles(bool $force = false): array
{
    $stats = vehicle_stats_load();
    $cfg = mobile_de_config();
    $mobileSync = $stats['mobile_de_sync'] ?? [];
    $errors = [];

    $lastSync = isset($mobileSync['last_sync']) ? strtotime((string)$mobileSync['last_sync']) : 0;
    if (!$force && $lastSync && (time() - $lastSync) < $cfg['sync_ttl']) {
        return ['success' => true, 'synced' => 0, 'skipped' => true, 'errors' => []];
    }

    $sellerId = mobile_de_get_seller_id($stats);
    $mobileSync = $stats['mobile_de_sync'] ?? $mobileSync;
    if (!$sellerId) {
        $error = 'Seller-ID konnte nicht ermittelt werden';
        $stats['mobile_de_sync'] = array_merge($mobileSync, [
            'sync_status' => 'error',
            'errors' => [$error],
        ]);
        vehicle_stats_save($stats);
        return ['success' => false, 'synced' => 0, 'errors' => [$error], 'error' => $error];
    }

    $vehicles = $stats['vehicles'] ?? [];
    $synced = 0;
    $nowIso = gmdate('c');
    $errorMessage = null;

    foreach ($vehicles as $id => &$data) {
        $statusCode = null;
        $result = mobile_de_fetch_vehicle_stats($sellerId, (string)$id, $statusCode);
        if ($result !== null) {
            $data['mobile_de'] = [
                'impressions' => (int)($result['impressions'] ?? 0),
                'parkings' => (int)($result['parkings'] ?? 0),
                'emails' => (int)($result['emails'] ?? 0),
                'calls' => (int)($result['calls'] ?? 0),
                'last_sync' => $nowIso,
                'sync_status' => 'success',
            ];
            $synced++;
        } else {
            $statusText = $statusCode ? "HTTP {$statusCode}" : 'Abruffehler';
            $errors[] = "Fahrzeug {$id}: {$statusText}";

            if ($statusCode === 404) {
                // 404: Show "—" by nulling values but keep vehicle
                $data['mobile_de'] = [
                    'impressions' => null,
                    'parkings' => null,
                    'emails' => null,
                    'calls' => null,
                    'last_sync' => $nowIso,
                    'sync_status' => 'not_found',
                ];
            } else {
                // Keep previous stats, just mark sync state
                $current = $data['mobile_de'] ?? [];
                $current['last_sync'] = $nowIso;
                $current['sync_status'] = 'error';
                $data['mobile_de'] = $current;
            }

            if ($statusCode === 401) {
                // Auth error: stop to avoid hammering the API
                $errorMessage = 'mobile.de Login fehlgeschlagen (HTTP 401). Bitte Zugangsdaten/Vertriebscodes prüfen.';
                break;
            }
        }

        if ($cfg['rate_limit_ms'] > 0) {
            usleep($cfg['rate_limit_ms'] * 1000);
        }
    }
    unset($data);

    $stats['vehicles'] = $vehicles;
    $stats['mobile_de_sync'] = array_merge($mobileSync, [
        'mobile_seller_id' => $sellerId,
        'seller_id_cached_at' => $mobileSync['seller_id_cached_at'] ?? $nowIso,
        'last_sync' => $nowIso,
        'sync_status' => empty($errors) ? 'success' : 'partial',
        'vehicles_synced' => $synced,
        'errors' => $errors,
    ]);

    vehicle_stats_save($stats);

    return [
        'success' => empty($errors),
        'synced' => $synced,
        'errors' => $errors,
        'error' => empty($errors) ? null : ($errorMessage ?: 'Einige Fahrzeuge konnten nicht synchronisiert werden'),
    ];
}
