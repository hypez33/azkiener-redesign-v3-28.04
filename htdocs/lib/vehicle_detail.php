<?php
/**
 * Vehicle Detail Helper Functions
 * Autozentrum Kiener
 * 
 * Functions for fetching and processing vehicle details from mobile.de API
 */

declare(strict_types=1);

/**
 * Lowercase helper with mbstring fallback.
 */
function str_lower(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
}

/**
 * Get detailed vehicle information by ID
 */
function get_vehicle_detail(string $adId): ?array
{
    if (empty($adId)) {
        return null;
    }
    
    try {
        // First try to get from cache
        $cached = get_vehicle_from_cache($adId);
        
        // Fetch full detail from API
        $detail = fetch_ad_detail($adId);
        
        if (!$detail) {
            return $cached; // Return cached basic data if API fails
        }
        
        // Unwrap if nested
        if (isset($detail['ad']) && is_array($detail['ad'])) {
            $detail = $detail['ad'];
        }
        
        return normalize_vehicle_detail($detail, $cached);
        
    } catch (Exception $e) {
        error_log("Vehicle detail fetch failed for $adId: " . $e->getMessage());
        
        // Try to return cached data
        $cached = get_vehicle_from_cache($adId);
        if ($cached) {
            return $cached;
        }
        
        return null;
    }
}

/**
 * Get vehicle basic data from cache
 */
function get_vehicle_from_cache(string $adId): ?array
{
    $cache = read_cache();
    $items = $cache['data'] ?? [];
    
    foreach ($items as $item) {
        if (($item['adId'] ?? '') === $adId) {
            return $item;
        }
    }
    
    return null;
}

/**
 * Normalize detailed vehicle data from API response
 */
