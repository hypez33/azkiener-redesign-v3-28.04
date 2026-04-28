<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin_auth.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';

admin_init_session();
admin_security_headers();

if (!admin_is_authenticated()) {
    http_response_code(401);
    exit('Unauthorized');
}

$format = ($_GET['format'] ?? 'csv') === 'json' ? 'json' : 'csv';
$stats = vehicle_stats_load();
$vehicles = $stats['vehicles'] ?? [];

// Optional date filter
$from = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : null;
$to = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : null;

if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($vehicles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="vehicle_stats.csv"');
echo "\xEF\xBB\xBF"; // BOM für Excel

$out = fopen('php://output', 'w');
fputcsv($out, [
    'Fahrzeug-ID', 'Titel', 'Views', 'Letzte 7 Tage', 'Letzte 30 Tage',
    'Contact', 'Termin', 'Telefon', 'WhatsApp',
    'mobile.de Impressions', 'mobile.de Parkings', 'mobile.de E-Mails', 'mobile.de Anrufe',
    'Conversions', 'Conversion-Rate (%)', 'Zuletzt angesehen'
]);

$cut7 = date('Y-m-d', strtotime('-7 days'));
$cut30 = date('Y-m-d', strtotime('-30 days'));

foreach ($vehicles as $id => $data) {
    $title = $data['title'] ?? $id;
    $byDate = $data['stats']['views']['by_date'] ?? [];
    $totalViews = (int)($data['stats']['views']['total'] ?? 0);
    $views7 = 0; $views30 = 0;
    foreach ($byDate as $d => $cnt) {
        if ($from && $d < $from) continue;
        if ($to && $d > $to) continue;
        if ($d >= $cut7) $views7 += (int)$cnt;
        if ($d >= $cut30) $views30 += (int)$cnt;
    }
    $interactions = $data['stats']['interactions'] ?? [];
    $conversions = $data['stats']['conversions'] ?? [];
    $convCount = array_sum($conversions);
    $rate = $totalViews > 0 ? round(($convCount / $totalViews) * 100, 2) : 0;
    $mobileStats = $data['mobile_de'] ?? [];
    fputcsv($out, [
        $id,
        $title,
        $totalViews,
        $views7,
        $views30,
        (int)($interactions['contact_click'] ?? 0),
        (int)($interactions['appointment_click'] ?? 0),
        (int)($interactions['phone_click'] ?? 0),
        (int)($interactions['whatsapp_click'] ?? 0),
        $mobileStats['impressions'] ?? '',
        $mobileStats['parkings'] ?? '',
        $mobileStats['emails'] ?? '',
        $mobileStats['calls'] ?? '',
        $convCount,
        $rate,
        $data['stats']['last_viewed'] ?? '',
    ]);
}

fclose($out);
