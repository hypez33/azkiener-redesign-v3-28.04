<?php
/**
 * Admin - Contact Submissions
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';

admin_security_headers();
admin_require_auth();

$contactData = admin_get_contact_submissions(100);
$csrfToken = admin_csrf_token();
$dbOk = db_available() && db();
$readOnly = !empty($contactData['readonly']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Kontaktanfragen | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .contact-card {
            background: #fff;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 1rem;
            overflow: hidden;
            transition: box-shadow 0.15s;
        }
        
        .contact-card:hover {
            box-shadow: var(--shadow-md);
        }
        
        .contact-card.unread {
            border-left: 4px solid var(--primary);
        }
        
        .contact-card-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            padding: 1rem 1.5rem;
            background: var(--gray-50);
            border-bottom: 1px solid var(--gray-200);
        }
        
        .contact-sender {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .sender-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary-light);
            color: var(--primary);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1rem;
        }
        
        .sender-info h3 {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-900);
            margin: 0;
        }
        
        .sender-info p {
            font-size: 0.8125rem;
            color: var(--gray-500);
            margin: 0.125rem 0 0;
        }
        
        .contact-meta {
            text-align: right;
        }
        
        .contact-date {
            font-size: 0.8125rem;
            color: var(--gray-500);
        }
        
        .contact-card-body {
            padding: 1.5rem;
        }
        
        .contact-subject {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--primary);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .contact-message {
            font-size: 0.9375rem;
            color: var(--gray-700);
            line-height: 1.6;
            white-space: pre-wrap;
        }
        
        .contact-card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--gray-100);
            background: var(--gray-50);
        }
        
        .contact-details {
            display: flex;
            gap: 1.5rem;
            font-size: 0.8125rem;
        }
        
        .contact-detail {
            display: flex;
            align-items: center;
            gap: 0.375rem;
            color: var(--gray-600);
        }
        
        .contact-detail svg {
            width: 14px;
            height: 14px;
            color: var(--gray-400);
        }
        
        .contact-detail a {
            color: var(--primary);
            text-decoration: none;
        }
        
        .contact-detail a:hover {
            text-decoration: underline;
        }
        
        .unread-badge {
            display: inline-block;
            font-size: 0.625rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 0.25rem 0.5rem;
            background: var(--primary);
            color: #fff;
            border-radius: 4px;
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
                <a href="/admin/" class="nav-item">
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
                </a>
                <a href="/admin/contacts.php" class="nav-item active">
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
        <main class="main-content">
            <header class="content-header">
                <div>
                    <h1>Kontaktanfragen</h1>
                    <p class="subtitle">
                        <?= $contactData['total'] ?> Anfragen insgesamt
                        <?php if ($contactData['unread'] > 0): ?>
                            · <span style="color: var(--primary);"><?= $contactData['unread'] ?> ungelesen</span>
                        <?php endif; ?>
                    </p>
                </div>
            </header>

            <?php if ($readOnly): ?>
                <div class="card" style="margin-bottom:1.5rem;border-left:4px solid var(--danger);background:var(--danger-light);">
                    <div class="card-body" style="font-weight:600;color:var(--danger);">
                        Datenbank nicht verfügbar – Kontakte sind nur lesbar. Aktionen sind deaktiviert.
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (empty($contactData['items'])): ?>
                <div class="card">
                    <div class="card-body">
                        <div class="empty-state">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                <polyline points="22,6 12,13 2,6"/>
                            </svg>
                            <p>Keine Kontaktanfragen vorhanden</p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php 
                $subjectLabels = [
                    'anfrage' => 'Allgemeine Anfrage',
                    'fahrzeug' => 'Frage zu einem Fahrzeug',
                    'finanzierung' => 'Finanzierungsanfrage',
                    'ankauf' => 'Fahrzeug verkaufen',
                    'sonstiges' => 'Sonstiges'
                ];
                
                foreach ($contactData['items'] as $contact): 
                    $isUnread = empty($contact['read']);
                    $name = $contact['name'] ?? 'Unbekannt';
                    $email = $contact['email'] ?? '';
                    $phone = $contact['phone'] ?? '';
                    $subject = $contact['subject'] ?? 'anfrage';
                    $message = $contact['message'] ?? '';
                    $timestamp = $contact['timestamp'] ?? $contact['created_at'] ?? 'now';
                    $dbId = $contact['id'] ?? '';
                    $idType = $dbId !== '' ? 'db' : 'legacy';
                    $identifier = $dbId !== '' ? (string)$dbId : '';
                ?>
                    <div class="contact-card <?= $isUnread ? 'unread' : '' ?>"
                         data-id="<?= htmlspecialchars($identifier) ?>"
                         data-id-type="<?= htmlspecialchars($idType) ?>">
                        <div class="contact-card-header">
                            <div class="contact-sender">
                                <div class="sender-avatar">
                                    <?= strtoupper(substr($name, 0, 1)) ?>
                                </div>
                                <div class="sender-info">
                                    <h3><?= htmlspecialchars($name) ?></h3>
                                    <p><?= htmlspecialchars($email) ?></p>
                                </div>
                            </div>
                            <div class="contact-meta">
                                <?php if ($isUnread): ?>
                                    <span class="unread-badge">Neu</span>
                                <?php endif; ?>
                                <div class="contact-date"><?= date('d.m.Y H:i', strtotime($timestamp)) ?></div>
                            </div>
                        </div>
                        
                        <div class="contact-card-body">
                            <div class="contact-subject">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                                    <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                                </svg>
                                <?= htmlspecialchars($subjectLabels[$subject] ?? $subject) ?>
                            </div>
                            <div class="contact-message"><?= nl2br(htmlspecialchars($message)) ?></div>
                        </div>
                        
                        <div class="contact-card-footer">
                            <div class="contact-details">
                                <span class="contact-detail">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                        <polyline points="22,6 12,13 2,6"/>
                                    </svg>
                                    <a href="mailto:<?= htmlspecialchars($email) ?>"><?= htmlspecialchars($email) ?></a>
                                </span>
                                <?php if ($phone): ?>
                                    <span class="contact-detail">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                        </svg>
                                        <a href="tel:<?= htmlspecialchars($phone) ?>"><?= htmlspecialchars($phone) ?></a>
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <div style="display: flex; gap: 0.5rem;">
                                <?php if ($isUnread && !$readOnly && $dbId !== ''): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline"
                                            onclick="markAsRead('<?= htmlspecialchars($identifier) ?>', '<?= htmlspecialchars($idType) ?>', this)">
                                        Als gelesen markieren
                                    </button>
                                <?php endif; ?>
                                <?php if (!$readOnly && $dbId !== ''): ?>
                                    <button type="button"
                                            class="btn btn-sm"
                                            style="background-color: #dc2626; color: white; border-color: #dc2626;"
                                            data-id="<?= htmlspecialchars($identifier) ?>"
                                            data-id-type="<?= htmlspecialchars($idType) ?>"
                                            onclick="deleteContact(this)">
                                        Löschen
                                    </button>
                                <?php endif; ?>
                                <a href="mailto:<?= htmlspecialchars($email) ?>?subject=Re: <?= urlencode($subjectLabels[$subject] ?? 'Ihre Anfrage') ?>"
                                   class="btn btn-sm btn-primary">
                                    Antworten
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </main>
    </div>
    
    <div id="toastContainer"></div>
    
    <script>
        const csrfToken = '<?= $csrfToken ?>';
        const contactsReadOnly = <?= $readOnly ? 'true' : 'false' ?>;
        
        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <span class="toast-icon">${type === 'success' ? '✓' : '✕'}</span>
                <span class="toast-message">${message}</span>
            `;
            container.appendChild(toast);
            setTimeout(() => toast.classList.add('show'), 10);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }
        
        async function markAsRead(identifier, idType, btn) {
            if (contactsReadOnly) {
                showToast('Nur Lesen: Datenbank nicht verfügbar', 'error');
                return;
            }
            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'mark_contact_read',
                        csrf_token: csrfToken,
                        file: idType === 'file' ? identifier : '',
                        id: identifier,
                        id_type: idType
                    })
                });
                const data = await res.json();

                if (data.success) {
                    const card = btn.closest('.contact-card');
                    card.classList.remove('unread');
                    const badge = card.querySelector('.unread-badge');
                    if (badge) badge.remove();
                    btn.remove();
                    showToast('Als gelesen markiert');
                } else {
                    showToast(data.error || 'Fehler', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
            }
        }

        async function deleteContact(targetOrFile, maybeLogId, maybeBtn) {
            if (contactsReadOnly) {
                showToast('Nur Lesen: Datenbank nicht verfügbar', 'error');
                return;
            }
            if (!confirm('Möchten Sie diese Kontaktanfrage wirklich archivieren? Sie wird dann aus dieser Ansicht entfernt.')) {
                return;
            }

            let btn;
            let identifier = '';
            let idType = '';

            if (targetOrFile instanceof HTMLElement) {
                btn = targetOrFile;
            } else {
                btn = maybeBtn;
            }

            const card = btn?.closest('.contact-card');
            identifier = btn?.dataset.id || card?.dataset.id || '';
            idType = btn?.dataset.idType || card?.dataset.idType || '';

            if (!identifier) {
                showToast('Keine Kennung gefunden. Bitte Seite neu laden.', 'error');
                return;
            }

            const payload = {
                action: 'delete_contact',
                csrf_token: csrfToken
            };
            if (identifier) payload.id = identifier;
            if (idType) payload.id_type = idType;

            try {
                const res = await fetch('/admin/api/actions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (data.success) {
                    if (card) {
                        card.style.opacity = '0';
                        card.style.transform = 'translateX(-20px)';
                        card.style.transition = 'all 0.3s ease';
                        setTimeout(() => card.remove(), 300);
                    }
                    showToast(data.message || 'Anfrage archiviert');
                } else {
                    showToast(data.error || 'Fehler beim Archivieren', 'error');
                }
            } catch (e) {
                showToast('Netzwerkfehler', 'error');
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
    </script>
</body>
</html>