function normalize_vehicle_detail(array $ad, ?array $cached = null): array
{
    $vehicle = [];
    
    // Basic identifiers
    $vehicle['adId'] = $ad['mobileAdId'] ?? $ad['id'] ?? $ad['adKey'] ?? ($cached['adId'] ?? '');
    $vehicle['url'] = $ad['detailPageUrl'] ?? $ad['adUrl'] ?? $ad['url'] ?? ($cached['url'] ?? '#');
    
    // Title building
    $make = trim((string)($ad['make'] ?? ''));
    $model = trim((string)($ad['model'] ?? ''));
    $variant = trim((string)($ad['modelDescription'] ?? $ad['variant'] ?? ''));
    
    // Clean variant from duplicate make/model
    if ($variant && $make) {
        $variant = preg_replace('~^' . preg_quote($make, '~') . '\b[\s\-_/]*~i', '', $variant) ?? $variant;
    }
    if ($variant && $model) {
        $variant = preg_replace('~^' . preg_quote($model, '~') . '\b[\s\-_/]*~i', '', $variant) ?? $variant;
    }
    
    $vehicle['make'] = $make;
    $vehicle['model'] = $model;
    $vehicle['variant'] = trim($variant);
    $baseTitle = trim(implode(' ', array_filter([$make, $model, $variant]))) ?: ($ad['title'] ?? 'Fahrzeug');
    if (!function_exists('ai_get_cached_title')) {
        require_once __DIR__ . '/ai_helpers.php';
    }
    $vehicle['title'] = function_exists('ai_get_cached_title')
        ? ai_get_cached_title((string)$vehicle['adId'], $baseTitle)
        : $baseTitle;
    $vehicle['subtitle'] = $ad['subHeadline'] ?? $ad['subtitle'] ?? '';
    
    // Get specifics
    $specifics = $ad['specifics'] ?? [];
    $tech = $specifics['technical'] ?? [];
    
    // Mileage
    $vehicle['km'] = (int)($specifics['mileage'] ?? $ad['mileage'] ?? 0);
    
    // Year / First Registration
    $yearSources = [
        $specifics['firstRegistrationDate'] ?? null,
        $ad['firstRegistrationDate'] ?? null,
        $ad['firstRegistration'] ?? null,
        $ad['modelYear'] ?? null,
    ];
    $vehicle['year'] = 0;
    foreach ($yearSources as $src) {
        $year = normalize_year_value($src);
        if ($year) {
            $vehicle['year'] = $year;
            break;
        }
    }
    
    // Technical specs
    $vehicle['fuel'] = $tech['fuel'] ?? $ad['fuel'] ?? '';
    $vehicle['gearbox'] = $tech['gearbox'] ?? $ad['gearbox'] ?? '';
    $vehicle['powerKW'] = $tech['power'] ?? $ad['powerKW'] ?? $ad['power'] ?? null;
    $vehicle['powerPS'] = $vehicle['powerKW'] ? (int)round($vehicle['powerKW'] * 1.35962) : null;
    $vehicle['engineSize'] = $tech['cubicCapacity'] ?? $ad['cubicCapacity'] ?? null;
    $vehicle['doors'] = $specifics['doorCount'] ?? $ad['doors'] ?? null;
    $vehicle['seats'] = $specifics['numSeats'] ?? $ad['seats'] ?? null;
    
    // Colors
    $vehicle['color'] = ucfirst(strtolower($specifics['exteriorColor'] ?? $ad['color'] ?? ''));
    $vehicle['interiorColor'] = $specifics['interiorColor'] ?? $ad['interiorColor'] ?? '';
    $vehicle['interiorMaterial'] = $specifics['upholstery'] ?? '';
    $vehicle['owners'] = isset($ad['numberOfPreviousOwners']) ? (int)$ad['numberOfPreviousOwners'] : null;
    
    // Category & Body Type
    $vehicle['category'] = $ad['vehicleCategory'] ?? $ad['category'] ?? '';
    $vehicle['bodyType'] = $ad['bodyType'] ?? '';
    
    // Price
    $priceBlock = $ad['price'] ?? [];
    $vehicle['price'] = parse_price_value($priceBlock);
    $vehicle['priceLabel'] = $vehicle['price'] > 0 ? nf_eur($vehicle['price']) : 'Preis auf Anfrage';
    $vehicle['vatInfo'] = determine_vat_info($priceBlock);
    
    // Build specs string
    $specs = [];
    if ($vehicle['year']) $specs[] = (string)$vehicle['year'];
    if ($vehicle['km']) $specs[] = number_format($vehicle['km'], 0, ',', '.') . ' km';
    if ($vehicle['fuel']) $specs[] = localize_fuel($vehicle['fuel']);
    if ($vehicle['gearbox']) $specs[] = localize_gearbox($vehicle['gearbox']);
    if ($vehicle['powerKW']) $specs[] = $vehicle['powerKW'] . ' kW (' . $vehicle['powerPS'] . ' PS)';
    $vehicle['specs'] = implode(' · ', $specs);
    
    // Images
    $vehicle['images'] = extract_all_images($ad);
    
    // Use cached image as fallback
    if (empty($vehicle['images']) && !empty($cached['img'])) {
        $vehicle['images'] = [$cached['img']];
    }
    
    // Description (formatted original text)
    $vehicle['description'] = format_vehicle_description($ad['description'] ?? $ad['sellerDescription'] ?? '');
    
    // Features / Equipment
    $vehicle['features'] = extract_features($ad);
    
    // Seller info (for schema)
    $vehicle['seller'] = [
        'name' => 'Autozentrum Kiener',
        'type' => 'AutoDealer',
        'address' => 'Wallstadter Straße 49/1, 68526 Ladenburg',
        'phone' => '+49 6203 9302450',
        'url' => 'https://azkiener.de'
    ];
    
    // Condition
    $vehicle['condition'] = $ad['usedCarSeal'] ?? 'used';
    
    // Additional data for schema
    $vehicle['vin'] = $ad['vin'] ?? null;
    $vehicle['vehicleTransmission'] = map_transmission_schema($vehicle['gearbox']);
    $vehicle['fuelType'] = map_fuel_schema($vehicle['fuel']);
    $vehicle['driveWheelConfiguration'] = $ad['drivetrain'] ?? null;
    
    return $vehicle;
}

/**
 * Extract all images from vehicle data
 */
function extract_all_images(array $ad): array
{
    $images = [];
    
    // Try images array
    if (isset($ad['images']) && is_array($ad['images'])) {
        if (array_is_list($ad['images'])) {
            foreach ($ad['images'] as $item) {
                $url = extract_image_url($item);
                if ($url && !in_array($url, $images)) {
                    $images[] = $url;
                }
            }
        } elseif (isset($ad['images']['images'])) {
            foreach ((array)$ad['images']['images'] as $item) {
                $url = extract_image_url($item);
                if ($url && !in_array($url, $images)) {
                    $images[] = $url;
                }
            }
        }
    }
    
    // Try media
    if (isset($ad['media']['images']) && is_array($ad['media']['images'])) {
        foreach ($ad['media']['images'] as $item) {
            $url = extract_image_url($item);
            if ($url && !in_array($url, $images)) {
                $images[] = $url;
            }
        }
    }
    
    // Try resources
    if (isset($ad['resources']['images']) && is_array($ad['resources']['images'])) {
        foreach ($ad['resources']['images'] as $item) {
            $url = extract_image_url($item);
            if ($url && !in_array($url, $images)) {
                $images[] = $url;
            }
        }
    }
    
    // Fallback to single image fields
    if (empty($images)) {
        $url = image_from_detail($ad);
        if ($url) {
            $images[] = $url;
        }
    }
    
    return $images;
}

