#!/usr/bin/env php
<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/ai_helpers.php';

// Lock-File erstellen, um mehrfache Ausführungen zu verhindern
$lockFile = __DIR__ . '/../../storage/ai_titles.lock';
if (file_exists($lockFile)) {
    $lockAge = time() - filemtime($lockFile);
    if ($lockAge < 600) { // Weniger als 10 Minuten alt
        echo "[AI Titles] Script läuft bereits. Beende.\n";
        exit(0);
    }
    @unlink($lockFile);
}

// Lock erstellen
file_put_contents($lockFile, date('c'));

// Register shutdown function um Lock zu entfernen
register_shutdown_function(function() use ($lockFile) {
    @unlink($lockFile);
});

$cfg = ai_cfg();
if (empty($cfg['api_key'])) {
    fwrite(STDERR, "OPENAI_API_KEY fehlt. Bitte in .env setzen.\n");
    exit(1);
}

echo "[AI Titles] Starte Generierung...\n";

$inventory = get_inventory_cached(true);
$items = $inventory['data'] ?? [];
$delayMs = max(0, (int)($cfg['rate_limit_ms'] ?? 1200));
$backoffSeconds = 25; // Backoff für Rate-Limits (Sekunden)
$generated = 0;
$cached = 0;
$errors = [];

foreach ($items as $item) {
    $adId = $item['adId'] ?? null;
    if (!$adId) {
        continue;
    }
    $res = ai_generate_vehicle_title($item);
    if (!empty($res['text'])) {
        if (!empty($res['cached'])) {
            $cached++;
            echo "- {$adId}: aus Cache\n";
        } else {
            $generated++;
            echo "- {$adId}: neu generiert\n";
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }
    } else {
        $msg = $res['error'] ?? 'unbekannter Fehler';
        $retry = stripos($msg, 'rate limit') !== false;
        if ($retry) {
            echo "- {$adId}: Rate Limit, warte {$backoffSeconds}s und versuche erneut...\n";
            sleep($backoffSeconds);
            $res2 = ai_generate_vehicle_title($item);
            if (!empty($res2['text'])) {
                $generated++;
                echo "- {$adId}: nach Wartezeit generiert\n";
                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }
                continue;
            }
            $msg = $res2['error'] ?? $msg;
        }
        $errors[] = "{$adId}: {$msg}";
        echo "- {$adId}: Fehler {$msg}\n";
    }
}

echo "[AI Titles] Fertig. Neu: {$generated}, Cache: {$cached}, Fehler: " . count($errors) . "\n";
if ($errors) {
    echo "Fehler:\n";
    foreach ($errors as $err) {
        echo "  - {$err}\n";
    }
}
