<?php
declare(strict_types=1);

require __DIR__ . '/../app/migrations.php';

/** Reports only whether each part works. Causes go to the log, never to the visitor. */
$database = 'unavailable';
try {
    $database = database_is_current(connect_database(4)) ? 'ok' : 'migrations pending';
} catch (Throwable $error) {
    error_log('Health check: database error ' . $error->getCode());
}

http_response_code($database === 'ok' ? 200 : 503);
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['status' => $database === 'ok' ? 'ok' : 'unavailable', 'php' => 'ok', 'database' => $database]);
