<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/admin_auth.php';
require_once dirname(__DIR__, 2) . '/lib/db.php';

admin_security_headers();
admin_require_auth();

header('Content-Type: application/json; charset=utf-8');

function db_api_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!db_available() || !db()) {
    db_api_response(['ok' => false, 'error' => 'db_unavailable', 'db_error' => db_get_last_error()], 500);
}

// Support JSON input payloads
$input = [];
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '', true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

$action = $input['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';
$action = is_string($action) ? trim($action) : '';

function db_api_tables(): array
{
    $rows = db_all("SELECT name, type, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    $tables = [];
    foreach ($rows as $row) {
        $tables[] = [
            'name' => (string)($row['name'] ?? ''),
            'type' => (string)($row['type'] ?? 'table'),
            'sql' => (string)($row['sql'] ?? ''),
        ];
    }
    return $tables;
}

function db_api_table_columns(string $table): array
{
    $escaped = '"' . str_replace('"', '""', $table) . '"';
    return db_all('PRAGMA table_info(' . $escaped . ')');
}

function db_api_valid_identifier(string $value): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_]+$/', $value);
}

function db_api_query_validate(string $sql, int $maxRows, ?string &$error = null): ?string
{
    $sql = trim($sql);
    if ($sql === '') {
        $error = 'empty_query';
        return null;
    }
    if (str_contains($sql, ';')) {
        $error = 'multi_statement_blocked';
        return null;
    }
    if (str_contains($sql, '--') || str_contains($sql, '/*') || str_contains($sql, '*/')) {
        $error = 'comments_blocked';
        return null;
    }

    $lower = strtolower($sql);
    $lower = ltrim($lower);

    $allowedPragma = (bool)preg_match('/^pragma\\s+(table_info|index_list|foreign_key_list)\\b/', $lower);
    $allowedStart = $allowedPragma
        || str_starts_with($lower, 'select')
        || str_starts_with($lower, 'with')
        || str_starts_with($lower, 'explain');

    if (!$allowedStart) {
        $error = 'only_select_allowed';
        return null;
    }

    if (str_contains($lower, 'pragma') && !$allowedPragma) {
        $error = 'pragma_blocked';
        return null;
    }

    $blocked = [
        'insert','update','delete','drop','alter','create','attach','detach',
        'vacuum','begin','commit','rollback','replace','reindex'
    ];
    foreach ($blocked as $keyword) {
        if (preg_match('/\\b' . preg_quote($keyword, '/') . '\\b/', $lower)) {
            $error = 'write_statement_blocked';
            return null;
        }
    }
    if (preg_match('/pragma\\s+writable/i', $lower)) {
        $error = 'pragma_writable_blocked';
        return null;
    }

    if (!$allowedPragma) {
        if (!preg_match('/\\blimit\\b/i', $lower)) {
            $sql .= ' LIMIT ' . $maxRows;
        } elseif (preg_match('/\\blimit\\s+(\\d+)/i', $lower, $m)) {
            $limit = (int)$m[1];
            if ($limit > $maxRows) {
                $sql = preg_replace('/\\blimit\\s+\\d+/i', 'LIMIT ' . $maxRows, $sql, 1);
            }
        }
    }

    return $sql;
}

$tables = db_api_tables();
$tableNames = array_map(fn($t) => $t['name'], $tables);

