(() => {
  const tableList = document.getElementById('dbTableList');
  const tableSearch = document.getElementById('dbTableSearch');
  const alertBox = document.getElementById('dbAlert');

  const schemaTableName = document.getElementById('schemaTableName');
  const schemaCreateSql = document.getElementById('schemaCreateSql');
  const schemaColumns = document.getElementById('schemaColumns');
  const schemaIndexes = document.getElementById('schemaIndexes');
  const schemaForeignKeys = document.getElementById('schemaForeignKeys');

  const dataTableName = document.getElementById('dataTableName');
  const dataTable = document.getElementById('dataTable');
  const dataPrev = document.getElementById('dataPrev');
  const dataNext = document.getElementById('dataNext');
  const dataPageInfo = document.getElementById('dataPageInfo');
  const dataFilterColumn = document.getElementById('dataFilterColumn');
  const dataFilterValue = document.getElementById('dataFilterValue');
  const dataFilterApply = document.getElementById('dataFilterApply');
  const dataFilterClear = document.getElementById('dataFilterClear');

  const sqlInput = document.getElementById('dbSqlInput');
  const sqlRun = document.getElementById('dbSqlRun');
  const sqlResults = document.getElementById('dbSqlResults');
  const sqlMeta = document.getElementById('dbSqlMeta');

  const state = {
    tables: [],
    currentTable: null,
    limit: 50,
    offset: 0,
    order: '',
    dir: 'asc',
    filterCol: '',
    filter: ''
  };

  function showError(message) {
    if (!alertBox) return;
    alertBox.textContent = message;
    alertBox.style.display = 'block';
    setTimeout(() => {
      alertBox.style.display = 'none';
    }, 6000);
  }

  async function apiGet(params) {
    const qs = new URLSearchParams(params);
    const res = await fetch(`/admin/api/database.php?${qs.toString()}`, {
      credentials: 'same-origin',
      cache: 'no-store'
    });
    const data = await res.json().catch(() => null);
    return { ok: res.ok, data };
  }

  async function apiPost(params) {
    const res = await fetch('/admin/api/database.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(params)
    });
    const data = await res.json().catch(() => null);
    return { ok: res.ok, data };
  }

  function renderTableList() {
    if (!tableList) return;
    tableList.innerHTML = '';
    const query = (tableSearch?.value || '').toLowerCase();
    const filtered = state.tables.filter(t => t.name.toLowerCase().includes(query));
    filtered.forEach((table) => {
      const item = document.createElement('div');
      item.className = 'db-table-item' + (state.currentTable === table.name ? ' active' : '');
      item.textContent = table.name;
      item.addEventListener('click', () => {
        selectTable(table.name);
      });
      tableList.appendChild(item);
    });
    if (!filtered.length) {
      const empty = document.createElement('div');
      empty.className = 'db-table-item';
      empty.textContent = 'Keine Tabellen';
      tableList.appendChild(empty);
    }
  }

  function setActiveTable(name) {
    state.currentTable = name;
    state.offset = 0;
    state.order = '';
    state.dir = 'asc';
    state.filter = '';
    state.filterCol = '';
    if (dataFilterValue) dataFilterValue.value = '';
    renderTableList();
  }

  async function selectTable(name) {
    setActiveTable(name);
    await loadSchema(name);
    await loadRows();
  }

  function renderSchemaTable(el, rows, columns) {
    if (!el) return;
    el.innerHTML = '';
    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    columns.forEach((col) => {
      const th = document.createElement('th');
      th.textContent = col;
      headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    el.appendChild(thead);

    const tbody = document.createElement('tbody');
    rows.forEach((row) => {
      const tr = document.createElement('tr');
      columns.forEach((col) => {
        const td = document.createElement('td');
        const value = row[col] === null || row[col] === undefined ? '' : String(row[col]);
        td.textContent = value;
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    el.appendChild(tbody);
  }

  async function loadSchema(tableName) {
    if (!tableName) return;
    const { ok, data } = await apiGet({ action: 'schema', table: tableName });
    if (!ok || !data?.ok) {
      showError(data?.error || 'Schema konnte nicht geladen werden');
      return;
    }
    const schema = data.data;
    if (schemaTableName) schemaTableName.textContent = schema.table || '—';
    if (schemaCreateSql) schemaCreateSql.textContent = schema.create_sql || '—';

    renderSchemaTable(schemaColumns, schema.columns || [], ['cid', 'name', 'type', 'notnull', 'dflt_value', 'pk']);
    renderSchemaTable(schemaIndexes, schema.indexes || [], ['seq', 'name', 'unique', 'origin', 'partial']);
    renderSchemaTable(schemaForeignKeys, schema.foreign_keys || [], ['id', 'seq', 'table', 'from', 'to', 'on_update', 'on_delete', 'match']);
  }

  function renderDataTable(columns, rows) {
    if (!dataTable) return;
    dataTable.innerHTML = '';
    if (!columns.length) {
      dataTable.innerHTML = '<tbody><tr><td>Keine Daten</td></tr></tbody>';
      return;
    }
    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    columns.forEach((col) => {
      const th = document.createElement('th');
      const isActive = state.order === col;
      th.textContent = isActive ? `${col} ${state.dir === 'asc' ? '▲' : '▼'}` : col;
      th.addEventListener('click', () => {
        if (state.order === col) {
          state.dir = state.dir === 'asc' ? 'desc' : 'asc';
        } else {
          state.order = col;
          state.dir = 'asc';
        }
        loadRows();
      });
      headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    dataTable.appendChild(thead);

    const tbody = document.createElement('tbody');
    rows.forEach((row) => {
      const tr = document.createElement('tr');
      columns.forEach((col) => {
        const td = document.createElement('td');
        const value = row[col] === null || row[col] === undefined ? '' : String(row[col]);
        td.textContent = value;
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    dataTable.appendChild(tbody);
  }

  function updatePagination(total) {
    if (dataPageInfo) {
      const start = total === 0 ? 0 : state.offset + 1;
      const end = Math.min(state.offset + state.limit, total);
      dataPageInfo.textContent = `${start}-${end} von ${total}`;
    }
    if (dataPrev) dataPrev.disabled = state.offset <= 0;
    if (dataNext) dataNext.disabled = state.offset + state.limit >= total;
  }

  async function loadRows() {
    if (!state.currentTable) return;
    const params = {
      action: 'rows',
      table: state.currentTable,
      limit: state.limit,
      offset: state.offset,
      order: state.order,
      dir: state.dir,
      filter_col: state.filterCol,
      filter: state.filter
    };
    const { ok, data } = await apiGet(params);
    if (!ok || !data?.ok) {
      showError(data?.error || 'Daten konnten nicht geladen werden');
      return;
    }
    const payload = data.data;
    if (dataTableName) dataTableName.textContent = payload.table || '—';
    renderDataTable(payload.columns || [], payload.rows || []);
    updatePagination(payload.total || 0);
    populateFilterColumns(payload.columns || []);
  }

  function populateFilterColumns(columns) {
    if (!dataFilterColumn) return;
    if (dataFilterColumn.options.length && dataFilterColumn.dataset.loaded === state.currentTable) {
      return;
    }
    dataFilterColumn.innerHTML = '';
    const defaultOption = document.createElement('option');
    defaultOption.value = '';
    defaultOption.textContent = 'Filter-Spalte';
    dataFilterColumn.appendChild(defaultOption);
    columns.forEach((col) => {
      const option = document.createElement('option');
      option.value = col;
      option.textContent = col;
      dataFilterColumn.appendChild(option);
    });
    dataFilterColumn.dataset.loaded = state.currentTable;
  }

  async function loadTables() {
    const { ok, data } = await apiGet({ action: 'tables' });
    if (!ok || !data?.ok) {
      showError(data?.error || 'Tabellen konnten nicht geladen werden');
      return;
    }
    state.tables = data.data.tables || [];
    renderTableList();
    if (state.tables.length && !state.currentTable) {
      selectTable(state.tables[0].name);
    }
  }

  if (tableSearch) {
    tableSearch.addEventListener('input', () => renderTableList());
  }

  if (dataPrev) {
    dataPrev.addEventListener('click', () => {
      state.offset = Math.max(0, state.offset - state.limit);
      loadRows();
    });
  }

  if (dataNext) {
    dataNext.addEventListener('click', () => {
      state.offset = state.offset + state.limit;
      loadRows();
    });
  }

  if (dataFilterApply) {
    dataFilterApply.addEventListener('click', () => {
      state.filterCol = dataFilterColumn?.value || '';
      state.filter = dataFilterValue?.value || '';
      state.offset = 0;
      loadRows();
    });
  }

  if (dataFilterClear) {
    dataFilterClear.addEventListener('click', () => {
      state.filterCol = '';
      state.filter = '';
      state.offset = 0;
      if (dataFilterColumn) dataFilterColumn.value = '';
      if (dataFilterValue) dataFilterValue.value = '';
      loadRows();
    });
  }

  if (sqlRun) {
    sqlRun.addEventListener('click', async () => {
      const sql = sqlInput?.value || '';
      if (sqlMeta) sqlMeta.textContent = '';
      sqlResults.innerHTML = '';
      const { ok, data } = await apiPost({ action: 'query', sql });
      if (!ok || !data?.ok) {
        showError(data?.error || 'Query fehlgeschlagen');
        return;
      }
      const payload = data.data;
      if (sqlMeta) {
        sqlMeta.textContent = `${payload.row_count} rows · ${payload.elapsed_ms} ms (max ${payload.max_rows})`;
      }
      renderDataTableTo(sqlResults, payload.columns || [], payload.rows || []);
    });
  }

  function renderDataTableTo(el, columns, rows) {
    if (!el) return;
    el.innerHTML = '';
    if (!columns.length) {
      el.innerHTML = '<tbody><tr><td>Keine Daten</td></tr></tbody>';
      return;
    }
    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    columns.forEach((col) => {
      const th = document.createElement('th');
      th.textContent = col;
      headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    el.appendChild(thead);

    const tbody = document.createElement('tbody');
    rows.forEach((row) => {
      const tr = document.createElement('tr');
      columns.forEach((col) => {
        const td = document.createElement('td');
        const value = row[col] === null || row[col] === undefined ? '' : String(row[col]);
        td.textContent = value;
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    el.appendChild(tbody);
  }

  loadTables();
})();
