<?php
require_once __DIR__ . '/lib/utils.php';

// Clear OpCache
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "✓ OpCache geleert\n";
} else {
    echo "✗ OpCache nicht verfügbar\n";
}

// Clear vehicle cache
if (db_available() && db()) {
    inventory_cache_clear();
    echo "✓ Vehicle Cache (DB) geleert\n";
} else {
    echo "✗ Vehicle Cache nicht geleert (DB nicht verfügbar)\n";
}

echo "\nCache erfolgreich geleert! Bitte lade die Seite neu.";
