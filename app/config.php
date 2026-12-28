<?php
declare(strict_types=1);

require_once __DIR__ . '/language.php';

/**
 * Settings come from environment variables. For local development only, an ignored .env file in
 * the project folder may supply them; real environment variables always win.
 */
function env_value(string $name, ?string $default = null): ?string
{
    static $file = null;
    $file ??= is_file(__DIR__ . '/../.env') ? read_env_file(__DIR__ . '/../.env') : [];
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $file[$name] ?? '';
    }
    return $value === '' ? $default : $value;
}

/** @return array<string, string> */
function read_env_file(string $path): array
{
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $match) === 1) {
            $values[$match[1]] = preg_replace('/^(["\'])(.*)\1$/', '$2', $match[2]);
        }
    }
    return $values;
}

function is_production(): bool
{
    // Anything that is not explicitly development is treated as production.
    return env_value('APP_ENV', 'production') !== 'development';
}

function configure_runtime(): void
{
    error_reporting(E_ALL);
    ini_set('display_errors', is_production() ? '0' : '1');
    ini_set('log_errors', '1');
    date_default_timezone_set(env_value('APP_TIMEZONE', 'Asia/Kolkata'));
}

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Logs what failed without any values, and shows visitors a plain page. */
function report_failure(Throwable $error): void
{
    error_log(sprintf('%s (code %s) at %s:%d', $error::class, $error->getCode(), basename($error->getFile()), $error->getLine()));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Stopped by an error. See the log.\n");
        exit(1);
    }
    // 2002, 2006 and 2013: the database is asleep, restarting or unreachable.
    $waking = $error instanceof mysqli_sql_exception && in_array($error->getCode(), [2002, 2006, 2013], true);
    if (!headers_sent()) {
        http_response_code($waking ? 503 : 500);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        $waking && header('Retry-After: 10');
    }
    $message = $waking
        ? 'The database is waking up. Please reload this page in a few seconds.'
        : 'Something went wrong on our side. Please go back and try again.';
    echo '<!DOCTYPE html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        . '<title>Or2S</title><link rel="stylesheet" href="/assets/css/or2s.css"><main class="wrap spec"><h1>One moment</h1><p>'
        . $message . '</p><p><a href="/">Go to the home page</a></p></main></html>';
    exit(1);
}

configure_runtime();
set_exception_handler('report_failure');
