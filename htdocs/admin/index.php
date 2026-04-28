<?php
/**
 * Admin Dashboard - Main Page
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';

admin_security_headers();
admin_require_auth();

// Get dashboard data
$visitorStats = admin_get_visitor_stats();
$contactData = admin_get_contact_submissions(10);
$appointmentData = admin_get_appointments(10);
$newsletterData = admin_get_newsletter_unsubscribes();
$vehicleStats = admin_get_vehicle_stats_summary();
$blockedSlots = admin_get_blocked_slots();
$systemInfo = admin_get_system_info();
$inventorySync = admin_get_inventory_sync_status();

$csrfToken = admin_csrf_token();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Dashboard | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
</head>
<body>
    <div class="admin-layout">
        <!-- Mobile Menu Button -->
        <button class="mobile-menu-fab" id="mobileMenuToggle" aria-label="Menü öffnen" aria-expanded="false" aria-controls="adminSidebar">
            <span class="hamburger" aria-hidden="true">
                <span></span>
                <span></span>
                <span></span>
            </span>
        </button>
        <!-- Sidebar -->
        <aside class="sidebar" id="adminSidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <span class="logo-icon"><img src="/assets/auto.png" alt=""></span>
                    <span class="logo-text">AZ Kiener</span>
                </div>
                <span class="badge">Admin</span>
            </div>
            
            <nav class="sidebar-nav">
                <a href="/admin/" class="nav-item active">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7"/>
                        <rect x="14" y="3" width="7" height="7"/>
                        <rect x="14" y="14" width="7" height="7"/>
                        <rect x="3" y="14" width="7" height="7"/>
                    </svg>
                    Dashboard
                </a>
                <a href="/admin/appointments.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    Termine
                    <?php if ($appointmentData['today'] > 0): ?>
                        <span class="nav-badge"><?= $appointmentData['today'] ?></span>
                    <?php endif; ?>
                </a>
                <a href="/admin/contacts.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                        <polyline points="22,6 12,13 2,6"/>
                    </svg>
                    Anfragen
                    <?php if ($contactData['unread'] > 0): ?>
                        <span class="nav-badge"><?= $contactData['unread'] ?></span>
                    <?php endif; ?>
                </a>
                <a href="/admin/newsletter.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="8.5" cy="7" r="4"/>
                        <line x1="18" y1="8" x2="23" y2="13"/>
                        <line x1="23" y1="8" x2="18" y2="13"/>
                    </svg>
                    Newsletter
                </a>
                <a href="/admin/vehicle_stats.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                        <path d="M7 12v5"/>
                        <path d="M12 7v10"/>
                        <path d="M17 10v7"/>
                    </svg>
                    Fahrzeug-Statistiken
                </a>
                <a href="/admin/analytics.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 19V5"/>
                        <path d="M4 19h16"/>
                        <path d="M8 15l3-4 3 3 4-6"/>
                    </svg>
                    Analytics
                </a>
                <a href="/admin/database.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <ellipse cx="12" cy="5" rx="8" ry="3"/>
                        <path d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/>
                        <path d="M4 11v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"/>
                    </svg>
                    Datenbank
                </a>
                <a href="/admin/logs.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 4h16v16H4z"/>
                        <line x1="8" y1="8" x2="16" y2="8"/>
                        <line x1="8" y1="12" x2="16" y2="12"/>
                        <line x1="8" y1="16" x2="13" y2="16"/>
                    </svg>
                    Logs
                </a>
                <a href="/admin/ai.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3z"/>
                    </svg>
                    AI
                </a>
                <a href="/admin/settings.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="3"/>
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                    </svg>
                    Einstellungen
                </a>
            </nav>
            
            <div class="sidebar-footer">
                <div class="user-info">
                    <div class="user-avatar">
                        <?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?>
                    </div>
                    <div class="user-details">
                        <span class="user-name"><?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
                        <span class="user-role">Administrator</span>
                    </div>
                </div>
                <a href="/admin/logout.php" class="logout-btn" title="Abmelden">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" y1="12" x2="9" y2="12"/>
                    </svg>
                </a>
            </div>
        </aside>
        <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>
        
        <!-- Main Content -->
        <main class="main-content">
            <header class="content-header">
                <div>
                    <h1>Dashboard</h1>
                    <p class="subtitle">Übersicht aller wichtigen Kennzahlen</p>
                </div>
                <div class="header-actions">
                    <button type="button" class="btn btn-outline" onclick="refreshVehicles()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="23 4 23 10 17 10"/>
                            <polyline points="1 20 1 14 7 14"/>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
                        </svg>
                        Fahrzeuge aktualisieren
                    </button>
                    <button type="button" class="btn btn-outline" onclick="clearCache()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="3 6 5 6 21 6"/>
                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                        </svg>
                        Cache leeren
                    </button>
                </div>
            </header>
            
            <!-- Stats Cards -->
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
                        <span class="stat-value"><?= number_format($visitorStats['today']) ?></span>
                        <span class="stat-label">Besucher heute</span>
                        <span class="stat-change positive">
                            <?php 
                            $change = $visitorStats['yesterday'] > 0 
                                ? round((($visitorStats['today'] - $visitorStats['yesterday']) / $visitorStats['yesterday']) * 100) 
                                : 0;
                            echo ($change >= 0 ? '+' : '') . $change . '% gg. gestern';
                            ?>
                        </span>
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
                        <span class="stat-value"><?= $appointmentData['upcoming'] ?></span>
                        <span class="stat-label">Anstehende Termine</span>
                        <span class="stat-sub"><?= $appointmentData['today'] ?> heute</span>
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
                        <span class="stat-value"><?= $contactData['total'] ?></span>
                        <span class="stat-label">Kontaktanfragen</span>
                        <?php if ($contactData['unread'] > 0): ?>
                            <span class="stat-sub highlight"><?= $contactData['unread'] ?> ungelesen</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon newsletter">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="8.5" cy="7" r="4"/>
                            <line x1="18" y1="8" x2="23" y2="13"/>
                            <line x1="23" y1="8" x2="18" y2="13"/>
                        </svg>
                    </div>
                    <div class="stat-content">
                        <span class="stat-value"><?= $newsletterData['total'] ?></span>
                        <span class="stat-label">Newsletter-Abmeldungen</span>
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
                        <span class="stat-value"><?= number_format($vehicleStats['total_views'] ?? 0) ?></span>
                        <span class="stat-label">Fahrzeug-Views gesamt</span>
                        <span class="stat-sub"><?= number_format($vehicleStats['total_conversions'] ?? 0) ?> Conversions</span>
                    </div>
                </div>
            </div>
            
            <!-- Main Content Grid -->
            <div class="content-grid">
                <!-- Recent Appointments -->
                <div class="card">
                    <div class="card-header">
                        <h2>Aktuelle Termine</h2>
                        <a href="/admin/appointments.php" class="card-link">Alle anzeigen →</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($appointmentData['items'])): ?>
                            <div class="empty-state">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                <p>Keine Termine vorhanden</p>
                            </div>
                        <?php else: ?>
                            <div class="table-container">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Datum</th>
                                            <th>Zeit</th>
                                            <th>Kunde</th>
                                            <th>Typ</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($appointmentData['items'], 0, 5) as $apt): ?>
                                            <?php 
                                            $typeLabels = [
                                                'probefahrt' => 'Probefahrt',
                                                'beratung' => 'Beratung',
                                                'besichtigung' => 'Besichtigung',
                                                'finanzierung' => 'Finanzierung'
                                            ];
                                            $status = $apt['status'] ?? 'confirmed';
                                            $statusClass = $status === 'cancelled' ? 'cancelled' : 'confirmed';
                                            ?>
                                            <tr>
                                                <td><?= date('d.m.Y', strtotime($apt['date'] ?? '')) ?></td>
                                                <td><?= htmlspecialchars($apt['time'] ?? '') ?> Uhr</td>
                                                <td>
                                                    <strong><?= htmlspecialchars($apt['name'] ?? '') ?></strong>
                                                    <span class="text-muted"><?= htmlspecialchars($apt['email'] ?? '') ?></span>
                                                </td>
                                                <td><?= $typeLabels[$apt['type'] ?? ''] ?? $apt['type'] ?? '-' ?></td>
                                                <td>
                                                    <span class="status-badge <?= $statusClass ?>">
                                                        <?= $status === 'cancelled' ? 'Storniert' : 'Bestätigt' ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Blocked Slots -->
                <div class="card">
                    <div class="card-header">
                        <h2>Blockierte Zeitslots</h2>
                        <button type="button" class="btn btn-sm btn-primary" onclick="openBlockModal()">
                            + Slot sperren
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if (empty($blockedSlots)): ?>
                            <div class="empty-state small">
                                <p>Keine blockierten Zeitslots</p>
                            </div>
                        <?php else: ?>
                            <div class="blocked-slots-list">
                                <?php foreach ($blockedSlots as $slot): ?>
                                    <div class="blocked-slot-item">
                                        <div class="slot-info">
                                            <strong><?= date('d.m.Y', strtotime($slot['date'] ?? '')) ?></strong>
                                            <span><?= htmlspecialchars($slot['time'] ?? '') ?> Uhr (<?= $slot['duration'] ?? 60 ?> Min.)</span>
                                            <?php if (!empty($slot['reason'])): ?>
                                                <span class="slot-reason"><?= htmlspecialchars($slot['reason']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <button type="button" 
                                                class="btn btn-icon btn-danger" 
                                                onclick="unblockSlot('<?= htmlspecialchars($slot['id'] ?? '') ?>')"
                                                title="Blockierung aufheben">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <line x1="18" y1="6" x2="6" y2="18"/>
                                                <line x1="6" y1="6" x2="18" y2="18"/>
                                            </svg>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Recent Contacts -->
                <div class="card">
                    <div class="card-header">
                        <h2>Letzte Anfragen</h2>
                        <a href="/admin/contacts.php" class="card-link">Alle anzeigen →</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($contactData['items'])): ?>
                            <div class="empty-state">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                    <polyline points="22,6 12,13 2,6"/>
                                </svg>
                                <p>Keine Anfragen vorhanden</p>
                            </div>
                        <?php else: ?>
                            <div class="contact-list">
                                <?php foreach (array_slice($contactData['items'], 0, 5) as $contact): ?>
                                    <div class="contact-item <?= empty($contact['read']) ? 'unread' : '' ?>">
                                        <div class="contact-avatar">
                                            <?= strtoupper(substr($contact['name'] ?? 'A', 0, 1)) ?>
                                        </div>
                                        <div class="contact-info">
                                            <strong><?= htmlspecialchars($contact['name'] ?? '') ?></strong>
                                            <span class="contact-subject"><?= htmlspecialchars($contact['subject'] ?? 'Allgemeine Anfrage') ?></span>
                                            <span class="contact-date"><?= date('d.m.Y H:i', strtotime($contact['timestamp'] ?? $contact['created_at'] ?? 'now')) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- System Info -->
                <div class="card">
                    <div class="card-header">
                        <h2>System</h2>
                    </div>
                    <div class="card-body">
                        <div class="system-info-list">
                            <div class="info-row">
                                <span class="info-label">PHP Version</span>
                                <span class="info-value"><?= $systemInfo['php_version'] ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Cache-Größe</span>
                                <span class="info-value"><?= admin_format_bytes($systemInfo['cache_size']) ?></span>
                            </div>
	                            <div class="info-row">
	                                <span class="info-label">Fahrzeug-Sync</span>
	                                <span class="info-value">
	                                    <?php
	                                    $lastSuccess = $inventorySync['last_success_at'] ?? null;
	                                    $lastError = $inventorySync['last_error'] ?? null;
	                                    $lastErrorCode = $inventorySync['last_error_code'] ?? null;
	                                    $lastRun = $inventorySync['last_run_at'] ?? null;
	                                    $backoffUntilTs = $inventorySync['backoff_until_ts'] ?? ($inventorySync['retry_after_ts'] ?? null);
	                                    $renderTs = function ($iso) {
	                                        if (!$iso) return '—';
	                                        $ts = strtotime((string)$iso);
	                                        return $ts ? date('d.m.Y H:i:s', $ts) : htmlspecialchars((string)$iso, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	                                    };
	                                    echo 'Letzter Lauf: ' . $renderTs($lastRun);
	                                    if ($lastSuccess) {
	                                        echo ' · Erfolg: ' . $renderTs($lastSuccess);
	                                    }
	                                    if (is_numeric($backoffUntilTs) && (int)$backoffUntilTs > time()) {
	                                        echo ' · Backoff bis: ' . date('d.m.Y H:i:s', (int)$backoffUntilTs);
	                                    }
	                                    if ($lastError) {
	                                        $code = (is_numeric($lastErrorCode) && (int)$lastErrorCode > 0) ? (' (' . (int)$lastErrorCode . ')') : '';
	                                        echo ' · Fehler' . $code . ': ' . htmlspecialchars((string)$lastError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	                                    }
	                                    ?>
	                                </span>
	                            </div>
                            <div class="info-row">
                                <span class="info-label">Sync Werte</span>
                                <span class="info-value">
                                    <?php
                                    $parts = [];
                                    foreach (['fetched' => 'fetched', 'output' => 'output', 'added' => 'added', 'missing' => 'missing', 'marked_inactive' => 'inactive', 'duration_ms' => 'ms'] as $key => $label) {
                                        $val = $inventorySync[$key] ?? null;
                                        if ($val === null) continue;
                                        $parts[] = $label . '=' . (int)$val;
                                    }
                                    echo $parts ? htmlspecialchars(implode(' · ', $parts), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '—';
                                    ?>
                                </span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Speicherplatz frei</span>
                                <span class="info-value"><?= admin_format_bytes($systemInfo['disk_free']) ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Memory Limit</span>
                                <span class="info-value"><?= $systemInfo['memory_limit'] ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Block Slot Modal -->
    <div id="blockModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Zeitslot sperren</h3>
                <button type="button" class="modal-close" onclick="closeBlockModal()">&times;</button>
            </div>
            <form id="blockForm" onsubmit="blockSlot(event)">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="blockDate">Datum</label>
                        <input type="date" id="blockDate" name="date" required min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="blockTime">Uhrzeit</label>
                            <input type="time" id="blockTime" name="time" required>
                        </div>
                        <div class="form-group">
                            <label for="blockDuration">Dauer (Min.)</label>
                            <select id="blockDuration" name="duration">
                                <option value="30">30 Minuten</option>
                                <option value="60" selected>1 Stunde</option>
                                <option value="120">2 Stunden</option>
                                <option value="240">4 Stunden</option>
                                <option value="480">Ganzer Tag</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="blockReason">Grund (optional)</label>
                        <input type="text" id="blockReason" name="reason" placeholder="z.B. Betriebsausflug">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeBlockModal()">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Slot sperren</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Toast Notifications -->
    <div id="toastContainer"></div>
    
    <script>
        const csrfToken = '<?= $csrfToken ?>';
        
        // Toast notifications
        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <span class="toast-icon">${type === 'success' ? '✓' : type === 'error' ? '✕' : 'ℹ'}</span>
                <span class="toast-message">${message}</span>
            `;
            container.appendChild(toast);
            
            setTimeout(() => toast.classList.add('show'), 10);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }
        
        // Clear cache
        async function clearCache() {
            if (!confirm('Cache wirklich leeren?')) return;
            
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'clear_cache', csrf_token: csrfToken })
                });
                const data = await res.json();
                
                if (data.success) {
                    showToast(`Cache geleert (${data.cleared} Dateien)`);
                } else {
                    showToast(data.error || 'Fehler beim Leeren', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }
        
        // Refresh vehicles
        async function refreshVehicles() {
            if (!confirm('Fahrzeugdaten jetzt aktualisieren?')) return;
            
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'refresh_vehicles', csrf_token: csrfToken })
                });
                const data = await res.json();
                
                if (data.success) {
                    showToast(data.message || 'Aktualisierung gestartet');
                } else {
                    showToast(data.error || 'Fehler', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }
        
        // Block slot modal
        function openBlockModal() {
            document.getElementById('blockModal').classList.add('show');
        }
        
        function closeBlockModal() {
            document.getElementById('blockModal').classList.remove('show');
            document.getElementById('blockForm').reset();
        }
        
        async function blockSlot(e) {
            e.preventDefault();
            
            const form = e.target;
            const formData = new FormData(form);
            
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'block_slot',
                        csrf_token: csrfToken,
                        date: formData.get('date'),
                        time: formData.get('time'),
                        duration: parseInt(formData.get('duration')),
                        reason: formData.get('reason')
                    })
                });
                const data = await res.json();
                
                if (data.success) {
                    showToast('Zeitslot wurde blockiert');
                    closeBlockModal();
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.error || 'Fehler', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }
        
        async function unblockSlot(id) {
            if (!confirm('Blockierung aufheben?')) return;
            
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'unblock_slot', csrf_token: csrfToken, id: id })
                });
                const data = await res.json();
                
                if (data.success) {
                    showToast('Blockierung aufgehoben');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.error || 'Fehler', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }
        
        // Close modal on escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeBlockModal();
        });
        
        // Close modal on outside click
        document.getElementById('blockModal').addEventListener('click', (e) => {
            if (e.target.classList.contains('modal')) closeBlockModal();
        });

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
    </script>
</body>
</html>
