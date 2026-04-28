<?php
/**
 * Admin - AI Summaries
 * Autozentrum Kiener
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';
require_once dirname(__DIR__) . '/lib/admin_dashboard.php';
require_once dirname(__DIR__) . '/lib/utils.php';

admin_security_headers();
admin_require_auth();

function ai_format_time(string $raw): string
{
    if ($raw === '') {
        return '-';
    }
    $ts = strtotime($raw);
    return $ts ? date('d.m.Y H:i', $ts) : $raw;
}

$summaryDir = admin_storage_path('ai_summaries');
$summaryFiles = is_dir($summaryDir) ? glob($summaryDir . '/*.json') : [];

$cache = read_cache();
$cacheItems = $cache['data'] ?? [];
$cacheIndex = [];
foreach ($cacheItems as $item) {
    $id = (string)($item['adId'] ?? '');
    if ($id !== '') {
        $cacheIndex[$id] = $item;
    }
}

$items = [];
foreach ($summaryFiles as $file) {
    $id = pathinfo($file, PATHINFO_FILENAME);
    $raw = file_get_contents($file);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = [];
    }

    $cachedAt = (string)($data['cached_at'] ?? '');
    $sortTs = $cachedAt ? strtotime($cachedAt) : (filemtime($file) ?: 0);
    if ($sortTs === false) {
        $sortTs = 0;
    }

    $vehicle = $cacheIndex[$id] ?? [];
    $title = (string)($vehicle['aiTitle'] ?? $vehicle['title'] ?? $id);

    $items[] = [
        'id' => $id,
        'title' => $title,
        'raw_title' => (string)($vehicle['title'] ?? ''),
        'price' => (string)($vehicle['priceLabel'] ?? ''),
        'specs' => (string)($vehicle['specs'] ?? ''),
        'url' => (string)($vehicle['url'] ?? ''),
        'summary' => (string)($data['text'] ?? ''),
        'cached_at' => $cachedAt,
        'model' => (string)($data['model'] ?? ''),
        'fingerprint' => (string)($data['fingerprint'] ?? ''),
        'previous_text' => (string)($data['previous_text'] ?? ''),
        'previous_cached_at' => (string)($data['previous_cached_at'] ?? ''),
        'previous_fingerprint' => (string)($data['previous_fingerprint'] ?? ''),
        'sort_ts' => (int)$sortTs,
    ];
}

usort($items, fn($a, $b) => $b['sort_ts'] <=> $a['sort_ts']);
$total = count($items);
$latestTs = $items[0]['sort_ts'] ?? 0;
$latestLabel = $latestTs ? date('d.m.Y H:i', $latestTs) : '-';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>AI Summaries | Admin - Autozentrum Kiener</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <style>
        .ai-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .ai-search {
            flex: 1;
            min-width: 220px;
            max-width: 320px;
        }

        .ai-search-input {
            width: 100%;
            padding: 0.625rem 0.875rem;
            border: 1px solid var(--gray-300);
            border-radius: var(--radius-sm);
            font-size: 0.875rem;
            background: #fff;
            color: var(--gray-800);
        }

        .ai-search-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(237, 128, 77, 0.15);
        }

        .ai-status {
            font-size: 0.8125rem;
            color: var(--gray-500);
        }

        .ai-summary-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .ai-summary-card {
            background: #fff;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            border: 1px solid var(--gray-100);
        }

        .ai-summary-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.5rem;
            background: var(--gray-50);
            border-bottom: 1px solid var(--gray-100);
        }

        .ai-summary-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--gray-900);
        }

        .ai-summary-meta {
            font-size: 0.75rem;
            color: var(--gray-500);
            margin-top: 0.25rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .ai-summary-links {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            justify-content: flex-end;
        }

        .ai-summary-links a {
            font-size: 0.75rem;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }

        .ai-summary-links a:hover {
            text-decoration: underline;
        }

        .ai-summary-body {
            padding: 1rem 1.5rem 1.5rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1rem;
        }

        .ai-summary-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-500);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 0.5rem;
        }

        .ai-summary-text {
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-sm);
            padding: 0.75rem;
            font-size: 0.875rem;
            color: var(--gray-700);
            white-space: pre-line;
        }

        .ai-summary-empty {
            font-size: 0.8125rem;
            color: var(--gray-500);
        }

        .ai-summary-details {
            border: 1px dashed var(--gray-200);
            border-radius: var(--radius-sm);
            padding: 0.75rem;
            background: var(--gray-50);
        }

        .ai-summary-details summary {
            cursor: pointer;
            font-size: 0.8125rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }

        .ai-summary-details[open] {
            background: #fff;
        }

        .ai-no-results {
            display: none;
            padding: 1rem;
            border: 1px dashed var(--gray-200);
            border-radius: var(--radius-sm);
            text-align: center;
            color: var(--gray-500);
            font-size: 0.875rem;
        }
    </style>
</head>
<body>
    <button class="mobile-menu-fab" id="mobileMenuToggle" aria-label="Menu oeffnen" aria-expanded="false" aria-controls="adminSidebar">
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
                    <h1>AI Summaries</h1>
                    <p class="subtitle">KI-Zusammenfassungen aus den mobile.de Fahrzeugdaten</p>
                </div>
            </header>

            <div class="ai-toolbar">
                <div class="ai-search">
                    <input type="text" id="aiSearch" class="ai-search-input" placeholder="Suche nach Fahrzeug, ID oder Modell">
                </div>
                <div class="ai-status">
                    Gesamt: <?= $total ?> | Letztes Update: <?= $latestLabel ?>
                </div>
            </div>

            <div class="ai-summary-list" id="aiSummaryList">
                <?php if (empty($items)): ?>
                    <div class="empty-state">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3z"/>
                        </svg>
                        <p>Keine KI-Zusammenfassungen gefunden.</p>
                    </div>
                <?php else: ?>
                    <div class="ai-no-results" id="aiNoResults">Keine Treffer fuer die aktuelle Suche.</div>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $searchText = strtolower(trim($item['title'] . ' ' . $item['raw_title'] . ' ' . $item['id']));
                        $createdLabel = ai_format_time($item['cached_at']);
                        $modelLabel = $item['model'] !== '' ? $item['model'] : '-';
                        ?>
                        <article class="ai-summary-card" data-search="<?= htmlspecialchars($searchText) ?>">
                            <div class="ai-summary-header">
                                <div>
                                    <div class="ai-summary-title"><?= htmlspecialchars($item['title']) ?></div>
                                    <div class="ai-summary-meta">
                                        <span>ID: <?= htmlspecialchars($item['id']) ?></span>
                                        <span>Erstellt: <?= htmlspecialchars($createdLabel) ?></span>
                                        <span>Modell: <?= htmlspecialchars($modelLabel) ?></span>
                                    </div>
                                    <?php if ($item['price'] !== '' || $item['specs'] !== ''): ?>
                                        <div class="ai-summary-meta">
                                            <?php if ($item['price'] !== ''): ?>
                                                <span><?= htmlspecialchars($item['price']) ?></span>
                                            <?php endif; ?>
                                            <?php if ($item['specs'] !== ''): ?>
                                                <span><?= htmlspecialchars($item['specs']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="ai-summary-links">
                                    <a href="/fahrzeug.php?id=<?= urlencode($item['id']) ?>" target="_blank" rel="noopener">Detailseite</a>
                                    <?php if ($item['url'] !== ''): ?>
                                        <a href="<?= htmlspecialchars($item['url']) ?>" target="_blank" rel="noopener">mobile.de</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ai-summary-body">
                                <div>
                                    <div class="ai-summary-label">Aktuelle Zusammenfassung</div>
                                    <?php if ($item['summary'] !== ''): ?>
                                        <div class="ai-summary-text"><?= nl2br(htmlspecialchars($item['summary'])) ?></div>
                                    <?php else: ?>
                                        <div class="ai-summary-empty">Noch keine Zusammenfassung gespeichert.</div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="ai-summary-label">Vorherige Version</div>
                                    <?php if ($item['previous_text'] !== ''): ?>
                                        <details class="ai-summary-details">
                                            <summary>Version von <?= htmlspecialchars(ai_format_time($item['previous_cached_at'])) ?></summary>
                                            <div class="ai-summary-text"><?= nl2br(htmlspecialchars($item['previous_text'])) ?></div>
                                        </details>
                                    <?php else: ?>
                                        <div class="ai-summary-empty">Keine vorherige Version gespeichert.</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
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

        (function() {
            const search = document.getElementById('aiSearch');
            const cards = Array.from(document.querySelectorAll('.ai-summary-card'));
            const noResults = document.getElementById('aiNoResults');
            if (!search || cards.length === 0) return;

            search.addEventListener('input', () => {
                const query = search.value.trim().toLowerCase();
                let visible = 0;
                cards.forEach(card => {
                    const hay = (card.dataset.search || '').toLowerCase();
                    const match = query === '' || hay.includes(query);
                    card.style.display = match ? '' : 'none';
                    if (match) visible += 1;
                });
                if (noResults) {
                    noResults.style.display = query !== '' && visible === 0 ? 'block' : 'none';
                }
            });
        })();
    </script>
</body>
</html>
