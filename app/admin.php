<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts.php';

language('en');

function find_admin(int $id): ?array
{
    return db_query('SELECT id, name, email, password, role FROM admin_profile WHERE id = ? AND status = 1', [$id])->fetch_assoc();
}

/** Only full admins have a password. The demonstration viewer signs in through its own button. */
function check_admin_login(string $email, #[SensitiveParameter] string $password): ?array
{
    $row = db_query("SELECT id, password FROM admin_profile WHERE email = ? AND role = 'full'", [$email])->fetch_assoc();
    return password_matches($password, $row['password'] ?? null) ? find_admin($row['id']) : null;
}

function demo_viewer(): ?array
{
    return db_query("SELECT id, name, email, password, role FROM admin_profile WHERE role = 'viewer' AND status = 1 LIMIT 1")->fetch_assoc();
}

function sign_in_admin(array $admin): void
{
    begin_signed_in_session((int) $admin['id'], $admin['password']);
    db_query('UPDATE admin_profile SET last_login_at = NOW() WHERE id = ?', [$admin['id']]);
}

function current_admin(): ?array
{
    start_session('admin');
    $admin = isset($_SESSION['account']) ? find_admin($_SESSION['account']) : null;
    if ($admin === null || !hash_equals(credential_mark($admin['password']), $_SESSION['credential'] ?? '')) {
        return null;
    }
    return $admin;
}

/**
 * First line of every admin page. Sends strangers to the login page.
 *
 * View-only visitors are stopped twice: any submitted form is refused here, and their database
 * connection is replaced by one on which MySQL itself refuses every change. The session keeps
 * its own earlier connection.
 */
function require_admin(): array
{
    $admin = current_admin() ?? redirect('/admin/login.php');
    if ($admin['role'] !== 'full') {
        $readOnly = connect_database();
        make_read_only($readOnly);
        db($readOnly);
        if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
            stop_with(403, 'View-only demonstration', 'This account can look at everything but cannot change anything.');
        }
    }
    return $admin;
}

/**
 * Hides from view-only visitors everything a person typed. Visitors may have entered their own
 * name, so demo accounts show only their generated address.
 */
function user_for_display(array $user, array $admin): array
{
    if ($admin['role'] !== 'full') {
        $user['name'] = $user['is_demo'] ? 'Demo visitor' : 'Hidden';
        if (!str_ends_with($user['email'], '@example.invalid')) {
            $user['email'] = 'Hidden';
        }
    }
    return $user;
}
