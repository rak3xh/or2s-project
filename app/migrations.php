<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

const MIGRATION_DIRECTORY = __DIR__ . '/../database/migrations';

/** @return array<int, array{name: string, sql: string, checksum: string}> keyed by version */
function migration_files(string $directory = MIGRATION_DIRECTORY, ?int $upTo = null): array
{
    $upTo ??= (int) env_value('MIGRATE_TO', '0');
    $files = [];
    foreach (glob($directory . '/*.sql') as $path) {
        if (!preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', basename($path), $match)) {
            throw new RuntimeException('Unexpected migration file name: ' . basename($path));
        }
        $version = (int) $match[1];
        if (isset($files[$version])) {
            throw new RuntimeException("Two migrations share version $version.");
        }
        if ($upTo > 0 && $version > $upTo) {
            continue;
        }
        // Line endings differ between Windows and Linux checkouts, so ignore them.
        $sql = str_replace("\r\n", "\n", file_get_contents($path));
        $files[$version] = ['name' => basename($path), 'sql' => $sql, 'checksum' => hash('sha256', $sql)];
    }
    ksort($files);
    return $files;
}

/** @return array<int, array<string, mixed>> keyed by version; empty before the first migration */
function applied_migrations(mysqli $connection): array
{
    if ($connection->query("SHOW TABLES LIKE 'schema_migrations'")->num_rows === 0) {
        return [];
    }
    $rows = $connection->query('SELECT * FROM schema_migrations ORDER BY version')->fetch_all(MYSQLI_ASSOC);
    return array_column($rows, null, 'version');
}

function database_is_current(mysqli $connection): bool
{
    $applied = applied_migrations($connection);
    foreach (migration_files() as $version => $file) {
        if (($applied[$version]['finished_at'] ?? null) === null) {
            return false;
        }
    }
    return true;
}

/**
 * Applies pending migrations in order. Stops at the first problem and never undoes or skips anything.
 *
 * @return list<string> names of the migrations applied by this call
 */
function run_migrations(mysqli $connection, string $directory = MIGRATION_DIRECTORY, ?int $upTo = null): array
{
    $files = migration_files($directory, $upTo);
    if ($files === []) {
        throw new RuntimeException('No migration files were found.');
    }

    $lock = $connection->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.migrate'), 30)")->fetch_row()[0];
    if ((int) $lock !== 1) {
        throw new RuntimeException('Another migration is already running.');
    }

    try {
        $applied = applied_migrations($connection);
        if ($applied === [] && $connection->query('SHOW TABLES')->num_rows > 0
            && $connection->query("SHOW TABLES LIKE 'schema_migrations'")->num_rows === 0) {
            throw new RuntimeException('This database already has tables that migrations did not create. Nothing was changed.');
        }
        $connection->query(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version INT NOT NULL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                checksum CHAR(64) NOT NULL,
                started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                finished_at DATETIME NULL
            )'
        );

        // Check the whole history before changing anything.
        foreach ($applied as $version => $row) {
            if ($row['finished_at'] === null) {
                throw new RuntimeException("{$row['name']} stopped part-way. Restore the backup before trying again.");
            }
            if (isset($files[$version]) && $files[$version]['checksum'] !== $row['checksum']) {
                throw new RuntimeException("{$row['name']} was edited after it was applied. Add a new migration instead.");
            }
        }

        $done = [];
        foreach ($files as $version => $file) {
            if (isset($applied[$version])) {
                continue;
            }
            db_query(
                'INSERT INTO schema_migrations (version, name, checksum) VALUES (?, ?, ?)',
                [$version, $file['name'], $file['checksum']],
                $connection
            );
            $connection->multi_query($file['sql']);
            while ($connection->more_results()) {
                $connection->next_result();
            }
            db_query('UPDATE schema_migrations SET finished_at = NOW() WHERE version = ?', [$version], $connection);
            $done[] = $file['name'];
        }
        return $done;
    } finally {
        $connection->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.migrate'))");
    }
}
