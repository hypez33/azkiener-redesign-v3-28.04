<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin_auth.php';
require_once __DIR__ . '/../lib/admin_dashboard.php';
require_once __DIR__ . '/../lib/vehicle_stats.php';

admin_security_headers();
admin_require_auth();

$stats = vehicle_stats_load();
$vehiclesRaw = $stats['vehicles'] ?? [];
$vehicles = [];

$summary = [
    'views' => 0,
    'interactions' => 0,
    'conversions' => 0,
];

$cut7 = date('Y-m-d', strtotime('-7 days'));
$cut30 = date('Y-m-d', strtotime('-30 days'));

function vehicle_conversion_rate(array $data): float {
    $views = (int)($data['stats']['views']['total'] ?? 0);
    $conv = array_sum($data['stats']['conversions'] ?? []);
    return $views > 0 ? round(($conv / $views) * 100, 2) : 0.0;
}

// Normalize vehicles and precompute metrics
foreach ($vehiclesRaw as $id => $data) {
    $viewsTotal = (int)($data['stats']['views']['total'] ?? 0);
    $interactions = $data['stats']['interactions'] ?? [];
    $conversions = $data['stats']['conversions'] ?? [];
    $convRate = vehicle_conversion_rate($data);
    $mobileStats = $data['mobile_de'] ?? null;

    $byDate = $data['stats']['views']['by_date'] ?? [];
    $views7 = 0; $views30 = 0;
    foreach ($byDate as $d => $cnt) {
        if ($d >= $cut7) $views7 += (int)$cnt;
        if ($d >= $cut30) $views30 += (int)$cnt;
    }

    $vehicles[] = [
        'id' => $id,
        'title' => $data['title'] ?? $id,
        'views' => $viewsTotal,
        'views7' => $views7,
        'views30' => $views30,
        'contact' => (int)($interactions['contact_click'] ?? 0),
        'appointment' => (int)($interactions['appointment_click'] ?? 0),
        'phone' => (int)($interactions['phone_click'] ?? 0),
        'whatsapp' => (int)($interactions['whatsapp_click'] ?? 0),
        'mobile_impressions' => isset($mobileStats['impressions']) && $mobileStats['impressions'] !== null ? (int)$mobileStats['impressions'] : null,
        'mobile_parkings' => isset($mobileStats['parkings']) && $mobileStats['parkings'] !== null ? (int)$mobileStats['parkings'] : null,
        'mobile_emails' => isset($mobileStats['emails']) && $mobileStats['emails'] !== null ? (int)$mobileStats['emails'] : null,
        'mobile_calls' => isset($mobileStats['calls']) && $mobileStats['calls'] !== null ? (int)$mobileStats['calls'] : null,
        'mobile_last_sync' => $mobileStats['last_sync'] ?? null,
        'conversions' => array_sum($conversions),
        'rate' => $convRate,
        'last_viewed' => $data['stats']['last_viewed'] ?? '',
    ];

    $summary['views'] += $viewsTotal;
    $summary['interactions'] += array_sum($interactions);
    $summary['conversions'] += array_sum($conversions);
}

