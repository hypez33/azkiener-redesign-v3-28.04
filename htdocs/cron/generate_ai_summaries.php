#!/usr/bin/env php
<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';
require_once __DIR__ . '/../lib/vehicle_detail.php';
require_once __DIR__ . '/../lib/ai_helpers.php';

$ai = ai_cfg();
if (empty($ai['api_key'])) {
    fwrite(STDERR, "OPENAI_API_KEY fehlt. Bitte in .env setzen.\n");
    exit(1);
}

$stats = vehicle_stats_load();
$vehicles = $stats['vehicles'] ?? [];
$ids = array_keys($vehicles);

if (empty($ids)) {
    echo "Keine Fahrzeuge gefunden.\n";
    exit(0);
}

$delayMs = max(0, (int)($ai['rate_limit_ms'] ?? 1200));
$generated = 0;
$cached = 0;
$errors = [];

echo "Erzeuge KI-Beschreibungen für " . count($ids) . " Fahrzeuge...\n";

foreach ($ids as $id) {
    echo "- $id: ";
    $detail = get_vehicle_detail((string)$id);
    if (!$detail) {
        echo "keine Details\n";
        $errors[] = "$id: Detaildaten fehlen";
        continue;
    }

    $res = ai_generate_vehicle_summary($detail);
    if (!empty($res['text'])) {
        if (!empty($res['cached'])) {
            $cached++;
            echo "bereits im Cache\n";
        } else {
            $generated++;
            echo "neu generiert\n";
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }
    } else {
        $msg = $res['error'] ?? 'unbekannter Fehler';
        $errors[] = "$id: $msg";
        echo "Fehler: $msg\n";
    }
}

echo "Fertig. Neu generiert: $generated, aus Cache: $cached, Fehler: " . count($errors) . "\n";
if ($errors) {
    echo "Fehler:\n";
    foreach ($errors as $err) {
        echo "  - $err\n";
    }
}
