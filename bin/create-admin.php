<?php
declare(strict_types=1);

/**
 * Creates the owner's full-access admin account from ADMIN_EMAIL and ADMIN_PASSWORD,
 * or resets its password. Does nothing when ADMIN_PASSWORD is not set.
 */
require __DIR__ . '/../app/database.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$email = env_value('ADMIN_EMAIL');
$password = env_value('ADMIN_PASSWORD');

if ($password === null) {
    echo "ADMIN_PASSWORD is not set, so admin accounts were left alone.\n";
    exit(0);
}
if ($email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "ADMIN_EMAIL is missing or is not an email address.\n");
    exit(1);
}
// bcrypt ignores everything after 72 bytes.
if (strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "ADMIN_PASSWORD must be 12 to 72 characters long.\n");
    exit(1);
}

try {
    db_query(
        "INSERT INTO admin_profile (name, email, password, role, status)
         VALUES ('Site owner', ?, ?, 'full', 1) AS new
         ON DUPLICATE KEY UPDATE password = new.password, role = 'full', status = 1",
        [$email, password_hash($password, PASSWORD_BCRYPT)]
    );
    echo "Admin account is ready.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Admin account could not be saved (error ' . $error->getCode() . ").\n");
    exit(1);
}
