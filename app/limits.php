<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

/** Railway sets X-Real-IP to the visitor's address; elsewhere the direct address is used. */
function visitor_address(): string
{
    $address = $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($address, FILTER_VALIDATE_IP) === false ? ($_SERVER['REMOTE_ADDR'] ?? '') : $address;
}

function limit_key(string $action, string $subject): string
{
    return hash('sha256', $action . '|' . mb_strtolower($subject));
}

/**
 * Counts this attempt first and then compares, so that many attempts sent at once cannot slip through.
 */
function too_many_attempts(string $action, string $subject, int $allowed, int $minutes): bool
{
    $key = limit_key($action, $subject);
    db_query('INSERT INTO login_attempts (attempt_key) VALUES (?)', [$key]);
    $count = db_query(
        'SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND attempted_at > NOW() - INTERVAL ? MINUTE',
        [$key, $minutes]
    )->fetch_row()[0];
    if (random_int(1, 50) === 1) {
        db_query('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }
    return $count > $allowed;
}

function forget_attempts(string $action, string $subject): void
{
    db_query('DELETE FROM login_attempts WHERE attempt_key = ?', [limit_key($action, $subject)]);
}

/** Limits password guessing per account and address, per account, and per address. */
function login_is_limited(string $portal, string $email): bool
{
    $address = visitor_address();
    $limited = [
        too_many_attempts("$portal-login-pair", "$email|$address", 5, 15),
        too_many_attempts("$portal-login-account", $email, 30, 15),
        too_many_attempts("$portal-login-address", $address, 40, 15),
    ];
    return in_array(true, $limited, true);
}

function login_succeeded(string $portal, string $email): void
{
    forget_attempts("$portal-login-pair", $email . '|' . visitor_address());
    forget_attempts("$portal-login-account", $email);
}
