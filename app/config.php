<?php
declare(strict_types=1);

/**
 * Settings come from environment variables only. Names are listed in .env.example.
 */
function env_value(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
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

configure_runtime();
