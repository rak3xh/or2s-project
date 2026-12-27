<?php
declare(strict_types=1);

/**
 * Runs every tests/*_test.php file. Needs APP_ENV=development and a MySQL user that may
 * create databases. It only ever drops the randomly named databases it created itself.
 */
require __DIR__ . '/../app/migrations.php';

if (PHP_SAPI !== 'cli' || is_production()) {
    fwrite(STDERR, "Tests run only from the command line with APP_ENV=development.\n");
    exit(1);
}

const ROOT = __DIR__ . '/..';
$tests = [];
$createdDatabases = [];

function test(string $name, callable $body): void
{
    $GLOBALS['tests'][$name] = $body;
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function same(mixed $expected, mixed $actual, string $message): void
{
    check($expected === $actual, $message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
}

/** Runs $body and requires it to fail with one of the given MySQL error codes. */
function rejected(array $codes, callable $body, string $message): void
{
    try {
        $body();
    } catch (mysqli_sql_exception $error) {
        check(in_array($error->getCode(), $codes, true), "$message: unexpected error {$error->getCode()} {$error->getMessage()}");
        return;
    }
    throw new RuntimeException("$message: it was accepted");
}

function stops_with(string $text, callable $body): void
{
    try {
        $body();
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), $text), 'Unexpected message: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected it to stop with: $text");
}

/** Creates an empty throwaway database and returns a connection to it. */
function fresh_database(): mysqli
{
    $name = 'or2s_test_' . bin2hex(random_bytes(5));
    $connection = connect_database();
    $connection->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $GLOBALS['createdDatabases'][] = $name;
    $connection->select_db($name);
    return $connection;
}

/** One migrated database shared by tests that undo their own changes. */
function migrated(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = fresh_database();
        run_migrations($connection);
    }
    return $connection;
}

function rows(mysqli $connection, string $sql, array $values = []): array
{
    return db_query($sql, $values, $connection)->fetch_all(MYSQLI_ASSOC);
}

function value(mysqli $connection, string $sql, array $values = []): mixed
{
    return db_query($sql, $values, $connection)->fetch_row()[0] ?? null;
}

/** Runs $body and then undoes its changes. */
function undone(callable $body): void
{
    $connection = migrated();
    $connection->begin_transaction();
    try {
        $body($connection);
    } finally {
        $connection->rollback();
    }
}

// "php tests/run.php booking http" runs only the tests in those files.
$only = array_slice($argv, 1);
foreach (glob(__DIR__ . '/*_test.php') as $file) {
    $before = $tests;
    require $file;
    if ($only !== [] && !in_array(basename($file, '_test.php'), $only, true)) {
        $tests = $before;
    }
}

$failed = 0;
foreach ($tests as $name => $body) {
    try {
        $body();
        echo "PASS  $name\n";
    } catch (Throwable $error) {
        $failed++;
        echo "FAIL  $name\n      {$error->getMessage()} (" . basename($error->getFile()) . ":{$error->getLine()})\n";
    }
}

$cleanup = connect_database();
foreach ($createdDatabases as $name) {
    $cleanup->query("DROP DATABASE `$name`");
}

printf("\n%d passed, %d failed\n", count($tests) - $failed, $failed);
exit($failed === 0 ? 0 : 1);
