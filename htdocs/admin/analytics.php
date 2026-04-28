<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/site_analytics.php';

admin_security_headers();
admin_require_auth();

$data = site_analytics_load();

$summaryToday = site_analytics_get_summary(1, $data);
$summary7 = site_analytics_get_summary(7, $data);
$summary30 = site_analytics_get_summary(30, $data);

$cfg = cfg();
$storagePath = (string)($cfg['STORAGE'] ?? '');
$storageWritable = $storagePath !== '' && is_dir($storagePath) && is_writable($storagePath);
$analyticsUpdated = $data['updated_at'] ?? null;
$analyticsLastError = site_analytics_get_last_error() ?? db_get_last_error();
$dbError = db_get_last_error();
$dbPath = (string)($cfg['DB_PATH'] ?? '');
$dbExists = $dbPath !== '' && is_file($dbPath);
$dbOk = db_available() && db();
$healthOk = $storageWritable && $dbOk;
$migrationDone = $dbOk ? db_meta_get('migration_done') : null;
$inventoryTs = null;
$contactsCount = null;
if ($dbOk) {
    $row = db_one('SELECT ts FROM cache_kv WHERE key = :key', ['key' => 'inventory']);
    $inventoryTs = isset($row['ts']) ? (int)$row['ts'] : null;
    $row = db_one('SELECT COUNT(*) as cnt FROM contacts WHERE deleted = 0', []);
    $contactsCount = isset($row['cnt']) ? (int)$row['cnt'] : null;
}
$inventoryTsLabel = $inventoryTs ? gmdate('c', $inventoryTs) : null;

function analytics_conversion_rate(array $summary): float
{
    $views = (int)($summary['pageviews_total'] ?? 0);
    $events = (int)($summary['events_total'] ?? 0);
    return $views > 0 ? round(($events / $views) * 100, 2) : 0.0;
}

function analytics_event_count(array $summary, string $name): int
{
    return (int)($summary['events'][$name] ?? 0);
}

