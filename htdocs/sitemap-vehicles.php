<?php
/**
 * Dynamic Vehicle Sitemap Generator
 * Generates sitemap entries for all vehicles
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/utils.php';

header('Content-Type: application/xml; charset=utf-8');

// Get cached vehicles
$cache = read_cache();
$vehicles = $cache['data'] ?? [];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <!-- Static Pages -->
  <url>
    <loc>https://www.azkiener.de/</loc>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>https://www.azkiener.de/index.html</loc>
    <changefreq>weekly</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>https://www.azkiener.de/kontakt.php</loc>
    <changefreq>monthly</changefreq>
    <priority>0.8</priority>
  </url>
  <url>
    <loc>https://www.azkiener.de/termin.php</loc>
    <changefreq>monthly</changefreq>
    <priority>0.8</priority>
  </url>
  <url>
    <loc>https://www.azkiener.de/datenschutz.html</loc>
    <changefreq>yearly</changefreq>
    <priority>0.3</priority>
  </url>
  <url>
    <loc>https://www.azkiener.de/impressum.html</loc>
    <changefreq>yearly</changefreq>
    <priority>0.3</priority>
  </url>
  
  <!-- Vehicle Detail Pages -->
<?php foreach ($vehicles as $vehicle): 
    $adId = $vehicle['adId'] ?? '';
    if (empty($adId)) continue;
?>
  <url>
    <loc>https://www.azkiener.de/fahrzeug.php?id=<?= htmlspecialchars(urlencode($adId)) ?></loc>
    <changefreq>daily</changefreq>
    <priority>0.7</priority>
  </url>
<?php endforeach; ?>
</urlset>
