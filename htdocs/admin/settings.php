<?php
/**
 * Admin - Settings
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';
require_once dirname(__DIR__) . '/lib/utils.php';

admin_security_headers();
admin_require_auth();

$csrfToken = admin_csrf_token();
$systemInfo = admin_get_system_info();
$activityLog = admin_get_activity_log(20);

$message = '';
$messageType = '';

function mask_secret(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return 'nicht gesetzt';
    }
    $tail = strlen($value) > 4 ? substr($value, -4) : $value;
    return '****' . $tail;
}

function update_env_value(string $file, string $key, string $value, string &$error = ''): bool
{
    $lines = [];
    if (is_file($file)) {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            $error = 'Konfigurationsdatei konnte nicht gelesen werden.';
            return false;
        }
    }

    $found = false;
    foreach ($lines as $idx => $line) {
        $trim = ltrim($line);
        if ($trim === '' || $trim[0] === '#' || $trim[0] === ';') {
            continue;
        }
        if (preg_match('/^\s*' . preg_quote($key, '/') . '\s*=/', $line)) {
            $lines[$idx] = $key . '=' . $value;
            $found = true;
        }
    }

    if (!$found) {
        $lines[] = $key . '=' . $value;
    }

    $content = implode("\n", $lines);
    if ($content !== '' && !str_ends_with($content, "\n")) {
        $content .= "\n";
    }

    if (!write_file_atomic($file, $content)) {
        $error = 'Konfigurationsdatei konnte nicht gespeichert werden.';
        return false;
    }
    return true;
}

$currentOpenAiKey = (string)(cfg()['OPENAI_API_KEY'] ?? '');

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!admin_verify_csrf($_POST['csrf_token'] ?? '')) {
        $message = 'Ungültiger Sicherheitstoken. Bitte laden Sie die Seite neu.';
        $messageType = 'error';
    } elseif ($_POST['action'] === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        $config = admin_get_config();
        $currentHash = $config['admin']['password_hash'] ?? '';
        
        if (!password_verify($currentPassword, $currentHash)) {
            $message = 'Aktuelles Passwort ist falsch.';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 8) {
            $message = 'Das neue Passwort muss mindestens 8 Zeichen lang sein.';
            $messageType = 'error';
        } elseif ($newPassword !== $confirmPassword) {
            $message = 'Die neuen Passwörter stimmen nicht überein.';
            $messageType = 'error';
        } else {
            // Update password in config
            $configFile = dirname(__DIR__, 2) . '/config/admin.json';
            $config['admin']['password_hash'] = admin_hash_password($newPassword);
            file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            
            admin_log('password_changed');
            
            $message = 'Passwort wurde erfolgreich geändert.';
            $messageType = 'success';
        }
    } elseif ($_POST['action'] === 'update_openai_key') {
        $newKey = trim((string)($_POST['openai_api_key'] ?? ''));
        if ($newKey === '') {
            $message = 'Bitte einen gültigen OpenAI API Key eingeben.';
            $messageType = 'error';
        } else {
            $envFile = dirname(__DIR__, 2) . '/.env';
            $error = '';
            if (update_env_value($envFile, 'OPENAI_API_KEY', $newKey, $error)) {
                $currentOpenAiKey = $newKey;
                admin_log('openai_key_changed');
                $message = 'OpenAI API Key wurde erfolgreich gespeichert.';
                $messageType = 'success';
            } else {
                $message = $error ?: 'OpenAI API Key konnte nicht gespeichert werden.';
                $messageType = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Einstellungen | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }
        
        @media (max-width: 1200px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .form-actions {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--gray-200);
        }
        
        .alert {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem;
            border-radius: var(--radius-sm);
            margin-bottom: 1.5rem;
        }
        
        .alert.success {
            background: var(--success-light);
            color: #065f46;
        }
        
        .alert.error {
            background: var(--danger-light);
            color: #b91c1c;
        }
        
        .activity-list {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .activity-item {
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--gray-100);
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 0.875rem;
        }
        
        .activity-icon img {
            width: 16px;
            height: 16px;
            display: block;
        }
        
        .activity-icon-img {
            width: 16px;
            height: 16px;
            display: block;
        }
        
        .activity-icon.login { background: var(--success-light); }
        .activity-icon.logout { background: var(--gray-200); }
        .activity-icon.action { background: var(--info-light); }
        .activity-icon.warning { background: var(--warning-light); }
        
        .activity-content {
            flex: 1;
            min-width: 0;
        }
        
        .activity-action {
            font-size: 0.875rem;
            color: var(--gray-800);
        }
        
        .activity-meta {
            font-size: 0.75rem;
            color: var(--gray-500);
            margin-top: 0.125rem;
        }
        
        .password-strength {
            height: 4px;
            background: var(--gray-200);
            border-radius: 2px;
            margin-top: 0.5rem;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s, background 0.3s;
        }
        
        .strength-weak { background: var(--danger); width: 33%; }
        .strength-medium { background: var(--warning); width: 66%; }
        .strength-strong { background: var(--success); width: 100%; }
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
                <a href="/admin/settings.php" class="nav-item active">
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
                    <h1>Einstellungen</h1>
                    <p class="subtitle">Systemkonfiguration und Sicherheit</p>
                </div>
            </header>

            <?php if ($message): ?>
                <div class="alert <?= $messageType ?>">
                    <?= $messageType === 'success' ? '✓' : '⚠' ?>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="settings-grid">
                <!-- Password Change -->
                <div class="card">
                    <div class="card-header">
                        <h2>Passwort ändern</h2>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="change_password">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                            
                            <div class="form-group">
                                <label for="current_password">Aktuelles Passwort</label>
                                <input type="password" 
                                       id="current_password" 
                                       name="current_password" 
                                       required
                                       autocomplete="current-password">
                            </div>
                            
                            <div class="form-group">
                                <label for="new_password">Neues Passwort</label>
                                <input type="password" 
                                       id="new_password" 
                                       name="new_password" 
                                       required
                                       minlength="8"
                                       autocomplete="new-password"
                                       oninput="checkPasswordStrength(this.value)">
                                <div class="password-strength">
                                    <div class="password-strength-bar" id="strengthBar"></div>
                                </div>
                                <small style="color: var(--gray-500); font-size: 0.75rem;">Mindestens 8 Zeichen</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password">Passwort bestätigen</label>
                                <input type="password" 
                                       id="confirm_password" 
                                       name="confirm_password" 
                                       required
                                       autocomplete="new-password">
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Passwort ändern</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- System Info -->
                <div class="card">
                    <div class="card-header">
                        <h2>Systeminformationen</h2>
                    </div>
                    <div class="card-body">
                        <div class="system-info-list">
                            <div class="info-row">
                                <span class="info-label">PHP Version</span>
                                <span class="info-value"><?= $systemInfo['php_version'] ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Server</span>
                                <span class="info-value"><?= htmlspecialchars($systemInfo['server_software']) ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Cache-Größe</span>
                                <span class="info-value"><?= admin_format_bytes($systemInfo['cache_size']) ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Speicherplatz frei</span>
                                <span class="info-value"><?= admin_format_bytes($systemInfo['disk_free']) ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Memory Limit</span>
                                <span class="info-value"><?= $systemInfo['memory_limit'] ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Max Upload</span>
                                <span class="info-value"><?= $systemInfo['upload_max_filesize'] ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Angemeldet seit</span>
                                <span class="info-value"><?= date('d.m.Y H:i', $_SESSION['admin_login_time'] ?? time()) ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- OpenAI API -->
                <div class="card" style="grid-column: span 2;">
                    <div class="card-header">
                        <h2>OpenAI API</h2>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="update_openai_key">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                            <div class="form-group">
                                <label for="openai_api_key">OpenAI API Key</label>
                                <input type="password"
                                       id="openai_api_key"
                                       name="openai_api_key"
                                       placeholder="sk-..."
                                       autocomplete="off"
                                       required>
                                <small style="color: var(--gray-500); font-size: 0.75rem;">
                                    Aktuell: <?= htmlspecialchars(mask_secret($currentOpenAiKey)) ?> · Speicherung in `.env`
                                </small>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">API Key speichern</button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Activity Log -->
                <div class="card" style="grid-column: span 2;">
                    <div class="card-header">
                        <h2>Aktivitätsprotokoll</h2>
                    </div>
                    <div class="card-body">
                        <?php if (empty($activityLog)): ?>
                            <div class="empty-state small">
                                <p>Keine Aktivitäten protokolliert</p>
                            </div>
                        <?php else: ?>
                            <div class="activity-list">
                                <?php 
                                $actionLabels = [
                                    'login_success' => ['🔓', 'Anmeldung erfolgreich', 'login'],
                                    'login_failed' => ['⚠️', 'Fehlgeschlagene Anmeldung', 'warning'],
                                    'logout' => ['🔒', 'Abmeldung', 'logout'],
                                    'password_changed' => ['🔑', 'Passwort geändert', 'action'],
                                    'openai_key_changed' => ['🤖', 'OpenAI API Key geändert', 'action'],
                                    'cache_cleared' => ['🗑️', 'Cache geleert', 'action'],
                                    'vehicle_refresh_requested' => ['<img src=\"/assets/auto.png\" alt=\"\" class=\"activity-icon-img\">', 'Fahrzeug-Aktualisierung angefordert', 'action'],
                                    'slot_blocked' => ['📅', 'Zeitslot blockiert', 'action'],
                                    'slot_unblocked' => ['📅', 'Blockierung aufgehoben', 'action'],
                                    'appointment_cancelled' => ['❌', 'Termin storniert', 'action'],
                                    'contact_marked_read' => ['✉️', 'Anfrage als gelesen markiert', 'action']
                                ];
                                
                                foreach ($activityLog as $entry):
                                    $action = $entry['action'] ?? 'unknown';
                                    $label = $actionLabels[$action] ?? ['❓', $action, 'action'];
                                    $timestamp = $entry['timestamp'] ?? '';
                                    $user = $entry['user'] ?? 'System';
                                    $ip = $entry['data']['ip'] ?? $entry['ip'] ?? '';
                                ?>
                                    <div class="activity-item">
                                        <div class="activity-icon <?= $label[2] ?>">
                                            <?= $label[0] ?>
                                        </div>
                                        <div class="activity-content">
                                            <div class="activity-action"><?= htmlspecialchars($label[1]) ?></div>
                                            <div class="activity-meta">
                                                <?= $timestamp ? date('d.m.Y H:i', strtotime($timestamp)) : '-' ?>
                                                · <?= htmlspecialchars($user) ?>
                                                <?php if ($ip): ?>
                                                    · <?= htmlspecialchars($ip) ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        function checkPasswordStrength(password) {
            const bar = document.getElementById('strengthBar');
            let strength = 0;
            
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
            if (/\d/.test(password)) strength++;
            if (/[^a-zA-Z0-9]/.test(password)) strength++;
            
            bar.className = 'password-strength-bar';
            
            if (strength <= 2) {
                bar.classList.add('strength-weak');
            } else if (strength <= 3) {
                bar.classList.add('strength-medium');
            } else {
                bar.classList.add('strength-strong');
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