$rangeParam = $_GET['days'] ?? '';
$range = is_numeric($rangeParam) ? (int)$rangeParam : 30;
$allowedRanges = [7, 30, 90, 365];
if (!in_array($range, $allowedRanges, true)) {
    $range = 30;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Analytics | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .health-card {
            border-left: 4px solid var(--success);
        }
        .health-card.is-bad {
            border-left-color: var(--danger);
            background: var(--danger-light);
        }
        .health-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .health-badge {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--success);
        }
        .health-badge.is-bad {
            color: var(--danger);
        }
        .health-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem 1.5rem;
            font-size: 0.875rem;
        }
        .health-grid span {
            color: var(--gray-600);
            font-weight: 600;
        }
        .health-grid strong {
            color: var(--gray-900);
            font-weight: 600;
        }
        .health-warning {
            color: var(--danger);
            font-weight: 600;
            margin-top: 0.75rem;
            font-size: 0.875rem;
        }
        .analytics-range {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem 0.75rem;
            background: #fff;
            border: 1px solid var(--gray-300);
            border-radius: var(--radius-sm);
            box-shadow: var(--shadow);
        }
        .analytics-range label {
            font-size: 0.8125rem;
            color: var(--gray-600);
            font-weight: 600;
        }
        .analytics-range select {
            border: none;
            background: transparent;
            font-size: 0.875rem;
            color: var(--gray-900);
            font-weight: 600;
            outline: none;
        }
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .analytics-grid.wide {
            grid-template-columns: repeat(2, 1fr);
        }
        @media (max-width: 1200px) {
            .analytics-grid,
            .analytics-grid.wide {
                grid-template-columns: 1fr;
            }
        }
        .chart-wrap {
            position: relative;
            height: 280px;
        }
        .chart-wrap.small {
            height: 230px;
        }
        .chart-canvas {
            width: 100%;
            height: 100%;
        }
        .chart-legend-note {
            font-size: 0.75rem;
            color: var(--gray-500);
        }
    </style>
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
                    <h1>Analytics</h1>
                    <p class="subtitle">DSGVO-konforme, cookieless Website-Analytics</p>
                </div>
                <div class="header-actions">
                    <div class="analytics-range">
                        <label for="analyticsRange">Zeitraum</label>
                        <select id="analyticsRange" aria-label="Zeitraum wählen">
                            <option value="7" <?= $range === 7 ? 'selected' : '' ?>>Letzte 7 Tage</option>
                            <option value="30" <?= $range === 30 ? 'selected' : '' ?>>Letzte 30 Tage</option>
                            <option value="90" <?= $range === 90 ? 'selected' : '' ?>>Letzte 90 Tage</option>
                            <option value="365" <?= $range === 365 ? 'selected' : '' ?>>Letzte 365 Tage</option>
                        </select>
                    </div>
                </div>
            </header>

            <div class="card health-card <?= $healthOk ? '' : 'is-bad' ?>" id="analyticsHealthCard" style="margin-bottom:1.5rem;">
                <div class="card-header">
                    <h2>Analytics Health</h2>
                    <div class="health-actions">
                        <span class="health-badge <?= $healthOk ? '' : 'is-bad' ?>" id="analyticsHealthBadge"><?= $healthOk ? 'OK' : 'Warnung' ?></span>
                        <button type="button" class="btn btn-outline btn-sm" id="analyticsSelfTest">Self-Test</button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="health-grid">
                        <div><span>STORAGE</span><br><strong id="analyticsStoragePath"><?= htmlspecialchars($storagePath ?: 'n/a') ?></strong></div>
                        <div><span>Writable</span><br><strong id="analyticsStorageWritable"><?= $storageWritable ? 'ja' : 'nein' ?></strong></div>
                        <div><span>DB Path</span><br><strong id="analyticsDbPath"><?= htmlspecialchars($dbPath ?: 'n/a') ?></strong></div>
                        <div><span>DB Exists / OK</span><br><strong id="analyticsDbStatus"><?= $dbExists ? 'ja' : 'nein' ?> · <?= $dbOk ? 'ok' : 'nein' ?></strong></div>
                        <div><span>Updated At</span><br><strong id="analyticsUpdatedAt"><?= $analyticsUpdated ? htmlspecialchars($analyticsUpdated) : 'n/a' ?></strong></div>
                        <div><span>Last Error</span><br><strong id="analyticsLastError"><?= $analyticsLastError ? htmlspecialchars($analyticsLastError) : '—' ?></strong></div>
                        <div><span>DB Error</span><br><strong id="analyticsDbError"><?= $dbError ? htmlspecialchars($dbError) : '—' ?></strong></div>
                        <div><span>Migration</span><br><strong id="analyticsMigrationDone"><?= $migrationDone ? htmlspecialchars($migrationDone) : '—' ?></strong></div>
                        <div><span>Inventory Cache</span><br><strong id="analyticsInventoryTs"><?= $inventoryTsLabel ? htmlspecialchars($inventoryTsLabel) : '—' ?></strong></div>
                        <div><span>Contacts</span><br><strong id="analyticsContactsCount"><?= $contactsCount !== null ? (int)$contactsCount : '—' ?></strong></div>
                    </div>
                    <div class="health-warning" id="analyticsHealthWarning" style="<?= $healthOk ? 'display:none;' : '' ?>">
                        Analytics konnte nicht schreiben. Bitte Storage-Berechtigungen prüfen (oder STORAGE_PATH setzen).
                    </div>
                    <div class="chart-legend-note" id="analyticsSelfTestStatus"></div>
                </div>
            </div>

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
                        <span class="stat-value"><?= number_format($summaryToday['pageviews_total'] ?? 0, 0, ',', '.') ?></span>
                        <span class="stat-label">Pageviews heute</span>
                        <span class="stat-sub">Kontakt: <?= analytics_event_count($summaryToday, 'contact_submitted') ?> · Termine: <?= analytics_event_count($summaryToday, 'appointment_booked') ?></span>
                        <span class="stat-sub highlight">Conversion: <?= analytics_conversion_rate($summaryToday) ?>%</span>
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
                        <span class="stat-value"><?= number_format($summary7['pageviews_total'] ?? 0, 0, ',', '.') ?></span>
                        <span class="stat-label">Pageviews (7 Tage)</span>
                        <span class="stat-sub">Kontakt: <?= analytics_event_count($summary7, 'contact_submitted') ?> · Termine: <?= analytics_event_count($summary7, 'appointment_booked') ?></span>
                        <span class="stat-sub highlight">Conversion: <?= analytics_conversion_rate($summary7) ?>%</span>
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
                        <span class="stat-value"><?= number_format($summary30['pageviews_total'] ?? 0, 0, ',', '.') ?></span>
                        <span class="stat-label">Pageviews (30 Tage)</span>
                        <span class="stat-sub">Kontakt: <?= analytics_event_count($summary30, 'contact_submitted') ?> · Termine: <?= analytics_event_count($summary30, 'appointment_booked') ?></span>
                        <span class="stat-sub highlight">Conversion: <?= analytics_conversion_rate($summary30) ?>%</span>
                    </div>
                </div>
            </div>

            <div class="analytics-grid">
                <div class="card">
                    <div class="card-header">
                        <h2>Pageviews Verlauf</h2>
                        <span class="chart-legend-note" id="analyticsRangeLabel">Letzte <?= (int)$range ?> Tage</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap">
                            <canvas id="analyticsLine" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h2>Top Seiten</h2>
                        <span class="chart-legend-note">nach Pageviews</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap">
                            <canvas id="analyticsTopPages" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="analytics-grid wide">
                <div class="card">
                    <div class="card-header">
                        <h2>Geräte</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap small">
                            <canvas id="analyticsDevices" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h2>Browser</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap small">
                            <canvas id="analyticsBrowsers" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h2>Betriebssystem</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap small">
                            <canvas id="analyticsOs" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h2>Referrer</h2>
                    </div>
                    <div class="card-body">
                        <div class="chart-wrap small">
                            <canvas id="analyticsReferrers" class="chart-canvas"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="/admin/assets/js/vendor/chart.umd.min.js"></script>
    <script src="/admin/assets/js/analytics.js"></script>
    <script>
        (function() {
            const toggleBtn = document.getElementById('mobileMenuToggle');
            const sidebar = document.getElementById('adminSidebar');
            const overlay = document.getElementById('sidebarOverlay');
            if (!toggleBtn || !sidebar) return;
            function closeMenu() {
                sidebar.classList.remove('open');
                document.body.classList.remove('sidebar-open');
                toggleBtn.setAttribute('aria-expanded', 'false');
            }
            toggleBtn.addEventListener('click', function() {
                const isOpen = sidebar.classList.toggle('open');
                document.body.classList.toggle('sidebar-open', isOpen);
                toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
            overlay && overlay.addEventListener('click', closeMenu);
            const links = sidebar.querySelectorAll('.nav-item');
            links.forEach(link => link.addEventListener('click', closeMenu));
        })();
    </script>
</body>
</html>