/**
 * Extract URL from image data structure
 */
function extract_image_url($item): string
{
    if (is_string($item) && preg_match('~^https?://~i', $item)) {
        return $item;
    }
    
    if (is_array($item)) {
        // Prefer larger sizes
        foreach (['xxxl', 'xxl', 'xl', 'l', 'm', 's', 'url', 'href', 'src', 'originalUrl'] as $key) {
            if (!empty($item[$key]) && is_string($item[$key]) && preg_match('~^https?://~i', $item[$key])) {
                return $item[$key];
            }
        }
        
        // Check representations
        if (isset($item['representations']) && is_array($item['representations'])) {
            foreach ($item['representations'] as $rep) {
                $url = extract_image_url($rep);
                if ($url) return $url;
            }
        }
    }
    
    return '';
}

/**
 * Extract features/equipment from vehicle data
 */
function extract_features(array $ad): array
{
    $features = [];
    
    // Try features array
    if (isset($ad['features']) && is_array($ad['features'])) {
        foreach ($ad['features'] as $feature) {
            if (is_string($feature)) {
                $features[] = localize_feature($feature);
            } elseif (is_array($feature) && isset($feature['description'])) {
                $features[] = localize_feature($feature['description']);
            } elseif (is_array($feature) && isset($feature['name'])) {
                $features[] = localize_feature($feature['name']);
            }
        }
    }
    
    // Try equipment
    if (isset($ad['equipment']) && is_array($ad['equipment'])) {
        foreach ($ad['equipment'] as $item) {
            if (is_string($item)) {
                $features[] = localize_feature($item);
            } elseif (is_array($item) && isset($item['description'])) {
                $features[] = localize_feature($item['description']);
            }
        }
    }
    
    // Try specifics.features
    if (isset($ad['specifics']['features']) && is_array($ad['specifics']['features'])) {
        foreach ($ad['specifics']['features'] as $feature) {
            if (is_string($feature)) {
                $features[] = localize_feature($feature);
            }
        }
    }
    
    return array_unique($features);
}

/**
 * Format raw description text from mobile.de into a readable, compact form.
 */
function format_vehicle_description($raw): string
{
    $text = trim((string)$raw);
    if ($text === '') {
        return '';
    }

    // Decode common escaped sequences and separators
    $text = strtr($text, [
        "\\r\\n" => "\n",
        "\\n"    => "\n",
        "\\r"    => "\n",
        "\\t"    => ' ',
        "\\\\"   => "\n",
        "\n\n"   => "\n",  // Double newlines to single
    ]);

    // Also handle actual \r\n sequences that might be in the text
    $text = str_replace(["\r\n", "\r"], "\n", $text);

    // Split into lines, trim, drop empties
    $lines = preg_split('/[\n]+/', $text) ?: [];
    $lines = array_filter(array_map('trim', $lines), fn($l) => $l !== '');

    // If we got only one very long line, try to split it intelligently
    if (count($lines) === 1 && strlen($lines[0]) > 100) {
        $singleLine = $lines[0];

        // Try splitting by double spaces first (common separator)
        $doubleSpaceSplit = preg_split('/\s{2,}/', $singleLine);
        if (count($doubleSpaceSplit) > 1) {
            $lines = array_filter(array_map('trim', $doubleSpaceSplit), fn($l) => $l !== '');
        } else {
            // Try splitting before capital letters preceded by lowercase (German equipment pattern)
            // Pattern: "word Capitalword" -> split before Capital
            $smartSplit = preg_split('/(?<=[a-zäöüß])\s+(?=[A-ZÄÖÜ][a-zäöüß])/', $singleLine);
            if (count($smartSplit) > 1) {
                $lines = array_filter(array_map('trim', $smartSplit), fn($l) => $l !== '');
            }
        }
    }

    // Entferne Standort/Adress-Headerzeilen
    $lines = array_values(array_filter($lines, function ($line) {
        $lower = str_lower($line);
        if (strpos($lower, 'standort') === 0) return false;
        if (strpos($lower, 'autozentrum') === 0) return false;
        if (strpos($lower, 'f.a.m.') === 0) return false;
        if (strpos($lower, 'wallstadterstr') === 0) return false;
        if (strpos($lower, '68526') === 0) return false;
        return true;
    }));

    // Limit Länge
    $lines = array_slice($lines, 0, 20);

    // If nothing after cleaning, return original trimmed text
    if (empty($lines)) {
        return $text;
    }

    return implode("\n", $lines);
}

