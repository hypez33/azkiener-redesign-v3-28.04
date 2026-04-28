<?php
declare(strict_types=1);

/**
 * OpenAI helper for vehicle descriptions
 * Generates short, well-formatted summaries using the Chat Completions API.
 */

require_once __DIR__ . '/utils.php';

function ai_cfg(): array
{
    $cfg = cfg();
    return [
        'api_key' => $cfg['OPENAI_API_KEY'] ?? '',
        'model' => $cfg['OPENAI_MODEL'] ?? 'gpt-4o-mini',
        'timeout' => (int)($cfg['OPENAI_TIMEOUT'] ?? 30),
        'base_url' => rtrim($cfg['OPENAI_BASE_URL'] ?? 'https://api.openai.com', '/'),
        'cache_ttl' => 7 * 24 * 3600, // 7 days
        'rate_limit_ms' => (int)($cfg['OPENAI_RATE_LIMIT_MS'] ?? 1200),
    ];
}

function ai_summary_cache_file(string $adId): string
{
    $cfg = cfg();
    $safeId = preg_replace('/[^A-Za-z0-9_-]/', '_', $adId);
    $dir = rtrim($cfg['STORAGE'], '/') . '/ai_summaries';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir . '/' . $safeId . '.json';
}

function ai_title_cache_file(string $adId): string
{
    $cfg = cfg();
    $safeId = preg_replace('/[^A-Za-z0-9_-]/', '_', $adId);
    $dir = rtrim($cfg['STORAGE'], '/') . '/ai_titles';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir . '/' . $safeId . '.json';
}

/**
 * Generate or fetch a cached AI summary for a vehicle.
 *
 * @return array{text:?string,error:?string,cached:bool}
 */
function ai_generate_vehicle_summary(array $vehicle, bool $force = false): array
{
    $cfg = ai_cfg();
    if (empty($cfg['api_key'])) {
        return ['text' => null, 'error' => 'OpenAI API Key fehlt', 'cached' => false];
    }

    $adId = (string)($vehicle['adId'] ?? ($vehicle['id'] ?? ''));
    if ($adId === '') {
        return ['text' => null, 'error' => 'Fahrzeug-ID fehlt', 'cached' => false];
    }

    $fingerprint = hash('sha256', json_encode([
        $vehicle['title'] ?? '',
        $vehicle['priceLabel'] ?? '',
        $vehicle['specs'] ?? '',
        $vehicle['description'] ?? '',
        array_slice($vehicle['features'] ?? [], 0, 20),
    ], JSON_UNESCAPED_SLASHES));

    $cacheFile = ai_summary_cache_file($adId);
    if (!$force && is_file($cacheFile)) {
        $cached = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (($cached['fingerprint'] ?? null) === $fingerprint && !empty($cached['text'])) {
            return ['text' => (string)$cached['text'], 'error' => null, 'cached' => true];
        }
    }

    $featureList = array_slice($vehicle['features'] ?? [], 0, 20);
    $lines = [
        'Titel: ' . ($vehicle['title'] ?? ''),
        'Preis: ' . ($vehicle['priceLabel'] ?? ''),
        'Erstzulassung: ' . ($vehicle['year'] ?? ''),
        'Kilometer: ' . ($vehicle['km'] ?? ''),
        'Kraftstoff: ' . ($vehicle['fuel'] ?? ''),
        'Getriebe: ' . ($vehicle['gearbox'] ?? ''),
        'Leistung: ' . ($vehicle['powerKW'] ?? '') . ' kW',
        'Kurz-Spezifikation: ' . ($vehicle['specs'] ?? ''),
    ];
    if (!empty($vehicle['description'])) {
        $lines[] = 'Originalbeschreibung: ' . trim((string)$vehicle['description']);
    }
    if (!empty($featureList)) {
        $lines[] = 'Ausstattung: ' . implode('; ', $featureList);
    }

    $prompt = implode("\n", array_filter($lines, fn($l) => trim($l) !== ''));

    $payload = [
        'model' => $cfg['model'],
        'messages' => [
            [
                'role' => 'system',
                'content' => "Du bist ein deutscher Verkaufsberater für Gebrauchtwagen.\n"
                    . "Fasse die Fahrzeugbeschreibung präzise zusammen.\n"
                    . "Liefer ein sauberes Ergebnis als Aufzählung mit 4-6 Stichpunkten.\n"
                    . "Hebe Baujahr/Zulassung, Laufleistung, Motor/Leistung, Getriebe, wichtige Ausstattung, Zustand und eventuelle Garantien hervor.\n"
                    . "Keine Emojis, keine Werbefloskeln, kein HTML, keine Wiederholung von Titel oder Preis. Nutze klare, kurze Sätze.",
            ],
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ],
        'temperature' => 0.4,
        'max_tokens' => 220,
    ];

    $ch = curl_init($cfg['base_url'] . '/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['api_key'],
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => $cfg['timeout'],
    ]);

    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['text' => null, 'error' => 'HTTP Fehler: ' . $err, 'cached' => false];
    }
    curl_close($ch);

    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['choices'][0]['message']['content'])) {
        $err = $json['error']['message'] ?? ('API Fehler (HTTP ' . $code . ')');
        return ['text' => null, 'error' => $err, 'cached' => false];
    }

    $text = trim((string)$json['choices'][0]['message']['content']);

    $previous = [];
    if (is_file($cacheFile)) {
        $existing = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (!empty($existing['text']) && ($existing['fingerprint'] ?? '') !== $fingerprint) {
            $previous = [
                'previous_text' => (string)$existing['text'],
                'previous_fingerprint' => (string)($existing['fingerprint'] ?? ''),
                'previous_cached_at' => (string)($existing['cached_at'] ?? ''),
                'previous_model' => (string)($existing['model'] ?? ''),
            ];
        }
    }

    $payload = [
        'text' => $text,
        'fingerprint' => $fingerprint,
        'cached_at' => gmdate('c'),
        'model' => $cfg['model'],
    ];
    if ($previous) {
        $payload = array_merge($payload, $previous);
    }

    file_put_contents($cacheFile, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return ['text' => $text, 'error' => null, 'cached' => false];
}