switch ($action) {
    case 'tables': {
        $withCounts = $input['counts'] ?? $_GET['counts'] ?? $_POST['counts'] ?? false;
        $withCounts = filter_var($withCounts, FILTER_VALIDATE_BOOL);

        if ($withCounts) {
            foreach ($tables as &$table) {
                if (!db_api_valid_identifier($table['name'])) {
                    $table['rowcount'] = null;
                    continue;
                }
                $escaped = '"' . str_replace('"', '""', $table['name']) . '"';
                $row = db_one('SELECT COUNT(*) as cnt FROM ' . $escaped, []);
                $table['rowcount'] = isset($row['cnt']) ? (int)$row['cnt'] : null;
            }
            unset($table);
        }

        db_api_response(['ok' => true, 'data' => ['tables' => $tables]]);
    }

    case 'schema': {
        $table = $input['table'] ?? $_GET['table'] ?? $_POST['table'] ?? '';
        $table = is_string($table) ? trim($table) : '';
        if ($table === '' || !in_array($table, $tableNames, true)) {
            db_api_response(['ok' => false, 'error' => 'invalid_table'], 400);
        }

        $escaped = '"' . str_replace('"', '""', $table) . '"';
        $create = db_one('SELECT sql FROM sqlite_master WHERE type = :type AND name = :name', [
            'type' => 'table',
            'name' => $table,
        ]);
        $columns = db_all('PRAGMA table_info(' . $escaped . ')');
        $indexes = db_all('PRAGMA index_list(' . $escaped . ')');
        $foreignKeys = db_all('PRAGMA foreign_key_list(' . $escaped . ')');

        db_api_response([
            'ok' => true,
            'data' => [
                'table' => $table,
                'create_sql' => $create['sql'] ?? '',
                'columns' => $columns,
                'indexes' => $indexes,
                'foreign_keys' => $foreignKeys,
            ]
        ]);
    }

    case 'rows': {
        $table = $input['table'] ?? $_GET['table'] ?? $_POST['table'] ?? '';
        $table = is_string($table) ? trim($table) : '';
        if ($table === '' || !in_array($table, $tableNames, true)) {
            db_api_response(['ok' => false, 'error' => 'invalid_table'], 400);
        }

        $limit = $input['limit'] ?? $_GET['limit'] ?? $_POST['limit'] ?? 50;
        $offset = $input['offset'] ?? $_GET['offset'] ?? $_POST['offset'] ?? 0;
        $order = $input['order'] ?? $_GET['order'] ?? $_POST['order'] ?? '';
        $dir = $input['dir'] ?? $_GET['dir'] ?? $_POST['dir'] ?? 'asc';
        $filterCol = $input['filter_col'] ?? $_GET['filter_col'] ?? $_POST['filter_col'] ?? '';
        $filter = $input['filter'] ?? $_GET['filter'] ?? $_POST['filter'] ?? '';

        $limit = is_numeric($limit) ? (int)$limit : 50;
        $limit = max(1, min(200, $limit));
        $offset = is_numeric($offset) ? (int)$offset : 0;
        $offset = max(0, $offset);
        $dir = strtolower((string)$dir) === 'desc' ? 'DESC' : 'ASC';

        $columns = array_map(fn($c) => (string)($c['name'] ?? ''), db_api_table_columns($table));
        $columns = array_values(array_filter($columns, fn($c) => $c !== ''));

        $order = is_string($order) ? trim($order) : '';
        if ($order !== '' && !in_array($order, $columns, true)) {
            $order = '';
        }

        $filterCol = is_string($filterCol) ? trim($filterCol) : '';
        if ($filterCol !== '' && !in_array($filterCol, $columns, true)) {
            $filterCol = '';
        }

        $filter = is_string($filter) ? trim($filter) : '';
        if (strlen($filter) > 200) {
            $filter = substr($filter, 0, 200);
        }

        $escapedTable = '"' . str_replace('"', '""', $table) . '"';
        $params = [];
        $where = '';
        if ($filterCol !== '' && $filter !== '') {
            $escapedCol = '"' . str_replace('"', '""', $filterCol) . '"';
            $where = ' WHERE ' . $escapedCol . ' LIKE :filter';
            $params['filter'] = '%' . $filter . '%';
        }

        $countRow = db_one('SELECT COUNT(*) as cnt FROM ' . $escapedTable . $where, $params);
        $total = isset($countRow['cnt']) ? (int)$countRow['cnt'] : 0;

        $sql = 'SELECT * FROM ' . $escapedTable . $where;
        if ($order !== '') {
            $sql .= ' ORDER BY "' . str_replace('"', '""', $order) . '" ' . $dir;
        }
        $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;

        $rows = db_all($sql, $params);

        db_api_response([
            'ok' => true,
            'data' => [
                'table' => $table,
                'columns' => $columns,
                'rows' => $rows,
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
            ]
        ]);
    }

    case 'query': {
        $sql = $input['sql'] ?? $_POST['sql'] ?? $_GET['sql'] ?? '';
        $sql = is_string($sql) ? $sql : '';
        $maxRows = 200;

        $error = null;
        $preparedSql = db_api_query_validate($sql, $maxRows, $error);
        if ($preparedSql === null) {
            db_api_response(['ok' => false, 'error' => $error ?: 'invalid_query'], 400);
        }

        $start = microtime(true);
        try {
            $stmt = db()->prepare($preparedSql);
            $stmt->execute();
        } catch (Throwable $e) {
            db_api_response(['ok' => false, 'error' => 'query_failed', 'detail' => $e->getMessage()], 400);
        }

        $columns = [];
        $colCount = $stmt->columnCount();
        for ($i = 0; $i < $colCount; $i++) {
            $meta = $stmt->getColumnMeta($i);
            $columns[] = $meta['name'] ?? ('col_' . $i);
        }

        $rows = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $rows[] = $row;
            if (count($rows) >= $maxRows) {
                break;
            }
        }

        $elapsed = (microtime(true) - $start) * 1000;

        db_api_response([
            'ok' => true,
            'data' => [
                'sql' => $preparedSql,
                'columns' => $columns,
                'rows' => $rows,
                'row_count' => count($rows),
                'elapsed_ms' => (int)round($elapsed),
                'max_rows' => $maxRows,
            ]
        ]);
    }

    default:
        db_api_response(['ok' => false, 'error' => 'unknown_action'], 400);
}
