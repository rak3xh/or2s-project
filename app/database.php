<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Opens a connection, retrying briefly because a sleeping database needs a few seconds to wake.
 */
function connect_database(int $attempts = 6): mysqli
{
    $host = env_value('DB_HOST');
    $name = env_value('DB_NAME');
    $user = env_value('DB_USER');
    if ($host === null || $name === null || $user === null) {
        throw new RuntimeException('Database settings are missing. See .env.example.');
    }

    for ($attempt = 1; ; $attempt++) {
        try {
            $connection = mysqli_init();
            $connection->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
            $connection->real_connect(
                $host,
                $user,
                env_value('DB_PASSWORD', ''),
                $name,
                (int) env_value('DB_PORT', '3306')
            );
            $connection->set_charset('utf8mb4');
            $connection->query("SET time_zone = '+05:30'");
            return $connection;
        } catch (mysqli_sql_exception $error) {
            // 1044, 1045 and 1049 mean wrong settings; waiting will not help.
            if ($attempt >= $attempts || in_array($error->getCode(), [1044, 1045, 1049], true)) {
                throw $error;
            }
            usleep(min(250_000 * 2 ** ($attempt - 1), 2_000_000));
        }
    }
}

/** The connection shared by one request. Passing a connection replaces it. */
function db(?mysqli $replacement = null): mysqli
{
    static $connection = null;
    if ($replacement !== null) {
        $connection = $replacement;
    }
    return $connection ??= connect_database();
}

/**
 * Runs one prepared statement. Values must always be passed in $values, never joined into $sql.
 */
function db_query(string $sql, array $values = [], ?mysqli $connection = null): mysqli_result|bool
{
    return ($connection ?? db())->execute_query($sql, $values);
}

/**
 * Makes MySQL itself refuse every change on this connection.
 * Used for the view-only admin demonstration, so a missed check in PHP cannot alter data.
 */
function make_read_only(mysqli $connection): void
{
    $connection->query('SET SESSION TRANSACTION READ ONLY');
}
