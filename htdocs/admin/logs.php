<?php
/**
 * Admin - Logs Viewer
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';

admin_security_headers();
admin_require_auth();

$storage = admin_storage_path();
$logDirs = [
    $storage . '/logs' => true,
    $storage => false,
    dirname(__DIR__, 2) . '/logs' => true,
];

$logs = [];
foreach ($logDirs as $dir => $isDirGlob) {
    if (!is_dir($dir)) {
        continue;
    }
    $files = glob($dir . '/*.log');
    foreach ($files as $path) {
        $key = basename($path);
        // If duplicate names, prefix with folder
        if (isset($logs[$key])) {
            $key = basename($dir) . '/' . $key;
        }
        $logs[$key] = [
            'path' => $path,
            'size' => filesize($path) ?: 0,
            'mtime' => filemtime($path) ?: time(),
        ];
    }
}

$selected = $_GET['file'] ?? array_key_first($logs);
if (!isset($logs[$selected])) {
    $selected = array_key_first($logs);
}

$content = 'Keine Logdatei gefunden.';
$meta = null;
function human_time_prefix(string $prefix): string {
    // convert ISO timestamps like [2025-09-16T23:10:58+02:00] to [16.09.2025 23:10:58]
    if (preg_match('/\\[(\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:[+-]\\d{2}:\\d{2})?)\\]/', $prefix, $m)) {
        try {
            $dt = new DateTime($m[1]);
            $nice = '[' . $dt->format('d.m.Y H:i:s') . ']';
            return str_replace($m[0], $nice, $prefix);
        } catch (Exception $e) {
            return $prefix;
        }
    }
    return $prefix;
}

function format_log_lines(array $lines): string {
    $out = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;

        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $out[] = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            continue;
        }

        $bracePos = strpos($line, '{');
        if ($bracePos !== false) {
            $prefix = trim(substr($line, 0, $bracePos));
            $jsonPart = substr($line, $bracePos);
            $decoded = json_decode($jsonPart, true);
            if (is_array($decoded)) {
                $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $out[] = human_time_prefix($prefix) . "\n" . $pretty;
                continue;
            }
        }

        // Fallback: raw line
        $out[] = $line;
    }

    return implode("\n\n", $out);
}

if ($selected && isset($logs[$selected])) {
    $meta = $logs[$selected];
    $lines = @file($meta['path'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $lines = array_slice($lines, -300); // letzte 300 Zeilen
    $content = format_log_lines($lines);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Logs | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .log-container {
            background:#0f172a;
            color:#e2e8f0;
            border-radius: var(--radius);
            padding:1rem;
            min-height:320px;
            max-height:70vh;
            overflow:auto;
            font-family: "SFMono-Regular", ui-monospace, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            white-space: pre-wrap;
            word-break: break-word;
            border:1px solid rgba(226,232,240,0.08);
        }
        .log-header { display:flex; flex-wrap:wrap; gap:1rem; align-items:center; justify-content:space-between; margin-bottom:1rem; }
        .log-meta { font-size:0.875rem; color:#94a3b8; }
        .log-select { min-width:240px; }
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
                <h1>Logs</h1>
                <p class="subtitle">Backend-Aktivität, API, SMTP & Cron-Ausgaben</p>
            </div>
        </header>

        <div class="card">
            <div class="card-body">
                <form method="get" class="log-header">
                    <label>
                        <span style="display:block; font-size:0.875rem; color:#475569;">Logdatei wählen</span>
                        <select name="file" class="input log-select" onchange="this.form.submit()">
                            <?php foreach ($logs as $name => $info): ?>
                                <option value="<?= htmlspecialchars($name) ?>" <?= $name === $selected ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if ($meta): ?>
                    <div class="log-meta">
                        Größe: <?= admin_format_bytes($meta['size']) ?> · Zuletzt geändert: <?= date('d.m.Y H:i', $meta['mtime']) ?>
                    </div>
                    <?php endif; ?>
                </form>

                <div class="log-container"><?= htmlspecialchars($content) ?></div>
            </div>
        </div>
    </main>
</div>
<script>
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
