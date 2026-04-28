<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/mobile_de_stats.php';

function dealer_rating_cache_get(): ?array
{
    if (!db_available() || !db()) {
        return null;
    }
    $row = db_one('SELECT ts, payload FROM cache_kv WHERE key = :key', ['key' => 'dealer_rating']);
    if (!is_array($row) || !isset($row['payload'])) {
        return null;
    }
    $payload = json_decode((string)$row['payload'], true);
    if (!is_array($payload)) {
        return null;
    }
    $payload['ts'] = isset($row['ts']) && is_numeric($row['ts']) ? (int)$row['ts'] : 0;
    return $payload;
}

function dealer_rating_cache_set(array $payload, int $ts): void
{
    if (!db_available() || !db()) {
        return;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }
    db_exec(
        'INSERT INTO cache_kv(key, ts, payload) VALUES(:key, :ts, :payload)
         ON CONFLICT(key) DO UPDATE SET ts = excluded.ts, payload = excluded.payload',
        [
            'key' => 'dealer_rating',
            'ts' => $ts,
            'payload' => $json,
        ]
    );
}

function dealer_rating_from_payload(array $payload): ?array
{
    $score = null;
    $count = null;

    $scoreKeys = ['ratingValue', 'ratingAverage', 'averageRating', 'overallRating', 'rating'];
    $countKeys = ['reviewCount', 'ratingsCount', 'numberOfRatings', 'totalRatings', 'count'];

    foreach ($scoreKeys as $k) {
        if (isset($payload[$k]) && is_numeric($payload[$k])) {
            $score = (float)$payload[$k];
            break;
        }
    }
    foreach ($countKeys as $k) {
        if (isset($payload[$k]) && is_numeric($payload[$k])) {
            $count = (int)$payload[$k];
            break;
        }
    }

    if (($score === null || $count === null) && isset($payload['aggregateRating']) && is_array($payload['aggregateRating'])) {
        $agg = $payload['aggregateRating'];
        if ($score === null && isset($agg['ratingValue']) && is_numeric($agg['ratingValue'])) {
            $score = (float)$agg['ratingValue'];
        }
        if ($count === null && isset($agg['reviewCount']) && is_numeric($agg['reviewCount'])) {
            $count = (int)$agg['reviewCount'];
        }
    }

    if ($score === null || $count === null) {
        return null;
    }
    if ($score <= 0 || $count < 0) {
        return null;
    }

    return [
        'score' => round($score, 1),
        'count' => $count,
    ];
}

try {
    $cfg = cfg();
    $ttl = max(300, (int)($cfg['MOBILE_DE_RATING_CACHE_TTL'] ?? 12 * 3600));
    $useSellerApi = !empty($cfg['MOBILE_DE_RATING_USE_SELLER_API']);
    $force = isset($_GET['force']) && $_GET['force'] === '1';
    $now = time();

    $fallbackScore = (float)($cfg['MOBILE_DE_RATING_FALLBACK_SCORE'] ?? 0);
    $fallbackCount = (int)($cfg['MOBILE_DE_RATING_FALLBACK_COUNT'] ?? 0);
    $ratingUrl = (string)($cfg['MOBILE_DE_RATING_URL'] ?? '');

    $cached = dealer_rating_cache_get();
    if (!$force && is_array($cached) && isset($cached['score'], $cached['count'], $cached['updated_at'])) {
        $age = $now - (int)($cached['ts'] ?? 0);
        if ($age >= 0 && $age < $ttl) {
            json_response([
                'ok' => true,
                'score' => (float)$cached['score'],
                'count' => (int)$cached['count'],
                'url' => $cached['url'] ?? $ratingUrl,
                'source' => (string)($cached['source'] ?? 'cache'),
                'updated_at' => (string)$cached['updated_at'],
                'stale' => false,
            ]);
        }
    }

    $result = null;
    $apiError = null;
    if ($useSellerApi) {
        $stats = vehicle_stats_load();
        $sellerId = mobile_de_get_seller_id($stats);
        if ($sellerId) {
            $url = rtrim((string)($cfg['SELLER_API_BASE'] ?? 'https://services.mobile.de'), '/')
                . '/seller-api/sellers/' . rawurlencode((string)$sellerId) . '/rating/overview';
            try {
                $payload = http_get_json($url, auth_headers());
                if (is_array($payload)) {
                    $parsed = dealer_rating_from_payload($payload);
                    if (is_array($parsed)) {
                        $result = [
                            'score' => $parsed['score'],
                            'count' => $parsed['count'],
                            'url' => $ratingUrl,
                            'source' => 'mobile_api',
                            'updated_at' => gmdate('c'),
                        ];
                    } else {
                        $apiError = 'rating_payload_invalid';
                    }
                } else {
                    $apiError = 'rating_payload_missing';
                }
            } catch (Throwable $e) {
                $apiError = $e->getMessage();
            }
        } else {
            $apiError = 'seller_id_missing';
        }
    } else {
        $apiError = 'seller_api_disabled';
    }

    if (!is_array($result) && $fallbackScore > 0 && $fallbackCount > 0) {
        $result = [
            'score' => round($fallbackScore, 1),
            'count' => $fallbackCount,
            'url' => $ratingUrl,
            'source' => 'fallback',
            'updated_at' => gmdate('c'),
            'api_error' => $apiError,
        ];
    }

    if (!is_array($result)) {
        json_response([
            'ok' => false,
            'error' => $apiError ?: 'rating_unavailable',
            'url' => $ratingUrl,
        ], 503);
    }

    dealer_rating_cache_set($result, $now);
    json_response([
        'ok' => true,
        'score' => (float)$result['score'],
        'count' => (int)$result['count'],
        'url' => $result['url'],
        'source' => $result['source'],
        'updated_at' => $result['updated_at'],
        'stale' => false,
    ]);
} catch (Throwable $e) {
    json_response([
        'ok' => false,
        'error' => 'internal_error',
    ], 500);
}
