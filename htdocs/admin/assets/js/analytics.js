(() => {
  const rangeSelect = document.getElementById('analyticsRange');
  const rangeLabel = document.getElementById('analyticsRangeLabel');
  const selfTestButton = document.getElementById('analyticsSelfTest');
  const selfTestStatus = document.getElementById('analyticsSelfTestStatus');
  if (!rangeSelect) return;

  const charts = {};
  const palette = [
    '#ed804d',
    '#3b82f6',
    '#10b981',
    '#f59e0b',
    '#6366f1',
    '#ef4444',
    '#14b8a6',
    '#8b5cf6',
    '#0ea5e9',
    '#84cc16'
  ];

  function formatDateLabel(value) {
    if (!value || typeof value !== 'string') return value;
    const parts = value.split('-');
    if (parts.length !== 3) return value;
    return `${parts[2]}.${parts[1]}`;
  }

  function setSelfTestStatus(message, isError) {
    if (!selfTestStatus) return;
    selfTestStatus.textContent = message || '';
    selfTestStatus.style.color = isError ? '#ef4444' : '';
  }

  async function refreshHealth() {
    const card = document.getElementById('analyticsHealthCard');
    const badge = document.getElementById('analyticsHealthBadge');
    const warning = document.getElementById('analyticsHealthWarning');
    try {
      const response = await fetch('/admin/api/analytics_health.php', {
        credentials: 'same-origin',
        cache: 'no-store'
      });
      if (!response.ok) return;
      const data = await response.json();
      if (!data || !data.ok) return;

      const ok = !!(data.storage_writable && data.db_ok);
      const storagePath = document.getElementById('analyticsStoragePath');
      const storageWritable = document.getElementById('analyticsStorageWritable');
      const dbPath = document.getElementById('analyticsDbPath');
      const dbStatus = document.getElementById('analyticsDbStatus');
      const updatedAt = document.getElementById('analyticsUpdatedAt');
      const lastError = document.getElementById('analyticsLastError');
      const dbError = document.getElementById('analyticsDbError');
      const migrationDone = document.getElementById('analyticsMigrationDone');
      const inventoryTs = document.getElementById('analyticsInventoryTs');
      const contactsCount = document.getElementById('analyticsContactsCount');

      if (storagePath) storagePath.textContent = data.storage_path || 'n/a';
      if (storageWritable) storageWritable.textContent = data.storage_writable ? 'ja' : 'nein';
      if (dbPath) dbPath.textContent = data.db_path || 'n/a';
      if (dbStatus) dbStatus.textContent = `${data.db_exists ? 'ja' : 'nein'} · ${data.db_ok ? 'ok' : 'nein'}`;
      if (updatedAt) updatedAt.textContent = data.analytics_updated_at || 'n/a';
      if (lastError) lastError.textContent = data.analytics_last_error || '—';
      if (dbError) dbError.textContent = data.db_error || '—';
      if (migrationDone) migrationDone.textContent = data.migration_done || '—';
      if (inventoryTs) inventoryTs.textContent = data.inventory_ts ? new Date(data.inventory_ts * 1000).toISOString() : '—';
      if (contactsCount) contactsCount.textContent = (data.contacts_count ?? '—');

      if (card) {
        card.classList.toggle('is-bad', !ok);
      }
      if (badge) {
        badge.textContent = ok ? 'OK' : 'Warnung';
        badge.classList.toggle('is-bad', !ok);
      }
      if (warning) {
        warning.style.display = ok ? 'none' : 'block';
      }
    } catch (err) {
      // ignore
    }
  }

  function clampLabel(value, max = 28) {
    if (!value || typeof value !== 'string') return value || '';
    return value.length > max ? `${value.slice(0, max - 1)}…` : value;
  }

  function mapToSeries(map, limit = 8) {
    const entries = Object.entries(map || {});
    entries.sort((a, b) => (b[1] || 0) - (a[1] || 0));
    const sliced = limit > 0 ? entries.slice(0, limit) : entries;
    const labels = sliced.map(([label]) => label);
    const values = sliced.map(([, value]) => value || 0);
    if (!labels.length) {
      return { labels: ['Keine Daten'], values: [0] };
    }
    return { labels, values };
  }

  function ensureChart(id, config) {
    const canvas = document.getElementById(id);
    if (!canvas || typeof Chart === 'undefined') return;
    if (charts[id]) {
      charts[id].config = config;
      charts[id].update();
      return;
    }
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    charts[id] = new Chart(ctx, config);
  }

  function renderLine(payload) {
    const labels = (payload.timeseries?.labels || []).map(formatDateLabel);
    const data = payload.timeseries?.pageviews || [];
    ensureChart('analyticsLine', {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: 'Pageviews',
          data,
          borderColor: '#ed804d',
          backgroundColor: 'rgba(237, 128, 77, 0.2)',
          fill: true,
          tension: 0.35
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: { beginAtZero: true }
        }
      }
    });
  }

  function renderTopPages(payload) {
    const rows = payload.top_pages || [];
    const hasRows = rows.length > 0;
    const labels = hasRows ? rows.map(row => clampLabel(row.page || '', 26)) : ['Keine Daten'];
    const data = hasRows ? rows.map(row => row.views || 0) : [0];
    ensureChart('analyticsTopPages', {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Pageviews',
          data,
          backgroundColor: '#3b82f6'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: { beginAtZero: true }
        }
      }
    });
  }

  function renderDonut(id, map, colors) {
    const series = mapToSeries(map, 8);
    const background = (colors && colors.length ? colors : palette).slice(0, series.labels.length);
    ensureChart(id, {
      type: 'doughnut',
      data: {
        labels: series.labels,
        datasets: [{
          data: series.values,
          backgroundColor: background
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });
  }

  async function loadAnalytics(days) {
    const response = await fetch(`/admin/api/analytics_data.php?days=${days}`, { credentials: 'same-origin' });
    if (!response.ok) {
      return;
    }
    const payload = await response.json();
    if (!payload || !payload.ok) {
      return;
    }
    renderLine(payload);
    renderTopPages(payload);
    const dist = payload.distributions || {};
    renderDonut('analyticsDevices', dist.devices || {}, palette);
    renderDonut('analyticsBrowsers', dist.browsers || {}, palette);
    renderDonut('analyticsOs', dist.os || {}, palette);
    renderDonut('analyticsReferrers', dist.referrers || {}, palette);
    if (rangeLabel) {
      rangeLabel.textContent = `Letzte ${days} Tage`;
    }
  }

  rangeSelect.addEventListener('change', () => {
    const value = parseInt(rangeSelect.value, 10);
    const days = Number.isFinite(value) ? value : 30;
    currentDays = days;
    loadAnalytics(days);
  });

  const initialDays = parseInt(rangeSelect.value, 10) || 30;
  let currentDays = initialDays;
  loadAnalytics(initialDays);
  refreshHealth();

  if (selfTestButton) {
    selfTestButton.addEventListener('click', async () => {
      selfTestButton.disabled = true;
      setSelfTestStatus('Self-Test läuft…', false);
      const errors = [];
      try {
        const response = await fetch('/admin/api/analytics_self_test.php?count=3', {
          method: 'GET',
          cache: 'no-store',
          credentials: 'same-origin'
        });
        if (!response.ok) {
          errors.push(`HTTP ${response.status}`);
        } else {
          const payload = await response.json();
          if (!payload || payload.ok !== true) {
            errors.push(payload?.error || 'self_test_failed');
          }
        }
      } catch (err) {
        errors.push('network_error');
      }
      if (errors.length > 0) {
        setSelfTestStatus(`Self-Test fehlgeschlagen: ${errors[0]}`, true);
      } else {
        setSelfTestStatus('Self-Test erfolgreich.', false);
      }
      await loadAnalytics(currentDays);
      await refreshHealth();
      selfTestButton.disabled = false;
    });
  }
})();
