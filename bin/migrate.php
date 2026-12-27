<?php
declare(strict_types=1);

require __DIR__ . '/../app/migrations.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

try {
    $done = run_migrations(connect_database(12));
    echo $done === [] ? "Database is already up to date.\n" : 'Applied: ' . implode(', ', $done) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration stopped: ' . $error->getMessage() . "\n");
    exit(1);
}
