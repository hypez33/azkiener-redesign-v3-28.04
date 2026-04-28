<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/config.php';

admin_security_headers();
admin_require_auth();

$cfg = function_exists('cfg') ? cfg() : (require dirname(__DIR__) . '/lib/config.php');
$dbPath = (string)($cfg['DB_PATH'] ?? '');
$dbOk = db_available() && db();
$dbExists = $dbPath !== '' && is_file($dbPath);
$dbSize = $dbExists ? (int)filesize($dbPath) : 0;
$dbMtime = $dbExists ? (int)filemtime($dbPath) : 0;

$sqliteVersion = '';
if ($dbOk) {
    $row = db_one('SELECT sqlite_version() AS v');
    $sqliteVersion = $row['v'] ?? '';
}
$tableCount = 0;
if ($dbOk) {
    $row = db_one("SELECT COUNT(*) AS cnt FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
    $tableCount = isset($row['cnt']) ? (int)$row['cnt'] : 0;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Datenbank | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .db-layout {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 1.5rem;
        }
        @media (max-width: 1100px) {
            .db-layout {
                grid-template-columns: 1fr;
            }
        }
        .db-sidebar {
            padding: 1rem;
        }
        .db-search {
            width: 100%;
            padding: 0.6rem 0.75rem;
            border: 1px solid var(--gray-300);
            border-radius: 8px;
            font-size: 0.875rem;
            margin-bottom: 0.75rem;
        }
        .db-table-list {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            max-height: 70vh;
            overflow: auto;
        }
        .db-table-item {
            padding: 0.5rem 0.75rem;
            border-radius: 8px;
            cursor: pointer;
            border: 1px solid transparent;
            font-size: 0.85rem;
            color: var(--gray-700);
        }
        .db-table-item.active {
            background: var(--primary-light);
            color: var(--primary);
            border-color: var(--primary-light);
            font-weight: 600;
        }
        .db-section {
            margin-bottom: 1.5rem;
        }
        .db-meta-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem 1.5rem;
            font-size: 0.875rem;
        }
        @media (max-width: 900px) {
            .db-meta-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .db-meta-grid span {
            color: var(--gray-600);
            font-weight: 600;
        }
        .db-meta-grid strong {
            color: var(--gray-900);
            font-weight: 600;
        }
        .db-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
        }
        .db-table th, .db-table td {
            text-align: left;
            padding: 0.5rem 0.6rem;
            border-bottom: 1px solid var(--gray-200);
            vertical-align: top;
        }
        .db-table th {
            font-weight: 700;
            color: var(--gray-700);
            cursor: pointer;
        }
        .db-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            background: var(--gray-100);
            color: var(--gray-600);
            padding: 0.2rem 0.4rem;
            border-radius: 999px;
        }
        .db-alert {
            padding: 0.75rem 1rem;
            border-radius: 8px;
            background: var(--danger-light);
            color: var(--danger);
            font-weight: 600;
            margin-bottom: 1rem;
            display: none;
        }
        .db-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .db-filter {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            flex-wrap: wrap;
        }
        .db-filter select, .db-filter input, .db-filter button {
            padding: 0.45rem 0.6rem;
            border-radius: 8px;
            border: 1px solid var(--gray-300);
            font-size: 0.85rem;
        }
        .db-pagination {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            justify-content: flex-end;
            margin-top: 0.75rem;
        }
        .db-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            font-size: 0.8rem;
            background: var(--gray-50);
            padding: 0.75rem;
            border-radius: 8px;
            border: 1px solid var(--gray-200);
            white-space: pre-wrap;
            max-height: 240px;
            overflow: auto;
        }
        .db-sql-input {
            width: 100%;
            min-height: 120px;
            padding: 0.75rem;
            border-radius: 8px;
            border: 1px solid var(--gray-300);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            font-size: 0.85rem;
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
                    <h1>Datenbank</h1>
                    <p class="subtitle">Read-only SQLite Viewer (Admin)</p>
                </div>
                <div class="db-pill">Read-only</div>
            </header>

            <div class="db-alert" id="dbAlert" style="<?= $dbOk ? '' : 'display:block;' ?>">
                <?= $dbOk ? '' : 'Datenbank nicht verfügbar – Viewer ist deaktiviert.' ?>
            </div>

            <div class="db-layout">
                <div class="card db-sidebar">
                    <input class="db-search" type="search" placeholder="Tabelle suchen..." id="dbTableSearch">
                    <div class="db-table-list" id="dbTableList"></div>
                </div>

                <div>
                    <div class="card db-section">
                        <div class="card-header">
                            <h2>Übersicht</h2>
                        </div>
                        <div class="card-body">
                            <div class="db-meta-grid">
                                <div><span>DB Path</span><br><strong id="dbPath"><?= htmlspecialchars($dbPath ?: 'n/a') ?></strong></div>
                                <div><span>DB Status</span><br><strong id="dbStatus"><?= $dbOk ? 'OK' : 'nicht verfügbar' ?></strong></div>
                                <div><span>SQLite Version</span><br><strong id="dbSqliteVersion"><?= htmlspecialchars($sqliteVersion ?: 'n/a') ?></strong></div>
                                <div><span>Dateigröße</span><br><strong id="dbSize"><?= $dbSize ? number_format($dbSize) . ' B' : 'n/a' ?></strong></div>
                                <div><span>Letzte Änderung</span><br><strong id="dbMtime"><?= $dbMtime ? date('d.m.Y H:i', $dbMtime) : 'n/a' ?></strong></div>
                                <div><span>Tabellen</span><br><strong id="dbTableCount"><?= $tableCount ?></strong></div>
                            </div>
                        </div>
                    </div>

                    <div class="card db-section">
                        <div class="card-header">
                            <h2>Schema</h2>
                        </div>
                        <div class="card-body">
                            <div style="margin-bottom:1rem;">
                                <strong id="schemaTableName">Bitte Tabelle auswählen</strong>
                            </div>
                            <div class="db-code" id="schemaCreateSql">—</div>
                            <h3 style="margin-top:1.5rem;">Spalten</h3>
                            <div class="table-responsive">
                                <table class="db-table" id="schemaColumns"></table>
                            </div>
                            <h3 style="margin-top:1.5rem;">Indizes</h3>
                            <div class="table-responsive">
                                <table class="db-table" id="schemaIndexes"></table>
                            </div>
                            <h3 style="margin-top:1.5rem;">Foreign Keys</h3>
                            <div class="table-responsive">
                                <table class="db-table" id="schemaForeignKeys"></table>
                            </div>
                        </div>
                    </div>

                    <div class="card db-section">
                        <div class="card-header">
                            <h2>Daten</h2>
                        </div>
                        <div class="card-body">
                            <div class="db-actions" style="margin-bottom:0.75rem;">
                                <div><strong id="dataTableName">—</strong></div>
                                <div class="db-filter">
                                    <select id="dataFilterColumn"></select>
                                    <input type="text" id="dataFilterValue" placeholder="Filter (contains)">
                                    <button class="btn btn-outline btn-sm" id="dataFilterApply">Filter anwenden</button>
                                    <button class="btn btn-outline btn-sm" id="dataFilterClear">Reset</button>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="db-table" id="dataTable"></table>
                            </div>
                            <div class="db-pagination">
                                <button class="btn btn-outline btn-sm" id="dataPrev">Zurück</button>
                                <span id="dataPageInfo">—</span>
                                <button class="btn btn-outline btn-sm" id="dataNext">Weiter</button>
                            </div>
                        </div>
                    </div>

                    <div class="card db-section">
                        <div class="card-header">
                            <h2>SQL (read-only)</h2>
                        </div>
                        <div class="card-body">
                            <textarea class="db-sql-input" id="dbSqlInput" placeholder="SELECT * FROM contacts ORDER BY created_at DESC"></textarea>
                            <div style="margin-top:0.75rem; display:flex; align-items:center; gap:0.75rem;">
                                <button class="btn btn-primary btn-sm" id="dbSqlRun">Run</button>
                                <span id="dbSqlMeta" style="font-size:0.8rem;color:var(--gray-600);"></span>
                            </div>
                            <div class="table-responsive" style="margin-top:1rem;">
                                <table class="db-table" id="dbSqlResults"></table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <div id="toastContainer"></div>

    <script src="/admin/assets/js/database.js"></script>
    <script>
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
