<?php
declare(strict_types=1);

/** The untouched dump loaded into a throwaway database, for comparison. */
function original(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = fresh_database();
        $connection->multi_query(file_get_contents(ROOT . '/User/db/or2s.sql'));
        while ($connection->more_results()) {
            $connection->next_result();
        }
    }
    return $connection;
}

test('migrations build the database, then have nothing left to do', function () {
    $database = fresh_database();
    same(5, count(run_migrations($database)), 'Migrations applied first time');
    same([], run_migrations($database), 'Migrations applied second time');
    check(database_is_current($database), 'The database should be reported as current');
});

test('migrations can pause after the baseline for a backup', function () {
    $database = fresh_database();
    same(['001_baseline.sql'], run_migrations($database, upTo: 1), 'First step');
    check(!database_is_current($database), 'Four migrations are still pending');
    same(4, count(run_migrations($database)), 'Remaining steps');
});

test('migrations refuse a database they did not create', function () {
    $database = fresh_database();
    $database->query('CREATE TABLE someone_elses (id INT)');
    stops_with('already has tables', fn () => run_migrations($database));
    same(1, $database->query('SHOW TABLES')->num_rows, 'Number of tables left alone');
});

test('migrations refuse edited history and half-finished runs', function () {
    $database = fresh_database();
    run_migrations($database, upTo: 1);
    $database->query("UPDATE schema_migrations SET checksum = REPEAT('0', 64)");
    stops_with('was edited', fn () => run_migrations($database));

    $database = fresh_database();
    run_migrations($database, upTo: 1);
    $database->query('UPDATE schema_migrations SET finished_at = NULL');
    stops_with('stopped part-way', fn () => run_migrations($database));
});

test('migration files never drop, truncate or delete', function () {
    foreach (migration_files() as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', $file['sql']);
        check(preg_match('/\b(DROP|TRUNCATE|DELETE\s+FROM|RENAME)\b/i', $sql) === 0, "Destructive statement in {$file['name']}");
    }
});

test('every original railway record survives with its original values', function () {
    foreach (['division', 'stops', 'trains', 'timetable', 'train_class', 'train_quota'] as $table) {
        $before = rows(original(), "SELECT * FROM `$table`");
        check($before !== [], "$table should have records in the dump");
        $key = array_key_first($before[0]);
        $columns = '`' . implode('`, `', array_keys($before[0])) . '`';
        $after = array_column(rows(migrated(), "SELECT $columns FROM `$table`"), null, $key);
        foreach ($before as $row) {
            same($row, $after[$row[$key]] ?? null, "$table record {$row[$key]}");
        }
    }
});

test('trains are linked to the stations the dump meant', function () {
    $wrong = value(migrated(), "SELECT COUNT(*) FROM trains
        JOIN stops f ON f.stop_id = from_stop_id JOIN stops t ON t.stop_id = to_stop_id
        WHERE schedule_from <> '' AND (f.ord <> schedule_from OR t.ord <> schedule_to)");
    same(0, $wrong, 'Trains with a wrong station');
});

test('no personal data from the dump reaches the database', function () {
    $private = array_filter(
        [...dump_row('users'), ...dump_row('admin_profile')],
        fn ($value) => strlen($value) >= 5 && !in_array($value, ['Male', 'Female', 'West Bengal'], true)
    );
    $columns = rows(migrated(), "SELECT table_name AS t, column_name AS c FROM information_schema.columns
        WHERE table_schema = DATABASE() AND data_type IN ('varchar', 'char', 'text', 'date', 'datetime', 'timestamp')");
    foreach ($columns as ['t' => $table, 'c' => $column]) {
        foreach ($private as $value) {
            $found = value(migrated(), "SELECT COUNT(*) FROM `$table` WHERE CAST(`$column` AS CHAR) = ?", [$value]);
            same(0, $found, "Private values in $table.$column");
        }
    }
});

test('no seeded account can log in with a password', function () {
    foreach (['users', 'admin_profile'] as $table) {
        foreach (rows(migrated(), "SELECT password, email FROM $table") as $row) {
            same('!', $row['password'], "$table password");
            check(str_ends_with($row['email'], '@example.invalid'), "$table email should be fictional");
        }
    }
    same([], rows(migrated(), "SELECT id FROM admin_profile WHERE role = 'full' AND status = 1"), 'Full admins before setup');
});
