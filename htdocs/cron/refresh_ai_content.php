#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Hourly AI content refresher
 * - Loads latest inventory
 * - Generates missing AI titles and summaries
 * - Caches results to speed up vehicle pages
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/ai_helpers.php';

ensure_storage();

$lockFile = __DIR__ . '/../storage/ai_refresh.lock';
if (file_exists($lockFile)) {
    $age = time() - filemtime($lockFile);
    if ($age < 3300) { // ~55 Minuten
        echo "[AI Refresh] Läuft bereits (Lock <55min). Abbruch.\n";
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, date('c'));
register_shutdown_function(function() use ($lockFile) { @unlink($lockFile); });

$cfg = ai_cfg();
if (empty($cfg['api_key'])) {
    fwrite(STDERR, "[AI Refresh] OPENAI_API_KEY fehlt. Abbruch.\n");
    exit(1);
}

$logFile = __DIR__ . '/../storage/logs/ai_refresh.log';
$logDir = dirname($logFile);
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}

function ai_log(string $msg): void {
    global $logFile;
    $line = '[' . date('c') . '] ' . $msg . PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND);
    echo $line;
}

ai_log('--- Start AI Refresh ---');

$inventory = get_inventory_cached(true);
$items = $inventory['data'] ?? [];
$delayMs = max(0, (int)($cfg['rate_limit_ms'] ?? 1200));

$generatedTitles = 0;
$generatedSummaries = 0;
$cachedTitles = 0;
$cachedSummaries = 0;
$errors = 0;

foreach ($items as $item) {
    $adId = $item['adId'] ?? null;
    if (!$adId) {
        continue;
    }

    // Titel
    $titleRes = ai_generate_vehicle_title($item, false);
    if (!empty($titleRes['text'])) {
        if (!empty($titleRes['cached'])) {
            $cachedTitles++;
        } else {
            $generatedTitles++;
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }
    } else {
        $errors++;
        ai_log("Titel-Fehler {$adId}: " . ($titleRes['error'] ?? 'unbekannt'));
    }

    // Zusammenfassung
    $summaryRes = ai_generate_vehicle_summary($item, false);
    if (!empty($summaryRes['text'])) {
        if (!empty($summaryRes['cached'])) {
            $cachedSummaries++;
        } else {
            $generatedSummaries++;
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }
    } else {
        $errors++;
        ai_log("Summary-Fehler {$adId}: " . ($summaryRes['error'] ?? 'unbekannt'));
    }
}

ai_log("Fertig. Neue Titel: {$generatedTitles} (Cache {$cachedTitles}), neue Summaries: {$generatedSummaries} (Cache {$cachedSummaries}), Fehler: {$errors}");