/**
 * Localize feature name from API
 */
function localize_feature(string $feature): string
{
    $map = [
        'ABS' => 'ABS',
        'ESP' => 'ESP',
        'AIRBAG_DRIVER' => 'Fahrerairbag',
        'AIRBAG_PASSENGER' => 'Beifahrerairbag',
        'AIRBAG_SIDE' => 'Seitenairbags',
        'AIRBAG_HEAD' => 'Kopfairbags',
        'AIR_CONDITIONING' => 'Klimaanlage',
        'AUTOMATIC_CLIMATE_CONTROL' => 'Klimaautomatik',
        'AUTOMATIC_CLIMATE_CONTROL_2_ZONES' => '2-Zonen-Klimaautomatik',
        'ALLOY_WHEELS' => 'Alufelgen',
        'BLUETOOTH' => 'Bluetooth',
        'CD_PLAYER' => 'CD-Player',
        'CENTRAL_LOCKING' => 'Zentralverriegelung',
        'CRUISE_CONTROL' => 'Tempomat',
        'ADAPTIVE_CRUISE_CONTROL' => 'Adaptiver Tempomat (ACC)',
        'DAYTIME_RUNNING_LIGHTS' => 'Tagfahrlicht',
        'ELECTRIC_WINDOWS' => 'Elektrische Fensterheber',
        'ELECTRIC_MIRRORS' => 'Elektrische Außenspiegel',
        'FOG_LIGHTS' => 'Nebelscheinwerfer',
        'HANDS_FREE' => 'Freisprecheinrichtung',
        'HEATED_SEATS' => 'Sitzheizung',
        'HEATED_STEERING_WHEEL' => 'Lenkradheizung',
        'HILL_START_ASSIST' => 'Berganfahrassistent',
        'ISOFIX' => 'ISOFIX',
        'LEATHER_SEATS' => 'Ledersitze',
        'LED_HEADLIGHTS' => 'LED-Scheinwerfer',
        'METALLIC_PAINT' => 'Metallic-Lackierung',
        'NAVIGATION_SYSTEM' => 'Navigationssystem',
        'PANORAMIC_ROOF' => 'Panoramadach',
        'PARKING_SENSORS_FRONT' => 'Einparkhilfe vorne',
        'PARKING_SENSORS_REAR' => 'Einparkhilfe hinten',
        'PARKING_SENSORS' => 'Einparkhilfe',
        'PARKING_ASSIST' => 'Parkassistent',
        'POWER_STEERING' => 'Servolenkung',
        'RAIN_SENSOR' => 'Regensensor',
        'REAR_VIEW_CAMERA' => 'Rückfahrkamera',
        'ROOF_RAILS' => 'Dachreling',
        'SEAT_MEMORY' => 'Sitze mit Memory',
        'SPORT_SEATS' => 'Sportsitze',
        'START_STOP' => 'Start-Stopp-Automatik',
        'SUNROOF' => 'Schiebedach',
        'TIRE_PRESSURE_MONITORING' => 'Reifendruckkontrolle',
        'TRACTION_CONTROL' => 'Traktionskontrolle',
        'TUNER' => 'Radio',
        'USB' => 'USB-Anschluss',
        'VOICE_CONTROL' => 'Sprachsteuerung',
        'XENON_LIGHTS' => 'Xenon-Scheinwerfer',
        'FOUR_WHEEL_DRIVE' => 'Allradantrieb',
        'TRAILER_HITCH' => 'Anhängerkupplung',
        'WARRANTY' => 'Garantie',
    ];
    
    $key = strtoupper(str_replace([' ', '-'], '_', $feature));
    return $map[$key] ?? ucfirst(strtolower(str_replace('_', ' ', $feature)));
}

/**
 * Determine VAT info from price block
 */