/**
 * Generate or fetch a short vehicle title (e.g., "SEAT Leon Style") and cache it.
 *
 * @return array{text:?string,error:?string,cached:bool}
 */
function ai_generate_vehicle_title(array $vehicle, bool $force = false): array
{
    $cfg = ai_cfg();
    if (empty($cfg['api_key'])) {
        return ['text' => null, 'error' => 'OpenAI API Key fehlt', 'cached' => false];
    }

    $adId = (string)($vehicle['adId'] ?? ($vehicle['id'] ?? ''));
    if ($adId === '') {
        return ['text' => null, 'error' => 'Fahrzeug-ID fehlt', 'cached' => false];
    }

    $originalTitle = trim((string)($vehicle['title'] ?? ''));
    if ($originalTitle === '') {
        return ['text' => null, 'error' => 'Titel fehlt', 'cached' => false];
    }

    if (!$force && db_available() && db()) {
        $row = db_one('SELECT title FROM ai_titles WHERE item_id = :id', ['id' => $adId]);
        if (!empty($row['title'])) {
            return ['text' => (string)$row['title'], 'error' => null, 'cached' => true];
        }
    }

    $fingerprint = hash('sha256', json_encode([
        $originalTitle,
        $vehicle['make'] ?? '',
        $vehicle['model'] ?? '',
        $vehicle['specs'] ?? '',
        $vehicle['year'] ?? '',
        $vehicle['km'] ?? '',
    ], JSON_UNESCAPED_SLASHES));

    $cacheFile = ai_title_cache_file($adId);
    if (!$force && !db_available() && is_file($cacheFile)) {
        $cached = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (($cached['fingerprint'] ?? null) === $fingerprint && !empty($cached['text'])) {
            return ['text' => (string)$cached['text'], 'error' => null, 'cached' => true];
        }
    }

    $prompt = "Originaltitel: {$originalTitle}\n"
        . "Marke: " . ($vehicle['make'] ?? '') . "\n"
        . "Modell: " . ($vehicle['model'] ?? '') . "\n"
        . "Variante: " . ($vehicle['variant'] ?? '') . "\n"
        . "Baujahr: " . ($vehicle['year'] ?? '') . "\n";

    $payload = [
        'model' => $cfg['model'],
        'messages' => [
            [
                'role' => 'system',
                'content' => "Du kürzt Fahrzeugtitel sauber auf 'Marke Modell Variante' in Deutsch.\n"
                    . "Keine Ausstattung, keine Aufzählungen, keine Sonderzeichen wie '*', maximal 4 Wörter nach Marke/Modell.\n"
                    . "Behalte die korrekte Schreibweise der Marke/Modell. Beispiel: 'SEAT Leon Style'.",
            ],
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ],
        'temperature' => 0.2,
        'max_tokens' => 30,
    ];

    $ch = curl_init($cfg['base_url'] . '/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['api_key'],
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => $cfg['timeout'],
    ]);

    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['text' => null, 'error' => 'HTTP Fehler: ' . $err, 'cached' => false];
    }
    curl_close($ch);

    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['choices'][0]['message']['content'])) {
        $err = $json['error']['message'] ?? ('API Fehler (HTTP ' . $code . ')');
        return ['text' => null, 'error' => $err, 'cached' => false];
    }

    $text = trim((string)$json['choices'][0]['message']['content']);

    if (db_available() && db()) {
        db_exec('INSERT INTO ai_titles(item_id, title, updated_at) VALUES(:id, :title, :updated_at)
            ON CONFLICT(item_id) DO UPDATE SET title = excluded.title, updated_at = excluded.updated_at', [
            'id' => $adId,
            'title' => $text,
            'updated_at' => gmdate('c'),
        ]);
    } else {
        backend_log('ai_title_cache_skip', ['error' => 'db_unavailable']);
    }

    return ['text' => $text, 'error' => null, 'cached' => false];
}

/**
 * Fetch a cached title if present, otherwise return the original title.
 */
function ai_get_cached_title(string $adId, string $fallback): string
{
    if (db_available() && db()) {
        $row = db_one('SELECT title FROM ai_titles WHERE item_id = :id', ['id' => $adId]);
        if (!empty($row['title'])) {
            return (string)$row['title'];
        }
        return $fallback;
    }
    $cacheFile = ai_title_cache_file($adId);
    if (is_file($cacheFile)) {
        $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (!empty($data['text'])) {
            return (string)$data['text'];
        }
    }
    return $fallback;
}