usort($vehicles, fn($a, $b) => $b['views'] <=> $a['views']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fahrzeug-Statistiken | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
</head>
<body>
    <button class="mobile-menu-fab" id="mobileMenuToggle" aria-label="Menü öffnen" aria-expanded="false" aria-controls="adminSidebar">
        <span class="hamburger" aria-hidden="true">
            <span></span>
            <span></span>
            <span></span>
        </span>
    </button>
    <div class="admin-layout">
        <?php include __DIR__ . '/partials/sidebar.php'; ?>
        <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>
        <main class="main-content">
            <header class="content-header">
                <div>
                    <h1>Fahrzeug-Statistiken</h1>
                    <p class="subtitle">Aufrufe, Interaktionen und Conversions</p>
                </div>
                <div class="header-actions">
                    <a class="btn btn-outline" href="/api/vehicle_stats_export.php">CSV Export</a>
                    <button class="btn btn-primary" type="button" onclick="syncMobileDeStats(event)">mobile.de sync</button>
                    <button class="btn btn-outline danger" type="button" onclick="resetVehicleStats()">Statistiken zurücksetzen</button>
                </div>
            </header>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon visitors">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </div>
                    <div class="stat-content">
                        <span class="stat-value"><?= number_format($summary['views'], 0, ',', '.') ?></span>
                        <span class="stat-label">Views gesamt</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon contacts">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                            <polyline points="22,6 12,13 2,6"/>
                        </svg>
                    </div>
                    <div class="stat-content">
                        <span class="stat-value"><?= number_format($summary['interactions'], 0, ',', '.') ?></span>
                        <span class="stat-label">Interaktionen</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon newsletter">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3"/>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                        </svg>
                    </div>
                    <div class="stat-content">
                        <span class="stat-value"><?= number_format($summary['conversions'], 0, ',', '.') ?></span>
                        <span class="stat-label">Conversions</span>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon appointments">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <div class="stat-content">
                        <?php $rate = $summary['views'] ? round(($summary['conversions'] / $summary['views']) * 100, 2) : 0; ?>
                        <span class="stat-value"><?= number_format($rate, 2, ',', '.') ?>%</span>
                        <span class="stat-label">Conversion-Rate</span>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Alle Fahrzeuge</h2>
                    <a class="card-link" href="/api/vehicle_stats_export.php">CSV Export</a>
                </div>
                <div class="card-body table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Fahrzeug</th>
                                <th>Views</th>
                                <th>Letzte 7</th>
                                <th>Letzte 30</th>
                                <th>Contact</th>
                                <th>Termin</th>
                                <th>Telefon</th>
                                <th>WhatsApp</th>
                                <th>m.de Aufrufe</th>
                                <th>m.de Merkliste</th>
                                <th>m.de E-Mails</th>
                                <th>m.de Anrufe</th>
                                <th>Conversions</th>
                                <th>Rate</th>
                                <th>Zuletzt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($vehicles as $row): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars((string)$row['title']) ?></strong><br>
                                    <small><?= htmlspecialchars((string)$row['id']) ?></small>
                                </td>
                                <td><?= number_format($row['views'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['views7'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['views30'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['contact'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['appointment'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['phone'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['whatsapp'], 0, ',', '.') ?></td>
                                <td><?= $row['mobile_impressions'] !== null ? number_format($row['mobile_impressions'], 0, ',', '.') : '—' ?></td>
                                <td><?= $row['mobile_parkings'] !== null ? number_format($row['mobile_parkings'], 0, ',', '.') : '—' ?></td>
                                <td><?= $row['mobile_emails'] !== null ? number_format($row['mobile_emails'], 0, ',', '.') : '—' ?></td>
                                <td><?= $row['mobile_calls'] !== null ? number_format($row['mobile_calls'], 0, ',', '.') : '—' ?></td>
                                <td><?= number_format($row['conversions'], 0, ',', '.') ?></td>
                                <td><?= number_format($row['rate'], 2, ',', '.') ?>%</td>
                                <td><?= !empty($row['last_viewed']) ? htmlspecialchars((string)$row['last_viewed']) : '—' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    <script>
    async function syncMobileDeStats(event) {
        const btn = event?.currentTarget || event?.target;
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Syncing...';
        }

        try {
            const response = await fetch('/admin/api/actions.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'sync_mobile_de_stats',
                    csrf_token: '<?= admin_csrf_token() ?>'
                })
            });

            const result = await response.json();
            if (result.success) {
                alert(`✓ ${result.synced ?? 0} Fahrzeuge synchronisiert`);
                location.reload();
            } else {
                const msg = result.error || 'Unbekannter Fehler';
                alert('✗ Fehler: ' + msg);
            }
        } catch (error) {
            alert('✗ Sync fehlgeschlagen');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'mobile.de sync';
            }
        }
    }

    // Mobile sidebar toggle
    (function() {
        const toggleBtn = document.getElementById('mobileMenuToggle');
        const sidebar = document.getElementById('adminSidebar');
        const overlay = document.getElementById('sidebarOverlay');
        if (!toggleBtn || !sidebar) return;

        const navLinks = sidebar.querySelectorAll('.nav-item');
        const closeSidebar = () => {
            sidebar.classList.remove('open');
            toggleBtn.classList.remove('open');
            toggleBtn.setAttribute('aria-expanded', 'false');
            overlay && overlay.classList.remove('active');
            document.body.classList.remove('sidebar-open');
        };

        toggleBtn.addEventListener('click', () => {
            const isOpen = sidebar.classList.toggle('open');
            toggleBtn.classList.toggle('open', isOpen);
            toggleBtn.setAttribute('aria-expanded', String(isOpen));
            if (overlay) overlay.classList.toggle('active', isOpen);
            document.body.classList.toggle('sidebar-open', isOpen);
        });

        navLinks.forEach(link => link.addEventListener('click', closeSidebar));
        overlay && overlay.addEventListener('click', closeSidebar);
    })();

    async function resetVehicleStats() {
        if (!confirm('Statistiken wirklich zurücksetzen?')) return;
        try {
            const btns = document.querySelectorAll('[onclick=\"resetVehicleStats()\"]');
            btns.forEach(b => b.disabled = true);
            const response = await fetch('/admin/api/reset_vehicle_stats.php', { method: 'POST' });
            const data = await response.json();
            if (data.success) {
                alert('Statistiken zurückgesetzt');
                location.reload();
            } else {
                alert(data.error || 'Fehler beim Zurücksetzen');
            }
        } catch (e) {
            alert('Netzwerkfehler beim Zurücksetzen');
        } finally {
            const btns = document.querySelectorAll('[onclick=\"resetVehicleStats()\"]');
            btns.forEach(b => b.disabled = false);
        }
    }
    </script>
</body>
</html>