function determine_vat_info(array $priceBlock): string
{
    if (isset($priceBlock['vatRate']) && $priceBlock['vatRate'] > 0) {
        return 'inkl. ' . $priceBlock['vatRate'] . '% MwSt.';
    }
    
    if (isset($priceBlock['type'])) {
        $type = strtolower($priceBlock['type']);
        if (str_contains($type, 'gross') || str_contains($type, 'brutto')) {
            return 'Brutto, inkl. MwSt.';
        }
        if (str_contains($type, 'net') || str_contains($type, 'netto')) {
            return 'Netto, zzgl. MwSt.';
        }
    }
    
    if (isset($priceBlock['vatDeductible']) && $priceBlock['vatDeductible']) {
        return 'MwSt. ausweisbar';
    }
    
    return '';
}

/**
 * Localize fuel type
 */
function localize_fuel(string $fuel): string
{
    $map = [
        'PETROL' => 'Benzin',
        'DIESEL' => 'Diesel',
        'ELECTRIC' => 'Elektro',
        'ELECTRICITY' => 'Elektro',
        'HYBRID' => 'Hybrid',
        'HYBRID_PETROL' => 'Hybrid (Benzin)',
        'HYBRID_DIESEL' => 'Hybrid (Diesel)',
        'PLUGIN_HYBRID' => 'Plug-in-Hybrid',
        'LPG' => 'Autogas (LPG)',
        'CNG' => 'Erdgas (CNG)',
        'HYDROGEN' => 'Wasserstoff',
        'ETHANOL' => 'Ethanol (E85)',
    ];
    
    $key = strtoupper(str_replace([' ', '-'], '_', $fuel));
    return $map[$key] ?? ucfirst(strtolower($fuel));
}

/**
 * Localize gearbox type
 */
function localize_gearbox(string $gearbox): string
{
    $map = [
        'MANUAL_GEAR' => 'Schaltgetriebe',
        'AUTOMATIC_GEAR' => 'Automatik',
        'SEMIAUTOMATIC_GEAR' => 'Halbautomatik',
        'MANUAL' => 'Schaltgetriebe',
        'AUTOMATIC' => 'Automatik',
        'AUTOMATIK' => 'Automatik',
    ];
    
    $key = strtoupper(str_replace([' ', '-'], '_', $gearbox));
    return $map[$key] ?? ucfirst(strtolower(str_replace('_', ' ', $gearbox)));
}

/**
 * Map transmission to schema.org value
 */
function map_transmission_schema(string $gearbox): string
{
    $lower = strtolower($gearbox);
    if (str_contains($lower, 'auto')) {
        return 'https://schema.org/AutomaticTransmission';
    }
    return 'https://schema.org/ManualTransmission';
}

/**
 * Map fuel type to schema.org value
 */
function map_fuel_schema(string $fuel): string
{
    $lower = strtolower($fuel);
    if (str_contains($lower, 'diesel')) {
        return 'https://schema.org/DieselFuel';
    }
    if (str_contains($lower, 'electric') || str_contains($lower, 'elektro')) {
        return 'https://schema.org/ElectricFuel';
    }
    if (str_contains($lower, 'hybrid')) {
        return 'https://schema.org/HybridFuel';
    }
    if (str_contains($lower, 'lpg') || str_contains($lower, 'autogas')) {
        return 'https://schema.org/LPG';
    }
    if (str_contains($lower, 'cng') || str_contains($lower, 'erdgas')) {
        return 'https://schema.org/CNG';
    }
    return 'https://schema.org/Gasoline';
}

/**
 * Generate Vehicle schema.org structured data
 */
