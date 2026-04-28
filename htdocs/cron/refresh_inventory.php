<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "cli_only\n";
    exit(1);
}

require __DIR__ . '/../lib/utils.php';

$result = inventory_refresh_run(true);
$status = isset($result['http_status']) && is_numeric($result['http_status']) ? (int)$result['http_status'] : 0;
unset($result['http_status']);

echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;

if (!empty($result['ok']) || ($result['reason'] ?? '') === 'already_running') {
    exit(0);
}
exit($status > 0 ? 1 : 2);

