<?php
/**
 * Fahrzeug-Detailseite
 * Autozentrum Kiener
 * 
 * SEO-optimiert mit strukturierten Daten, Bildergalerie, Social Share
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/utils.php';
require_once __DIR__ . '/lib/vehicle_detail.php';
require_once __DIR__ . '/lib/ai_helpers.php';
require_once __DIR__ . '/lib/appointment_utils.php';

// Fahrzeug-ID aus URL (mit Validierung gegen Injection)
$vehicleId = $_GET['id'] ?? '';

// Sicherheitsvalidierung: Nur alphanumerische Zeichen, Bindestriche und Unterstriche erlauben
if (empty($vehicleId) || !preg_match('/^[a-zA-Z0-9_-]+$/', $vehicleId) || strlen($vehicleId) > 100) {
    header('Location: /fahrzeuge.html');
    exit;
}

// Fahrzeugdaten laden
$vehicle = get_vehicle_detail($vehicleId);

if (!$vehicle) {
    http_response_code(404);
    $pageTitle = 'Fahrzeug nicht gefunden';
    $vehicle = null;
} else {
    // Verwende die formatierte Originalbeschreibung; nur wenn leer auf AI-Fallback gehen
    if (empty($vehicle['description'])) {
        $aiSummary = ai_generate_vehicle_summary($vehicle);
        if (!empty($aiSummary['text'])) {
            $vehicle['description'] = $aiSummary['text'];
        } elseif (!empty($aiSummary['error'])) {
            error_log('AI summary failed: ' . $aiSummary['error']);
        }
    }
    $pageTitle = htmlspecialchars($vehicle['title'] ?? 'Fahrzeug') . ' | Autozentrum Kiener';
}

// Ähnliche Fahrzeuge laden
$similarVehicles = $vehicle ? get_similar_vehicles($vehicle, 4) : [];

// Canonical URL
$canonicalUrl = 'https://azkiener.de/fahrzeug.php?id=' . urlencode($vehicleId);

$appointmentEnabled = appt_is_enabled();

// Share URLs
$shareTitle = urlencode($vehicle['title'] ?? 'Fahrzeug bei Autozentrum Kiener');
$shareUrl = urlencode($canonicalUrl);
$shareText = urlencode(($vehicle['title'] ?? 'Fahrzeug') . ' - ' . ($vehicle['priceLabel'] ?? 'Preis auf Anfrage'));

?>
<!DOCTYPE html>
<html lang="de" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $pageTitle ?></title>
    
    <?php if ($vehicle): ?>
    <meta name="description" content="<?= htmlspecialchars($vehicle['title']) ?> - <?= htmlspecialchars($vehicle['priceLabel']) ?>. <?= htmlspecialchars($vehicle['specs'] ?? '') ?>. Jetzt bei Autozentrum Kiener in Ladenburg besichtigen.">
    <meta name="keywords" content="<?= htmlspecialchars($vehicle['make'] ?? '') ?>, <?= htmlspecialchars($vehicle['model'] ?? '') ?>, Gebrauchtwagen, Ladenburg, Autozentrum Kiener">
    
    <!-- Open Graph -->
    <meta property="og:title" content="<?= htmlspecialchars($vehicle['title']) ?> | Autozentrum Kiener">
    <meta property="og:description" content="<?= htmlspecialchars($vehicle['priceLabel']) ?> - <?= htmlspecialchars($vehicle['specs'] ?? '') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($vehicle['images'][0] ?? '') ?>">
    <meta property="og:url" content="<?= $canonicalUrl ?>">
    <meta property="og:type" content="product">
    <meta property="product:price:amount" content="<?= $vehicle['price'] ?? 0 ?>">
    <meta property="product:price:currency" content="EUR">
    
    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($vehicle['title']) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($vehicle['priceLabel']) ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($vehicle['images'][0] ?? '') ?>">
    <?php endif; ?>
    
    <link rel="canonical" href="<?= $canonicalUrl ?>">
    <meta name="theme-color" content="#ed804d">
    <meta name="vehicle-id" content="<?= htmlspecialchars($vehicleId) ?>">
    <meta name="robots" content="index, follow">
    
    <!-- Favicon -->
    <link rel="icon" href="/favicon.ico" type="image/x-icon">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    
    <!-- Styles -->
    <link rel="stylesheet" href="/assets/css/tailwind.css">
    <link rel="stylesheet" href="assets/css/style.css?v=11">
    <link rel="stylesheet" href="assets/css/vehicle-detail.css?v=4">
    
    <?php if ($vehicle): ?>
    <!-- Structured Data - Vehicle Schema -->
    <script type="application/ld+json">
    <?= json_encode(generate_vehicle_schema($vehicle), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
    </script>
    
    <!-- Structured Data - BreadcrumbList -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        "itemListElement": [
            {
                "@type": "ListItem",
                "position": 1,
                "name": "Startseite",
                "item": "https://azkiener.de/"
            },
            {
                "@type": "ListItem",
                "position": 2,
                "name": "Fahrzeuge",
                "item": "https://azkiener.de/fahrzeuge.html"
            },
            {
                "@type": "ListItem",
                "position": 3,
                "name": "<?= htmlspecialchars($vehicle['title']) ?>",
                "item": "<?= $canonicalUrl ?>"
            }
        ]
    }
    </script>
    <?php endif; ?>
</head>

<body class="min-h-screen bg-white text-gray-900 antialiased">
    <a href="#main" class="skip-link">Zum Inhalt springen</a>
    
    <!-- Header -->
    <header class="header-modern sticky top-0 z-40">
        <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
            <a href="index.html" class="flex items-center gap-3" aria-label="Zur Startseite" title="Zur Startseite">
                <img src="/logoKLEINazkiener.png" alt="F.A.M. Autohaus Kiener Logo" class="header-logo">
                <div class="leading-tight">
                    <div class="text-lg font-semibold">Autozentrum Kiener</div>
                    <div class="text-xs text-gray-500">Der Gebrauchtwagen-Spezialist in Ladenburg</div>
                </div>
            </a>
            <nav class="hidden md:flex items-center gap-6 text-sm" aria-label="Hauptnavigation">
                <a class="nav-link" href="fahrzeuge.html">Fahrzeuge</a>
                <a class="nav-link" href="index.html#services">Service</a>
                <a class="nav-link" href="index.html#finanzierung">Finanzierung</a>
                <a class="nav-link" href="index.html#ueber">Über uns</a>
                <a class="btn-outline" href="kontakt.php">Kontakt</a>
            </nav>
            <button class="md:hidden inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-gray-200 text-sm font-medium text-gray-700 bg-white shadow-sm hover:border-gray-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#ed804d]" aria-label="Menü öffnen" aria-controls="mobileMenu" aria-expanded="false" id="mobileMenuBtn">
                <span class="sr-only">Menü</span>
                <span class="hamburger" aria-hidden="true">
                    <span></span>
                    <span></span>
                    <span></span>
                </span>
            </button>
        </div>

        <!-- mobiles Menü: animiertes Panel -->
        <div id="mobileMenu" class="md:hidden menu-panel border-t bg-white" role="dialog" aria-modal="true">
            <nav class="mx-auto max-w-7xl px-4 py-3 grid gap-3 text-sm" aria-label="Mobile Navigation">
                <a class="py-1" href="fahrzeuge.html">Fahrzeuge</a>
                <a class="py-1" href="index.html#services">Service</a>
                <a class="py-1" href="index.html#finanzierung">Finanzierung</a>
                <a class="py-1" href="index.html#ueber">Über uns</a>
                <a class="py-1 font-medium" href="kontakt.php">Kontakt</a>
            </nav>
        </div>
    </header>
    
    <main id="main">
        <?php if (!$vehicle): ?>
        <!-- 404 State -->
        <section class="mx-auto max-w-7xl px-4 py-16 text-center">
            <div class="mb-4">
                <img src="assets/auto.png" alt="" class="inline-block w-16 h-16">
            </div>
            <h1 class="text-2xl font-semibold mb-2">Fahrzeug nicht gefunden</h1>
            <p class="text-gray-600 mb-6">Das gesuchte Fahrzeug ist leider nicht mehr verfügbar oder wurde bereits verkauft.</p>
            <a href="fahrzeuge.html" class="btn-primary">Alle Fahrzeuge ansehen</a>
        </section>
        
        <?php else: ?>
        
        <!-- Breadcrumb -->
        <nav class="mx-auto max-w-7xl px-4 py-4" aria-label="Breadcrumb">
            <ol class="flex items-center gap-2 text-sm text-gray-600 flex-wrap">
                <li><a href="/" class="hover:text-[#ed804d] transition-colors">Startseite</a></li>
                <li><span class="mx-1">›</span></li>
                <li><a href="fahrzeuge.html" class="hover:text-[#ed804d] transition-colors">Fahrzeuge</a></li>
                <li><span class="mx-1">›</span></li>
                <li class="text-gray-900 font-medium truncate max-w-[200px] sm:max-w-none"><?= htmlspecialchars($vehicle['title']) ?></li>
            </ol>
        </nav>
        
	        <!-- Vehicle Detail -->
	        <section class="mx-auto max-w-7xl px-4 pb-12">
		            <div class="grid lg:grid-cols-5 gap-8 vehicle-detail-grid">
	                
		                <!-- Left Column: Gallery + Details -->
			                <div class="lg:col-span-3 space-y-6 min-w-0">
	                    <!-- Main Image Gallery -->
	                    <div class="vehicle-gallery">
	                        <div class="gallery-main" id="galleryMain">
	                            <?php if (!empty($vehicle['images'])): ?>
	                            <img src="<?= htmlspecialchars(proxy_image_url($vehicle['images'][0])) ?>" 
	                                 alt="<?= htmlspecialchars($vehicle['title']) ?>" 
	                                 id="mainImage"
	                                 class="gallery-main-img"
	                                 onclick="openLightbox(currentImageIndex)"
	                                 loading="eager">
	                            <button type="button" class="gallery-fullscreen-btn" onclick="openLightbox(currentImageIndex)" aria-label="Vollbild öffnen">
	                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
	                                    <path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/>
	                                </svg>
	                            </button>
	                            <div class="gallery-counter">
	                                <span id="currentIndex">1</span> / <?= count($vehicle['images']) ?>
                            </div>
                            <?php else: ?>
                            <div class="gallery-placeholder">
                                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                    <circle cx="8.5" cy="8.5" r="1.5"/>
                                    <polyline points="21 15 16 10 5 21"/>
                                </svg>
                                <p>Keine Bilder verfügbar</p>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (count($vehicle['images'] ?? []) > 1): ?>
                        <div class="gallery-thumbs-wrapper">
                            <button class="gallery-thumbs-nav prev" type="button" id="thumbPrev" aria-label="Vorherige Bilder anzeigen">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="15 18 9 12 15 6"/>
                                </svg>
                            </button>
                            <div class="gallery-thumbs" id="galleryThumbs">
                                <?php foreach ($vehicle['images'] as $idx => $img): ?>
                                <button class="gallery-thumb <?= $idx === 0 ? 'active' : '' ?>" 
                                        type="button"
                                        onclick="selectImage(<?= $idx ?>)"
                                        data-index="<?= $idx ?>"
                                        aria-label="Bild <?= $idx + 1 ?> auswählen"
                                        title="Bild <?= $idx + 1 ?> auswählen">
                                    <img src="<?= htmlspecialchars(proxy_image_url($img)) ?>" 
                                         alt="Bild <?= $idx + 1 ?>" 
                                         loading="lazy">
                                </button>
                                <?php endforeach; ?>
                            </div>
                            <button class="gallery-thumbs-nav next" type="button" id="thumbNext" aria-label="Nächste Bilder anzeigen">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="9 18 15 12 9 6"/>
                                </svg>
                            </button>
                        </div>
                        <?php endif; ?>
		                    </div>

                            <!-- Mobile: Price & Actions directly under gallery -->
                            <div class="lg:hidden">
                                <div class="card">
                                    <div class="flex items-start justify-between gap-4 mb-4">
                                        <div>
                                            <h1 class="text-xl sm:text-2xl font-bold text-gray-900"><?= htmlspecialchars($vehicle['title']) ?></h1>
                                            <?php if (!empty($vehicle['subtitle'])): ?>
                                        <p class="text-gray-600 mt-1"><?= htmlspecialchars($vehicle['subtitle']) ?></p>
                                        <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <!-- Price -->
                                    <div class="bg-gray-50 rounded-xl p-4 mb-6">
                                        <div class="text-3xl font-bold text-[#ed804d]"><?= htmlspecialchars($vehicle['priceLabel']) ?></div>
                                        <?php if (!empty($vehicle['vatInfo'])): ?>
                                        <div class="text-sm text-gray-500 mt-1"><?= htmlspecialchars($vehicle['vatInfo']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Key Specs -->
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                                        <?php if ($vehicle['year']): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Erstzulassung</div>
                                            <div class="spec-value"><?= $vehicle['year'] ?></div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($vehicle['km']): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Kilometerstand</div>
                                            <div class="spec-value"><?= number_format($vehicle['km'], 0, ',', '.') ?> km</div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($vehicle['fuel'])): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Kraftstoff</div>
                                            <div class="spec-value"><?= htmlspecialchars(localize_fuel($vehicle['fuel'])) ?></div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($vehicle['gearbox'])): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Getriebe</div>
                                            <div class="spec-value"><?= htmlspecialchars(localize_gearbox($vehicle['gearbox'])) ?></div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($vehicle['powerKW'])): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Leistung</div>
                                            <div class="spec-value"><?= $vehicle['powerKW'] ?> kW (<?= round($vehicle['powerKW'] * 1.35962) ?> PS)</div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (($vehicle['owners'] ?? null) !== null): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Fahrzeughalter</div>
                                            <div class="spec-value"><?= (int)$vehicle['owners'] ?></div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($vehicle['color'])): ?>
                                        <div class="spec-item">
                                            <div class="spec-label">Farbe</div>
                                            <div class="spec-value"><?= htmlspecialchars($vehicle['color']) ?></div>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Action Buttons -->
                                    <div class="space-y-3">
                                        <a href="kontakt.php?fahrzeug=<?= urlencode($vehicleId) ?>&titel=<?= urlencode($vehicle['title']) ?>" 
                                           class="btn-primary w-full text-center text-lg py-3">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                                <polyline points="22,6 12,13 2,6"/>
                                            </svg>
                                            Anfrage senden
                                        </a>
                                        
                                        <?php if ($appointmentEnabled): ?>
                                        <a href="termin.php?fahrzeug=<?= urlencode($vehicleId) ?>&typ=probefahrt" 
                                           class="btn-outline w-full text-center">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                                <line x1="16" y1="2" x2="16" y2="6"/>
                                                <line x1="8" y1="2" x2="8" y2="6"/>
                                                <line x1="3" y1="10" x2="21" y2="10"/>
                                            </svg>
                                            Probefahrt vereinbaren
                                        </a>
                                        <?php endif; ?>
                                        
                                        <a href="tel:+4962039302450" class="btn-outline w-full text-center">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                            </svg>
                                            06203 - 9 30 24 50
                                        </a>
    
                                        <?php if (!empty($vehicle['url'])): ?>
                                        <a href="<?= htmlspecialchars($vehicle['url']) ?>" class="btn-outline w-full text-center" target="_blank" rel="noopener">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M18 13v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
                                                <polyline points="15 3 21 3 21 9"/>
                                                <line x1="10" y1="14" x2="21" y2="3"/>
                                            </svg>
                                            Auf mobile.de ansehen
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Social Share -->
                                    <div class="mt-6 pt-6 border-t">
                                        <div class="text-sm text-gray-500 mb-3">Fahrzeug teilen:</div>
                                        <div class="flex gap-2">
                                            <a href="https://wa.me/?text=<?= $shareText ?>%20<?= $shareUrl ?>" 
                                               target="_blank" rel="noopener"
                                               class="share-btn share-whatsapp" 
                                               title="Per WhatsApp teilen">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                                                </svg>
                                            </a>
                                            <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" 
                                               target="_blank" rel="noopener"
                                               class="share-btn share-facebook" 
                                               title="Auf Facebook teilen">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                                    <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                                </svg>
                                            </a>
                                            <a href="mailto:?subject=<?= $shareTitle ?>&body=<?= $shareText ?>%20-%20<?= $shareUrl ?>" 
                                               class="share-btn share-email" 
                                               title="Per E-Mail teilen">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                                    <polyline points="22,6 12,13 2,6"/>
                                                </svg>
                                            </a>
                                            <button type="button" onclick="window.print()" class="share-btn share-print" title="Drucken">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <polyline points="6 9 6 2 18 2 18 9"/>
                                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                                                    <rect x="6" y="14" width="12" height="8"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Vehicle ID -->
                                        <div class="mt-4 text-xs text-gray-400">
                                            Fahrzeug-ID: <?= htmlspecialchars($vehicleId) ?>
                                        </div>
                                </div>
                            </div>
	                        
                        <!-- Vehicle Description + Hinweise (immer anzeigen) -->
                        <?php
                            $descriptionText = trim($vehicle['description'] ?? '');

                            // Check if this is a new car (10 km or less)
                            $mileage = (int)($vehicle['km'] ?? ($vehicle['mileage'] ?? 0));
                            $isNewCar = ($mileage <= 10);
                            $hasNewlines = (strpos($descriptionText, "\n") !== false);
                            $hasCommas = (strpos($descriptionText, ',') !== false);

                            // Extract EU import information if present
                            $euImportInfo = '';
                            if (preg_match('/EU-Importfahrzeug[^,]*(?:,[^,]*){0,10}$/i', $descriptionText, $matches)) {
                                $euImportInfo = trim($matches[0]);
                                // Remove EU import info from main description
                                $descriptionText = preg_replace('/,?\s*EU-Importfahrzeug[^,]*(?:,[^,]*){0,10}$/i', '', $descriptionText);
                                $descriptionText = trim($descriptionText, ', ');
                            }

                            // Split description into lines with smart detection:
                            // 1. New cars (10 km or less) -> always split by comma
                            // 2. Has newlines -> split by newline (normal used cars)
                            // 3. Has commas but no newlines -> split by comma
                            // 4. Neither -> split by newline (results in single item)
                            if ($isNewCar && $hasCommas) {
                                // For new cars with commas, split by comma
                                $descriptionLines = array_filter(array_map('trim', explode(',', $descriptionText)));
                            } elseif ($hasNewlines) {
                                // For cars with newlines (most used cars), split by newline
                                $descriptionLines = array_filter(array_map('trim', explode("\n", $descriptionText)));
                            } elseif ($hasCommas) {
                                // For cars with commas but no newlines, split by comma
                                $descriptionLines = array_filter(array_map('trim', explode(',', $descriptionText)));
                            } else {
                                // Fallback: split by newline (will result in single item if no newlines)
                                $descriptionLines = array_filter(array_map('trim', explode("\n", $descriptionText)));
                            }

                            $normalizedDescLines = [];
                            foreach ($descriptionLines as $line) {
                                $line = trim($line);
                                if ($line === '') {
                                    continue;
                                }

                                if (preg_match('/^\\*\\*(.+?)\\*\\*:?$/', $line, $matches)) {
                                    $label = rtrim(trim($matches[1]), ':');
                                    if ($label !== '') {
                                        $normalizedDescLines[] = $label . ':';
                                    }
                                    continue;
                                }

                                if (substr_count($line, ',') >= 1 && strlen($line) > 60) {
                                    $parts = preg_split('/(?<!\\d),(?!\\d)/', $line);
                                    if (is_array($parts) && count($parts) > 1) {
                                        foreach ($parts as $part) {
                                            $part = trim($part);
                                            if ($part !== '') {
                                                $normalizedDescLines[] = $part;
                                            }
                                        }
                                        continue;
                                    }
                                }

                                $normalizedDescLines[] = $line;
                            }
                            $descriptionLines = $normalizedDescLines;

                            $descNeedsToggle = count($descriptionLines) > 6;
                            $initialDescLines = array_slice($descriptionLines, 0, 6);
                            $remainingDescLines = array_slice($descriptionLines, 6);
                        ?>
                        <div class="card">
                            <div class="flex items-center justify-between gap-4 flex-wrap mb-3">
                                <h2 class="text-lg font-semibold">Ausstattung</h2>
                                <?php if ($descNeedsToggle): ?>
                                <button
                                    type="button"
                                    class="btn-outline text-sm"
                                    id="descriptionToggleBtn"
                                    aria-expanded="false"
                                    aria-controls="vehicleDescription"
                                    data-collapsed-label="Mehr anzeigen"
                                    data-expanded-label="Weniger anzeigen">
                                    Mehr anzeigen
                                </button>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($descriptionLines)): ?>
                            <ul id="vehicleDescription" class="features-list" data-expanded="false">
                                <?php foreach ($initialDescLines as $line): ?>
                                    <li class="feature-item"><?= htmlspecialchars($line) ?></li>
                                <?php endforeach; ?>
                                <?php foreach ($remainingDescLines as $line): ?>
                                    <li class="feature-item feature-hidden description-hidden"><?= htmlspecialchars($line) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
    
                            <div class="mt-6 border-t border-gray-200 pt-4 space-y-4">
                                <div class="rounded-xl bg-white border border-gray-200 p-4">
                                    <div class="text-sm font-semibold text-gray-900">Inklusive F.A.M. Autohaus Kiener Service Paket:</div>
                                    <ul class="mt-2 space-y-1 text-sm text-gray-700 list-disc pl-5">
                                        <li>TÜV/AU NEU wenn Notwendig (mindestens 1 Jahr)</li>
                                        <li>Inspektion NEU wenn Notwendig</li>
                                        <li>Aufbereitung Innen und Außen</li>
                                        <li>Karosseriecheck</li>
                                        <li>Sicherheitscheck</li>
                                    </ul>
                                    <p class="mt-4 text-sm text-gray-700 leading-relaxed">
                                        Gerne nehmen wir ihren Gebrauchtwagen in Zahlung und berechnen Ihnen ein individuelles Finanzierungsangebot, auch ohne Anzahlung
                                    </p>
                                </div>
    
                                <div class="rounded-xl bg-[#fff4ee] border border-orange-200/40 p-4">
                                    <div class="text-sm font-semibold text-gray-900">Gebrauchtwagengarantie</div>
                                    <p class="mt-1 text-sm text-gray-700 leading-relaxed">
                                        bis zu 60 Monate Gebrauchtwagengarantie möglich für Fahrzeuge mit einem max. Alter von 8 Jahren oder max. 150.000 KM Laufleistung (Deutschlandweit gültig, 1 Jahr inklusive erweiterbar bis zu 5 Jahren gegen geringen Aufpreis möglich, sprechen Sie uns an)
                                    </p>
                                </div>
    
                                <div class="rounded-xl bg-gray-50 border border-gray-200 p-4">
                                    <div class="text-sm font-semibold text-gray-900">Hinweise</div>
                                    <p class="mt-1 text-sm text-gray-700 leading-relaxed">
                                        Unser Verkaufsteam berät Sie gerne. Wir freuen uns auf Sie!
                                    </p>
                                    <p class="mt-3 text-sm text-gray-700 leading-relaxed">
                                        Zwischenverkauf und Irrtümer für dieses Angebot sind ausdrücklich vorbehalten. Ausschlaggebend sind einzig und allein die Vereinbarungen in der Auftragsbestätigung oder im Kaufvertrag. Den genauen Ausstattungsumfang erhalten Sie von unserem Verkaufspersonal. Bitte kontaktieren Sie uns. Dieses Inserat dient lediglich als Vorschau unseres Fahrzeuges und ist kein Bestandteil eines Kaufvertrages!
                                    </p>
                                </div>

                                <?php if (!empty($euImportInfo)): ?>
                                <div class="rounded-xl bg-blue-50 border border-blue-200 p-4">
                                    <div class="text-sm font-semibold text-gray-900">EU-Import Information</div>
                                    <p class="mt-1 text-sm text-gray-700 leading-relaxed">
                                        <?= htmlspecialchars($euImportInfo) ?>
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Equipment / Features -->
                        <?php if (!empty($vehicle['features'])): ?>
                        <?php 
                            $featureCount = count($vehicle['features']);
                            $initialFeatures = array_slice($vehicle['features'], 0, 4);
                            $remainingFeatures = array_slice($vehicle['features'], 4);
                        ?>
                        <div class="card">
                            <div class="flex items-center justify-between gap-4 flex-wrap">
                                <h2 class="text-lg font-semibold">Ausstattung</h2>
                                <?php if (!empty($remainingFeatures)): ?>
                                <button 
                                    class="btn-outline text-sm feature-toggle" 
                                    type="button" 
                                    id="featureToggleBtn" 
                                    aria-expanded="false" 
                                    data-collapsed-label="Alles anzeigen"
                                    data-expanded-label="Weniger anzeigen"
                                    aria-controls="featureExtra">
                                    Alles anzeigen
                                </button>
                                <?php endif; ?>
                            </div>

                            <ul id="featuresList" class="features-list" data-expanded="false">
                                <?php foreach ($initialFeatures as $feature): ?>
                                    <li class="feature-item"><?= htmlspecialchars($feature) ?></li>
                                <?php endforeach; ?>
                                <?php foreach ($remainingFeatures as $feature): ?>
                                    <li class="feature-item feature-hidden"><?= htmlspecialchars($feature) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
		                </div>
		                
		                <!-- Right Column: Details & Actions -->
		                <div class="lg:col-span-2 hidden lg:block min-w-0">
		                    <!-- Price & Title Card -->
		                    <div class="card lg:sticky lg:top-20">
		                        <div class="flex items-start justify-between gap-4 mb-4">
		                            <div>
		                                <h1 class="text-xl sm:text-2xl font-bold text-gray-900"><?= htmlspecialchars($vehicle['title']) ?></h1>
		                                <?php if (!empty($vehicle['subtitle'])): ?>
	                                <p class="text-gray-600 mt-1"><?= htmlspecialchars($vehicle['subtitle']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Price -->
                        <div class="bg-gray-50 rounded-xl p-4 mb-6">
                            <div class="text-3xl font-bold text-[#ed804d]"><?= htmlspecialchars($vehicle['priceLabel']) ?></div>
                            <?php if (!empty($vehicle['vatInfo'])): ?>
                            <div class="text-sm text-gray-500 mt-1"><?= htmlspecialchars($vehicle['vatInfo']) ?></div>
                            <?php endif; ?>
                        </div>
		                        
		                        <!-- Key Specs -->
		                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
		                            <?php if ($vehicle['year']): ?>
		                            <div class="spec-item">
		                                <div class="spec-label">Erstzulassung</div>
		                                <div class="spec-value"><?= $vehicle['year'] ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($vehicle['km']): ?>
                            <div class="spec-item">
                                <div class="spec-label">Kilometerstand</div>
                                <div class="spec-value"><?= number_format($vehicle['km'], 0, ',', '.') ?> km</div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($vehicle['fuel'])): ?>
                            <div class="spec-item">
                                <div class="spec-label">Kraftstoff</div>
                                <div class="spec-value"><?= htmlspecialchars(localize_fuel($vehicle['fuel'])) ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($vehicle['gearbox'])): ?>
                            <div class="spec-item">
                                <div class="spec-label">Getriebe</div>
                                <div class="spec-value"><?= htmlspecialchars(localize_gearbox($vehicle['gearbox'])) ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($vehicle['powerKW'])): ?>
                            <div class="spec-item">
                                <div class="spec-label">Leistung</div>
                                <div class="spec-value"><?= $vehicle['powerKW'] ?> kW (<?= round($vehicle['powerKW'] * 1.35962) ?> PS)</div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (($vehicle['owners'] ?? null) !== null): ?>
                            <div class="spec-item">
                                <div class="spec-label">Fahrzeughalter</div>
                                <div class="spec-value"><?= (int)$vehicle['owners'] ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($vehicle['color'])): ?>
                            <div class="spec-item">
                                <div class="spec-label">Farbe</div>
                                <div class="spec-value"><?= htmlspecialchars($vehicle['color']) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Action Buttons -->
                        <div class="space-y-3">
                            <a href="kontakt.php?fahrzeug=<?= urlencode($vehicleId) ?>&titel=<?= urlencode($vehicle['title']) ?>" 
                               class="btn-primary w-full text-center text-lg py-3">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                    <polyline points="22,6 12,13 2,6"/>
                                </svg>
                                Anfrage senden
                            </a>
                            
                            <?php if ($appointmentEnabled): ?>
                            <a href="termin.php?fahrzeug=<?= urlencode($vehicleId) ?>&typ=probefahrt" 
                               class="btn-outline w-full text-center">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                Probefahrt vereinbaren
                            </a>
                            <?php endif; ?>
                            
                            <a href="tel:+4962039302450" class="btn-outline w-full text-center">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                </svg>
                                06203 - 9 30 24 50
                            </a>

                            <?php if (!empty($vehicle['url'])): ?>
                            <a href="<?= htmlspecialchars($vehicle['url']) ?>" class="btn-outline w-full text-center" target="_blank" rel="noopener">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M18 13v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
                                    <polyline points="15 3 21 3 21 9"/>
                                    <line x1="10" y1="14" x2="21" y2="3"/>
                                </svg>
                                Auf mobile.de ansehen
                            </a>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Social Share -->
                        <div class="mt-6 pt-6 border-t">
                            <div class="text-sm text-gray-500 mb-3">Fahrzeug teilen:</div>
                            <div class="flex gap-2">
                                <a href="https://wa.me/?text=<?= $shareText ?>%20<?= $shareUrl ?>" 
                                   target="_blank" rel="noopener"
                                   class="share-btn share-whatsapp" 
                                   title="Per WhatsApp teilen">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                                    </svg>
                                </a>
                                <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" 
                                   target="_blank" rel="noopener"
                                   class="share-btn share-facebook" 
                                   title="Auf Facebook teilen">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                    </svg>
                                </a>
                                <a href="mailto:?subject=<?= $shareTitle ?>&body=<?= $shareText ?>%20-%20<?= $shareUrl ?>" 
                                   class="share-btn share-email" 
                                   title="Per E-Mail teilen">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                        <polyline points="22,6 12,13 2,6"/>
                                    </svg>
                                </a>
                                <button onclick="window.print()" class="share-btn share-print" title="Drucken">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <polyline points="6 9 6 2 18 2 18 9"/>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                                        <rect x="6" y="14" width="12" height="8"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        
                        <!-- Vehicle ID -->
	                        <div class="mt-4 text-xs text-gray-400">
	                            Fahrzeug-ID: <?= htmlspecialchars($vehicleId) ?>
	                        </div>
	                    </div>
	                </div>
	            </div>
	        </section>
        
        <!-- Similar Vehicles -->
        <?php if (!empty($similarVehicles)): ?>
        <section class="bg-gray-50 py-12">
            <div class="mx-auto max-w-7xl px-4">
                <h2 class="text-2xl font-semibold mb-6">Ähnliche Fahrzeuge</h2>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    <?php foreach ($similarVehicles as $similar): ?>
                    <a href="fahrzeug.php?id=<?= urlencode($similar['adId']) ?>" class="vehicle-card group">
                        <div class="thumb">
                            <img src="<?= htmlspecialchars(proxy_image_url($similar['img'] ?? '')) ?>" 
                                 alt="<?= htmlspecialchars($similar['title']) ?>" 
                                 loading="lazy">
                        </div>
                        <div class="body">
                            <div class="header">
                                <h3 class="title"><?= htmlspecialchars($similar['title']) ?></h3>
                                <span class="pricePill"><?= htmlspecialchars($similar['priceLabel']) ?></span>
                            </div>
                            <p class="meta"><?= htmlspecialchars($similar['specs'] ?? '') ?></p>
                            <div class="footer">
                                <span class="text-sm text-gray-500">Details ansehen</span>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
        
        <?php endif; ?>
    </main>
    
    <!-- Footer -->
    <footer class="border-t">
        <div class="mx-auto max-w-7xl px-4 py-10 text-sm text-gray-600 grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
            <div>
                <div class="font-medium text-gray-900">Autozentrum Kiener</div>
                <p class="mt-2">Ihr Partner für Gebrauchtwagen, Service & Finanzierung in Ladenburg.</p>
            </div>
            <div>
                <div class="font-medium text-gray-900">Rechtliches</div>
                <ul class="mt-2 space-y-2">
                    <li><a href="impressum.html" class="hover:underline">Impressum</a></li>
                    <li><a href="datenschutz.html" class="hover:underline">Datenschutz</a></li>
                    <li><button id="cookieSettingsBtn" class="link">Cookie-Einstellungen</button></li>
                </ul>
            </div>
            <div>
                <div class="font-medium text-gray-900">Kontakt</div>
                <ul class="mt-2 space-y-2">
                    <li><a href="tel:+4962039302450" class="hover:underline">06203 - 9 30 24 50</a></li>
                    <li><a href="tel:+4915174509328" class="hover:underline">0151 - 74 50 93 28</a></li>
                    <li><a href="mailto:azkiener@gmx.de" class="hover:underline">azkiener@gmx.de</a></li>
                    <li>Wallstadter Straße 49/1 · 68526 Ladenburg</li>
                </ul>
            </div>
            <div>
                <div class="font-medium text-gray-900">Newsletter</div>
                <form id="newsletterForm" class="mt-2 flex gap-2" novalidate>
                    <input type="email" required placeholder="Ihre E-Mail" class="input" id="newsletterEmail">
                    <button class="btn-primary">Anmelden</button>
                </form>
            </div>
        </div>
        <div class="text-center text-xs text-gray-500 pb-16">© <span id="year"></span> F.A.M. Autohaus Kiener GmbH & Co. KG</div>
    </footer>
    
    <!-- Lightbox Modal -->
    <div id="lightbox" class="lightbox" role="dialog" aria-modal="true" aria-label="Bildergalerie">
        <button class="lightbox-close" onclick="closeLightbox()" aria-label="Schließen">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="18" y1="6" x2="6" y2="18"/>
                <line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>
        <button class="lightbox-nav lightbox-prev" onclick="navigateLightbox(-1)" aria-label="Vorheriges Bild">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"/>
            </svg>
        </button>
        <button class="lightbox-nav lightbox-next" onclick="navigateLightbox(1)" aria-label="Nächstes Bild">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="9 18 15 12 9 6"/>
            </svg>
        </button>
        <div class="lightbox-content">
            <img id="lightboxImage" src="" alt="">
        </div>
        <div class="lightbox-counter">
            <span id="lightboxIndex">1</span> / <span id="lightboxTotal">1</span>
        </div>
    </div>
    
    <button id="backToTop" class="back-to-top" aria-label="Nach oben">↑</button>
    
    <script>
        // Image Gallery Data
        const images = <?= json_encode(array_map(function($img) { return proxy_image_url($img); }, $vehicle['images'] ?? [])) ?>;
        var currentImageIndex = 0;
        
        // Select thumbnail image with slide animation
        function selectImage(index, direction = 'next') {
            if (index < 0 || index >= images.length) return;
            if (index === currentImageIndex) return;

            const mainImg = document.getElementById('mainImage');
            const galleryMain = document.getElementById('galleryMain');
            if (!mainImg) return;

            const isNext = direction === 'next' || index > currentImageIndex;
            const slideOutClass = isNext ? 'slide-out-left' : 'slide-out-right';
            const slideInClass = isNext ? 'slide-in-right' : 'slide-in-left';

            // Disable hover effects during animation
            if (galleryMain) galleryMain.classList.add('is-animating');

            // Slide out current image
            mainImg.classList.add(slideOutClass);

            // After slide-out animation completes, update image and slide in
            setTimeout(() => {
                currentImageIndex = index;

                // Remove all animation classes
                mainImg.classList.remove(slideOutClass, 'slide-out-left', 'slide-out-right', 'slide-in-left', 'slide-in-right');

                // Update image source
                mainImg.src = images[index];

                // Update counter
                const counter = document.getElementById('currentIndex');
                if (counter) counter.textContent = index + 1;

                // Update active thumbnail
                document.querySelectorAll('.gallery-thumb').forEach((thumb, i) => {
                    thumb.classList.toggle('active', i === index);
                });

	                const activeThumb = document.querySelector(`.gallery-thumb[data-index="${index}"]`);
	                const thumbContainer = document.getElementById('galleryThumbs');
	                if (activeThumb && thumbContainer) {
	                    const thumbLeft = activeThumb.offsetLeft;
	                    const thumbWidth = activeThumb.offsetWidth;
	                    const targetLeft = Math.max(
	                        0,
	                        thumbLeft - ((thumbContainer.clientWidth - thumbWidth) / 2)
	                    );
	                    thumbContainer.scrollTo({ left: targetLeft, behavior: 'smooth' });
	                }

                // Slide in new image
                requestAnimationFrame(() => {
                    mainImg.classList.add(slideInClass);

                    // Clean up animation class after animation completes
                    setTimeout(() => {
                        mainImg.classList.remove(slideInClass, 'slide-out-left', 'slide-out-right', 'slide-in-left', 'slide-in-right');
                        // Re-enable hover effects after full animation completes
                        if (galleryMain) galleryMain.classList.remove('is-animating');
                    }, 300);
                });
            }, 150); // Faster transition - match slide-out duration
        }

        function navigateGallery(direction) {
            if (!images || images.length < 2) return;
            let newIndex = currentImageIndex + direction;
            if (newIndex < 0) newIndex = images.length - 1;
            if (newIndex >= images.length) newIndex = 0;

            const navDirection = direction > 0 ? 'next' : 'prev';
            selectImage(newIndex, navDirection);
        }

        function initThumbSlider() {
            const thumbContainer = document.getElementById('galleryThumbs');
            const prevBtn = document.getElementById('thumbPrev');
            const nextBtn = document.getElementById('thumbNext');
            if (!thumbContainer || !prevBtn || !nextBtn) return;

            const scrollStep = () => Math.max(thumbContainer.clientWidth * 0.7, 160);

            const updateNavState = () => {
                const maxScroll = thumbContainer.scrollWidth - thumbContainer.clientWidth;
                const current = thumbContainer.scrollLeft;
                prevBtn.disabled = current <= 4;
                nextBtn.disabled = current >= maxScroll - 4;
            };

            prevBtn.addEventListener('click', () => {
                thumbContainer.scrollBy({ left: -scrollStep(), behavior: 'smooth' });
            });

            nextBtn.addEventListener('click', () => {
                thumbContainer.scrollBy({ left: scrollStep(), behavior: 'smooth' });
            });

            thumbContainer.addEventListener('scroll', updateNavState);
            window.addEventListener('resize', updateNavState);
            updateNavState();
        }

        function initMainGallerySwipe() {
            const galleryMain = document.getElementById('galleryMain');
            const mainImg = document.getElementById('mainImage');
            if (!galleryMain || !mainImg || !images || images.length < 2) return;

            let mainTouchStartX = 0;
            let mainTouchStartY = 0;
            let suppressClickUntil = 0;

            galleryMain.addEventListener('touchstart', (e) => {
                if (!e.changedTouches || e.changedTouches.length === 0) return;
                mainTouchStartX = e.changedTouches[0].screenX;
                mainTouchStartY = e.changedTouches[0].screenY;
            }, { passive: true });

            galleryMain.addEventListener('touchend', (e) => {
                if (!e.changedTouches || e.changedTouches.length === 0) return;
                const mainTouchEndX = e.changedTouches[0].screenX;
                const mainTouchEndY = e.changedTouches[0].screenY;

                const diffX = mainTouchStartX - mainTouchEndX;
                const diffY = mainTouchStartY - mainTouchEndY;

                if (Math.abs(diffX) > 50 && Math.abs(diffY) < 40) {
                    suppressClickUntil = Date.now() + 400;
                    navigateGallery(diffX > 0 ? 1 : -1);
                }
            }, { passive: true });

            // Prevent accidental lightbox opening after swipe gesture
            mainImg.addEventListener('click', (e) => {
                if (Date.now() < suppressClickUntil) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                }
            }, true);
        }
        
        // Lightbox functions
        function openLightbox(index) {
            currentImageIndex = index;
            const lightbox = document.getElementById('lightbox');
            const lightboxImg = document.getElementById('lightboxImage');
            const lightboxIndex = document.getElementById('lightboxIndex');
            const lightboxTotal = document.getElementById('lightboxTotal');
            
            lightboxImg.src = images[index];
            lightboxIndex.textContent = index + 1;
            lightboxTotal.textContent = images.length;
            
            lightbox.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeLightbox() {
            document.getElementById('lightbox').classList.remove('active');
            document.body.style.overflow = '';
        }
        
        function navigateLightbox(direction) {
            let newIndex = currentImageIndex + direction;
            if (newIndex < 0) newIndex = images.length - 1;
            if (newIndex >= images.length) newIndex = 0;
            
            currentImageIndex = newIndex;
            document.getElementById('lightboxImage').src = images[newIndex];
            document.getElementById('lightboxIndex').textContent = newIndex + 1;
            selectImage(newIndex);
        }
        
        // Keyboard navigation
        document.addEventListener('keydown', (e) => {
            const lightbox = document.getElementById('lightbox');
            if (!lightbox.classList.contains('active')) return;
            
            if (e.key === 'Escape') closeLightbox();
            if (e.key === 'ArrowLeft') navigateLightbox(-1);
            if (e.key === 'ArrowRight') navigateLightbox(1);
        });
        
        // Close lightbox on backdrop click
        document.getElementById('lightbox').addEventListener('click', (e) => {
            if (e.target.id === 'lightbox' || e.target.classList.contains('lightbox-content')) {
                closeLightbox();
            }
        });
        
        // Swipe support for mobile
        let touchStartX = 0;
        let touchEndX = 0;
        
        document.getElementById('lightbox').addEventListener('touchstart', (e) => {
            touchStartX = e.changedTouches[0].screenX;
        }, { passive: true });
        
        document.getElementById('lightbox').addEventListener('touchend', (e) => {
            touchEndX = e.changedTouches[0].screenX;
            const diff = touchStartX - touchEndX;
            if (Math.abs(diff) > 50) {
                navigateLightbox(diff > 0 ? 1 : -1);
            }
        }, { passive: true });

        initThumbSlider();
        initMainGallerySwipe();

        // Ausstattung Toggle
        (function() {
            const toggleBtn = document.getElementById('featureToggleBtn');
            const list = document.getElementById('featuresList');
            if (!toggleBtn || !list) return;

            const items = list.querySelectorAll('.feature-item');
            const hiddenItems = list.querySelectorAll('.feature-hidden');
            const collapsedLabel = toggleBtn.dataset.collapsedLabel || toggleBtn.textContent;
            const expandedLabel = toggleBtn.dataset.expandedLabel || 'Weniger anzeigen';

            // Hide hidden items initially
            hiddenItems.forEach(item => item.style.display = 'none');

            toggleBtn.addEventListener('click', () => {
                const isExpanded = toggleBtn.getAttribute('aria-expanded') === 'true';
                const nextState = !isExpanded;
                hiddenItems.forEach(item => item.style.display = nextState ? 'block' : 'none');
                toggleBtn.setAttribute('aria-expanded', String(nextState));
                toggleBtn.textContent = nextState ? expandedLabel : collapsedLabel;
            });
        })();

        // Beschreibung Toggle
        (function() {
            const btn = document.getElementById('descriptionToggleBtn');
            const list = document.getElementById('vehicleDescription');
            if (!btn || !list) return;

            const hiddenItems = list.querySelectorAll('.description-hidden');
            const collapsedLabel = btn.dataset.collapsedLabel || btn.textContent;
            const expandedLabel = btn.dataset.expandedLabel || 'Weniger anzeigen';

            // Hide hidden items initially
            hiddenItems.forEach(item => item.style.display = 'none');

            btn.addEventListener('click', () => {
                const isExpanded = btn.getAttribute('aria-expanded') === 'true';
                const nextState = !isExpanded;
                hiddenItems.forEach(item => item.style.display = nextState ? 'block' : 'none');
                btn.setAttribute('aria-expanded', String(nextState));
                btn.textContent = nextState ? expandedLabel : collapsedLabel;
            });
        })();
        
        // Year
        document.getElementById('year').textContent = new Date().getFullYear();
    </script>
    <script src="assets/js/vendor/gsap.min.js" defer></script>
    <script src="assets/js/vendor/ScrollTrigger.min.js" defer></script>
    <script src="assets/js/vendor/lenis.min.js" defer></script>
    <script src="assets/js/main.js?v=3" defer></script>
    <script src="/assets/js/vehicle_tracking.js" defer></script>
</body>
</html>