function generate_vehicle_schema(array $vehicle): array
{
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'Vehicle',
        'name' => $vehicle['title'],
        'description' => $vehicle['description'] ?? $vehicle['specs'],
        'url' => 'https://azkiener.de/fahrzeug.php?id=' . urlencode($vehicle['adId']),
        'brand' => [
            '@type' => 'Brand',
            'name' => $vehicle['make']
        ],
        'model' => $vehicle['model'],
        'vehicleModelDate' => $vehicle['year'] ? (string)$vehicle['year'] : null,
        'itemCondition' => 'https://schema.org/UsedCondition',
        'mileageFromOdometer' => [
            '@type' => 'QuantitativeValue',
            'value' => $vehicle['km'],
            'unitCode' => 'KMT'
        ],
        'fuelType' => $vehicle['fuelType'] ?? null,
        'vehicleTransmission' => $vehicle['vehicleTransmission'] ?? null,
        'color' => $vehicle['color'] ?? null,
        'vehicleInteriorColor' => $vehicle['interiorColor'] ?? null,
        'numberOfDoors' => $vehicle['doors'] ?? null,
        'vehicleSeatingCapacity' => $vehicle['seats'] ?? null,
        'vehicleIdentificationNumber' => $vehicle['vin'] ?? null,
    ];
    
    // Add engine if power is available
    if (!empty($vehicle['powerKW'])) {
        $schema['vehicleEngine'] = [
            '@type' => 'EngineSpecification',
            'enginePower' => [
                '@type' => 'QuantitativeValue',
                'value' => $vehicle['powerKW'],
                'unitCode' => 'KWT'
            ]
        ];
        
        if (!empty($vehicle['engineSize'])) {
            $schema['vehicleEngine']['engineDisplacement'] = [
                '@type' => 'QuantitativeValue',
                'value' => $vehicle['engineSize'],
                'unitCode' => 'CMQ'
            ];
        }
    }
    
    // Add images
    if (!empty($vehicle['images'])) {
        $schema['image'] = array_slice($vehicle['images'], 0, 10);
    }
    
    // Add offer
    if ($vehicle['price'] > 0) {
        $seller = is_array($vehicle['seller'] ?? null) ? $vehicle['seller'] : [];
        $schema['offers'] = [
            '@type' => 'Offer',
            'price' => $vehicle['price'],
            'priceCurrency' => 'EUR',
            'availability' => 'https://schema.org/InStock',
            'seller' => [
                '@type' => 'AutoDealer',
                'name' => $seller['name'] ?? 'Autozentrum Kiener',
                'telephone' => $seller['phone'] ?? '+4962039302450',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => 'Wallstadter Straße 49/1',
                    'postalCode' => '68526',
                    'addressLocality' => 'Ladenburg',
                    'addressCountry' => 'DE'
                ]
            ]
        ];
    }
    
    // Remove null values
    return array_filter($schema, fn($v) => $v !== null);
}

/**
 * Get similar vehicles based on make, price range
 */
function get_similar_vehicles(array $vehicle, int $limit = 4): array
{
    $cache = read_cache();
    $items = $cache['data'] ?? [];
    
    if (empty($items)) {
        return [];
    }
    
    $currentId = $vehicle['adId'] ?? '';
    $currentMake = strtolower($vehicle['make'] ?? '');
    $currentPrice = $vehicle['price'] ?? 0;
    
    // Score vehicles by similarity
    $scored = [];
    foreach ($items as $item) {
        if (($item['adId'] ?? '') === $currentId) {
            continue;
        }
        
        $score = 0;
        
        // Same make = high score
        $itemTitle = strtolower($item['title'] ?? '');
        if ($currentMake && str_contains($itemTitle, $currentMake)) {
            $score += 50;
        }
        
        // Similar price (within 30%)
        $itemPrice = $item['price'] ?? 0;
        if ($currentPrice > 0 && $itemPrice > 0) {
            $priceDiff = abs($itemPrice - $currentPrice) / $currentPrice;
            if ($priceDiff < 0.3) {
                $score += 30 * (1 - $priceDiff);
            }
        }
        
        // Same fuel type
        $currentFuel = strtolower($vehicle['fuel'] ?? '');
        $itemFuel = strtolower($item['fuel'] ?? '');
        if ($currentFuel && $currentFuel === $itemFuel) {
            $score += 10;
        }
        
        if ($score > 0) {
            $scored[] = ['score' => $score, 'item' => $item];
        }
    }
    
    // Sort by score descending
    usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
    
    // Return top items
    $result = [];
    foreach (array_slice($scored, 0, $limit) as $s) {
        $result[] = $s['item'];
    }
    
    // If not enough similar, fill with random
    if (count($result) < $limit) {
        $remaining = array_filter($items, fn($i) => ($i['adId'] ?? '') !== $currentId && !in_array($i, $result));
        shuffle($remaining);
        $result = array_merge($result, array_slice($remaining, 0, $limit - count($result)));
    }
    
    return $result;
}

/**
 * Generate proxied image URL
 */
function proxy_image_url(string $url): string
{
    if (empty($url)) {
        return '';
    }
    
    // Already proxied
    if (str_starts_with($url, 'img.php?u=') || str_starts_with($url, '/img.php?u=')) {
        return $url;
    }
    
    // External URL - proxy it
    if (preg_match('~^https?://~i', $url)) {
        return 'img.php?u=' . urlencode($url);
    }
    
    return $url;
}
