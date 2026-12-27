<?php
declare(strict_types=1);

/** Fingerprints of the original dump's railway records, one for each table. */
const ORIGINAL_RECORDS = [
    'division' => '3aa559673aae23faeac60db3784e3989eba6a003dbefec899293bb02fa116aba',
    'stops' => '67c8c66f47aff96c8818269e8373245c82bcff81bcfb12cf03be79e2d3e10e40',
    'trains' => '5d7e4163a0a48c38e44fb7454b4e869875678c27d91bbc6ff32f8911fb228490',
    'timetable' => 'cc1c64e95cadea376a5a2b8837e04e2819ee18c5be49edc98761db3717e280e3',
    'train_class' => '85e8fc7c6a909fc4def1425b6957d6fbeb99309a54a8cfb7818d4e61739bf4de',
    'train_quota' => '56b2784345e083e2fcb0982f504972f396fc399868aea5b0ed29962ad6fd7299',
];

/** The columns and highest ID each table had in the original dump. */
const ORIGINAL_COLUMNS = [
    'division' => ['division_id, div_name, stop_id', 4],
    'stops' => ['stop_id, stop_code, stop_name, ord, division_id', 373],
    'trains' => ['id, train_num, train_name, schedule_from, schedule_to, distance, division_id', 29],
    'timetable' => ['id, train_id, arr_time, dept_time, duration, days', 11],
    'train_class' => ['class_id, class_name, train_id, total_seats', 8],
    'train_quota' => ['quota_id, quota_name, train_id, class_id', 6],
];

function fingerprint(mysqli $connection, string $table): string
{
    [$columns, $last] = ORIGINAL_COLUMNS[$table];
    $key = strtok($columns, ',');
    return hash('sha256', json_encode(rows($connection, "SELECT $columns FROM $table WHERE $key <= ? ORDER BY $key", [$last]), JSON_THROW_ON_ERROR));
}

test('migrations build the database, then have nothing left to do', function () {
    $database = fresh_database();
    same(count(migration_files()), count(run_migrations($database)), 'Migrations applied first time');
    same([], run_migrations($database), 'Migrations applied second time');
    check(database_is_current($database), 'The database should be reported as current');
});

test('migrations can pause after the baseline for a backup', function () {
    $database = fresh_database();
    same(['001_baseline.sql'], run_migrations($database, upTo: 1), 'First step');
    check(!database_is_current($database), 'More migrations are still pending');
    same(count(migration_files()) - 1, count(run_migrations($database)), 'Remaining steps');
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
    foreach (ORIGINAL_RECORDS as $table => $expected) {
        same($expected, fingerprint(migrated(), $table), "$table records");
    }
});

test('trains are linked to the stations the dump meant', function () {
    $wrong = value(migrated(), "SELECT COUNT(*) FROM trains
        JOIN stops f ON f.stop_id = from_stop_id JOIN stops t ON t.stop_id = to_stop_id
        WHERE schedule_from <> '' AND (f.ord <> schedule_from OR t.ord <> schedule_to)");
    same(0, $wrong, 'Trains with a wrong station');
});

if (env_value('PRIVATE_DUMP') !== null) {
    test('no personal data from the dump reaches the database', function () {
        $private = array_filter(
            private_values(),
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
}

test('no seeded account can log in with a password', function () {
    foreach (['users', 'admin_profile'] as $table) {
        foreach (rows(migrated(), "SELECT password, email FROM $table") as $row) {
            same('!', $row['password'], "$table password");
            check(str_ends_with($row['email'], '@example.invalid'), "$table email should be fictional");
        }
    }
    same([], rows(migrated(), "SELECT id FROM admin_profile WHERE role = 'full' AND status = 1"), 'Full admins before setup');
});
