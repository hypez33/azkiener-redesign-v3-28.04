<?php
/**
 * Admin - Appointments Management
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';

admin_security_headers();
admin_require_auth();

// Check if appointment system is enabled
require_once dirname(__DIR__) . '/lib/appointment_utils.php';
$appointmentEnabled = appt_is_enabled();

$appointmentData = admin_get_appointments(100);
$blockedSlots = admin_get_blocked_slots();
$csrfToken = admin_csrf_token();

// Filter by status
$filter = $_GET['filter'] ?? 'all';
$filteredItems = $appointmentData['items'];

if ($filter === 'upcoming') {
    $today = date('Y-m-d');
    $filteredItems = array_filter($filteredItems, fn($a) => ($a['date'] ?? '') >= $today && ($a['status'] ?? '') !== 'cancelled');
} elseif ($filter === 'past') {
    $today = date('Y-m-d');
    $filteredItems = array_filter($filteredItems, fn($a) => ($a['date'] ?? '') < $today);
} elseif ($filter === 'cancelled') {
    $filteredItems = array_filter($filteredItems, fn($a) => ($a['status'] ?? '') === 'cancelled');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Termine | Admin - Autozentrum Kiener</title>
    <?php if (!$appointmentEnabled): ?>
    <style>
        .system-disabled-notice {
            background: #fef2f2;
            border: 2px solid #fca5a5;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        .system-disabled-notice h3 {
            color: #dc2626;
            margin: 0 0 0.5rem 0;
            font-size: 1.125rem;
            font-weight: 600;
        }
        .appointment-management {
            opacity: 0.5;
            pointer-events: none;
        }
    </style>
    <?php endif; ?>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--gray-600);
            background: #fff;
            border: 1px solid var(--gray-300);
            border-radius: var(--radius-sm);
            text-decoration: none;
            transition: all 0.15s;
        }
        
        .filter-tab:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .filter-tab.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
        
        .appointment-card {
            background: #fff;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 1rem;
            overflow: hidden;
        }
        
        .appointment-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 1.5rem;
            background: var(--gray-50);
            border-bottom: 1px solid var(--gray-200);
        }
        
        .appointment-date {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-900);
        }
        
        .appointment-id {
            font-size: 0.75rem;
            color: var(--gray-500);
            font-family: monospace;
        }
        
        .appointment-body {
            padding: 1.5rem;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }
        
        @media (max-width: 768px) {
            .appointment-body {
                grid-template-columns: 1fr;
            }
        }
        
        .appointment-info h4 {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-500);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.5rem;
        }
        
        .appointment-info p {
            font-size: 0.9375rem;
            color: var(--gray-800);
            margin: 0.25rem 0;
        }
        
        .appointment-info a {
            color: var(--primary);
            text-decoration: none;
        }
        
        .appointment-info a:hover {
            text-decoration: underline;
        }
        
        .appointment-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--gray-100);
            background: var(--gray-50);
        }
        
        .appointment-type {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .type-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
        }
        
        .type-probefahrt .type-dot { background: #ed804d; }
        .type-beratung .type-dot { background: #3b82f6; }
        .type-besichtigung .type-dot { background: #10b981; }
        .type-finanzierung .type-dot { background: #8b5cf6; }
        
        .appointment-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .cancelled-overlay {
            position: relative;
        }
        
        .cancelled-overlay::after {
            content: 'STORNIERT';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-15deg);
            font-size: 2rem;
            font-weight: 700;
            color: rgba(239, 68, 68, 0.15);
            pointer-events: none;
        }
        
        .cancelled .appointment-body {
            opacity: 0.5;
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
        <!-- Sidebar (same as index.php) -->
        <aside class="sidebar" id="adminSidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <span class="logo-icon"><img src="/assets/auto.png" alt=""></span>
                    <span class="logo-text">AZ Kiener</span>
                </div>
                <span class="badge">Admin</span>
            </div>
            
            <nav class="sidebar-nav">
                <a href="/admin/" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7"/>
                        <rect x="14" y="3" width="7" height="7"/>
                        <rect x="14" y="14" width="7" height="7"/>
                        <rect x="3" y="14" width="7" height="7"/>
                    </svg>
                    Dashboard
                </a>
                <a href="/admin/appointments.php" class="nav-item active">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    Termine
                </a>
                <a href="/admin/contacts.php" class="nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                        <polyline points="22,6 12,13 2,6"/>
                    </svg>
                    Anfragen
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
                    <div class="user-avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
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
        <main class="main-content <?= !$appointmentEnabled ? 'appointment-management' : '' ?>">
            <?php if (!$appointmentEnabled): ?>
                <div class="system-disabled-notice">
                    <h3>⚠️ Terminbuchungssystem deaktiviert</h3>
                    <p style="margin:0;">
                        Das Terminbuchungssystem ist derzeit deaktiviert.
                        Kunden können keine Termine buchen.
                        Um das System zu aktivieren, setzen Sie <code>"enabled": true</code> in
                        <code>/config/appointments.json</code>.
                    </p>
                </div>
            <?php endif; ?>
            <header class="content-header">
                <div>
                    <h1>Terminverwaltung</h1>
                    <p class="subtitle"><?= count($filteredItems) ?> Termine gefunden</p>
                </div>
                <div class="header-actions">
                    <button type="button" class="btn btn-primary" onclick="openBlockModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                            <line x1="9" y1="9" x2="15" y2="15"/>
                            <line x1="15" y1="9" x2="9" y2="15"/>
                        </svg>
                        Zeitslot sperren
                    </button>
                </div>
            </header>
            
            <!-- Filter Tabs -->
            <div class="filter-tabs">
                <a href="?filter=all" class="filter-tab <?= $filter === 'all' ? 'active' : '' ?>">
                    Alle (<?= $appointmentData['total'] ?>)
                </a>
                <a href="?filter=upcoming" class="filter-tab <?= $filter === 'upcoming' ? 'active' : '' ?>">
                    Anstehend (<?= $appointmentData['upcoming'] ?>)
                </a>
                <a href="?filter=past" class="filter-tab <?= $filter === 'past' ? 'active' : '' ?>">
                    Vergangen
                </a>
                <a href="?filter=cancelled" class="filter-tab <?= $filter === 'cancelled' ? 'active' : '' ?>">
                    Storniert
                </a>
            </div>
            
            <!-- Appointments List -->
            <?php if (empty($filteredItems)): ?>
                <div class="card">
                    <div class="card-body">
                        <div class="empty-state">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                <line x1="16" y1="2" x2="16" y2="6"/>
                                <line x1="8" y1="2" x2="8" y2="6"/>
                                <line x1="3" y1="10" x2="21" y2="10"/>
                            </svg>
                            <p>Keine Termine in dieser Kategorie</p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php 
                $typeLabels = [
                    'probefahrt' => 'Probefahrt',
                    'beratung' => 'Beratungsgespräch',
                    'besichtigung' => 'Fahrzeugbesichtigung',
                    'finanzierung' => 'Finanzierungsberatung'
                ];
                
                foreach ($filteredItems as $apt): 
                    $status = $apt['status'] ?? 'confirmed';
                    $isCancelled = $status === 'cancelled';
                    $type = $apt['type'] ?? 'beratung';
                ?>
                    <div class="appointment-card <?= $isCancelled ? 'cancelled' : '' ?>">
                        <div class="appointment-header">
                            <div>
                                <div class="appointment-date">
                                    <?= date('l, d. F Y', strtotime($apt['date'] ?? '')) ?> 
                                    um <?= htmlspecialchars($apt['time'] ?? '') ?> Uhr
                                </div>
                                <div class="appointment-id">#<?= htmlspecialchars($apt['id'] ?? '') ?></div>
                            </div>
                            <span class="status-badge <?= $isCancelled ? 'cancelled' : 'confirmed' ?>">
                                <?= $isCancelled ? 'Storniert' : 'Bestätigt' ?>
                            </span>
                        </div>
                        
                        <div class="appointment-body <?= $isCancelled ? 'cancelled-overlay' : '' ?>">
                            <div class="appointment-info">
                                <h4>Kunde</h4>
                                <p><strong><?= htmlspecialchars($apt['name'] ?? '') ?></strong></p>
                                <p><a href="mailto:<?= htmlspecialchars($apt['email'] ?? '') ?>"><?= htmlspecialchars($apt['email'] ?? '') ?></a></p>
                                <?php if (!empty($apt['phone'])): ?>
                                    <p><a href="tel:<?= htmlspecialchars($apt['phone']) ?>"><?= htmlspecialchars($apt['phone']) ?></a></p>
                                <?php endif; ?>
                            </div>
                            
                            <div class="appointment-info">
                                <h4>Details</h4>
                                <?php if (!empty($apt['vehicle_id'])): ?>
                                    <p>Fahrzeug-ID: <strong><?= htmlspecialchars($apt['vehicle_id']) ?></strong></p>
                                <?php endif; ?>
                                <?php if (!empty($apt['message'])): ?>
                                    <p style="color: var(--gray-600); font-size: 0.875rem;"><?= nl2br(htmlspecialchars($apt['message'])) ?></p>
                                <?php endif; ?>
                                <p style="font-size: 0.75rem; color: var(--gray-400); margin-top: 0.5rem;">
                                    Gebucht am <?= date('d.m.Y H:i', strtotime($apt['created_at'] ?? 'now')) ?>
                                </p>
                            </div>
                        </div>
                        
                        <div class="appointment-footer">
                            <div class="appointment-type type-<?= $type ?>">
                                <span class="type-dot"></span>
                                <?= $typeLabels[$type] ?? $type ?>
                                (<?= $apt['duration'] ?? 30 ?> Min.)
                            </div>
                            
                            <?php if (!$isCancelled): ?>
                                <div class="appointment-actions">
                                    <a href="mailto:<?= htmlspecialchars($apt['email'] ?? '') ?>?subject=Ihr Termin am <?= date('d.m.Y', strtotime($apt['date'] ?? '')) ?>" 
                                       class="btn btn-sm btn-outline">
                                        E-Mail senden
                                    </a>
                                    <button type="button" 
                                            class="btn btn-sm btn-danger" 
                                            onclick="cancelAppointment('<?= htmlspecialchars($apt['id'] ?? '') ?>')">
                                        Stornieren
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <!-- Blocked Slots Section -->
            <?php if (!empty($blockedSlots)): ?>
                <div class="card" style="margin-top: 2rem;">
                    <div class="card-header">
                        <h2>Blockierte Zeitslots</h2>
                    </div>
                    <div class="card-body">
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
                    </div>
                </div>
            <?php endif; ?>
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
                            <input type="time" id="blockTime" name="time" required value="09:00">
                        </div>
                        <div class="form-group">
                            <label for="blockDuration">Dauer</label>
                            <select id="blockDuration" name="duration">
                                <option value="30">30 Minuten</option>
                                <option value="60">1 Stunde</option>
                                <option value="120">2 Stunden</option>
                                <option value="240">4 Stunden</option>
                                <option value="540" selected>Ganzer Tag (9-18 Uhr)</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="blockReason">Grund (optional)</label>
                        <input type="text" id="blockReason" name="reason" placeholder="z.B. Betriebsausflug, Feiertag">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeBlockModal()">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">Slot sperren</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="toastContainer"></div>
    
    <script>
        const csrfToken = '<?= $csrfToken ?>';
        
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
        
        async function cancelAppointment(id) {
            if (!confirm('Termin wirklich stornieren? Der Kunde wird NICHT automatisch benachrichtigt.')) return;
            
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'cancel_appointment', csrf_token: csrfToken, id: id })
                });
                const data = await res.json();
                
                if (data.success) {
                    showToast('Termin wurde storniert');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showToast(data.error || 'Fehler', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }
        
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeBlockModal();
        });
        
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
