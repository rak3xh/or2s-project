<?php
declare(strict_types=1);

require_once ROOT . '/app/admin.php';
require_once ROOT . '/app/bookings.php';

/** Points the application's own functions at a migrated throwaway database. */
function use_accounts_database(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = fresh_database();
        run_migrations($connection);
    }
    return db($connection);
}

test('registration rules: name, email and password', function () {
    same(null, name_problem('Asha Rani Devi'), 'Ordinary name');
    same(null, name_problem('আশা'), 'Bengali name');
    check(name_problem('') !== null && name_problem(str_repeat('a', 81)) !== null, 'Empty and long names');
    check(name_problem('<script>') !== null && name_problem("a\nb") !== null, 'Markup and line breaks');
    same(null, email_problem('a@example.com'), 'Ordinary email');
    check(email_problem('nope') !== null && email_problem("a' OR 1=1 -- @x") !== null, 'Bad emails');
    same(null, password_problem('railway pass 1', 'railway pass 1'), 'Good password');
    check(password_problem('short', 'short') !== null, 'Short password');
    check(password_problem('aaaaaaaaaaaa', 'aaaaaaaaaaaa') !== null, 'Repeated letter');
    check(password_problem(str_repeat('abcd', 20), str_repeat('abcd', 20)) !== null, 'Longer than bcrypt reads');
    check(password_problem('railway pass 1', 'railway pass 2') !== null, 'Different passwords');
});

test('accounts store a bcrypt hash and log in only with the right password', function () {
    $c = use_accounts_database();
    $id = create_user('Asha Rani', 'asha@example.com', 'railway pass 1');
    check(str_starts_with(value($c, 'SELECT password FROM users WHERE id = ?', [$id]), '$2y$'), 'bcrypt hash');
    same(null, create_user('Other', 'ASHA@example.com', 'railway pass 1'), 'Second account with the same email');
    same('Asha Rani', check_user_login('asha@example.com', 'railway pass 1')['name'] ?? null, 'Right password');
    same(null, check_user_login('asha@example.com', 'railway pass 2'), 'Wrong password');
    same(null, check_user_login("' OR '1'='1", 'railway pass 1'), 'Injection in the email');
    same(null, check_user_login('asha.demo@example.invalid', '!'), 'Seeded account without a password');
    db_query("UPDATE users SET status = 'disabled' WHERE id = ?", [$id]);
    same(null, check_user_login('asha@example.com', 'railway pass 1'), 'Disabled account');
});

test('user and admin logins are separate', function () {
    $c = use_accounts_database();
    create_user('Passenger', 'passenger@example.com', 'railway pass 1');
    same(null, check_admin_login('passenger@example.com', 'railway pass 1'), 'Passenger at the admin login');
    db_query("INSERT INTO admin_profile (name, email, password, role) VALUES ('Owner', 'owner@example.com', ?, 'full')", [hash_password('owner pass 123')]);
    same('full', check_admin_login('owner@example.com', 'owner pass 123')['role'] ?? null, 'Owner');
    same(null, check_user_login('owner@example.com', 'owner pass 123'), 'Admin at the passenger login');
    db_query("UPDATE admin_profile SET password = ? WHERE role = 'viewer'", [hash_password('viewer pass 1')]);
    same(null, check_admin_login('admin-demo@example.invalid', 'viewer pass 1'), 'The viewer can never use the login form');
    db_query("UPDATE admin_profile SET password = '!' WHERE role = 'viewer'");
    same('viewer', demo_viewer()['role'], 'Demonstration viewer');
});

test('demo visitors are separate, fictional, temporary and cannot log in', function () {
    $c = use_accounts_database();
    $a = create_demo_visitor();
    $b = create_demo_visitor();
    check($a['id'] !== $b['id'] && $a['email'] !== $b['email'], 'Two visitors, two accounts');
    check(str_ends_with($a['name'], ' Demo') && str_ends_with($a['email'], '@example.invalid'), 'Fictional details');
    same(null, check_user_login($a['email'], '!'), 'Password login for a visitor');
    same(null, issue_reset_token($a['id'], 1), 'Reset link for a visitor');

    db_query('UPDATE users SET demo_expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$a['id']]);
    same(null, find_user($a['id']), 'Expired visitor');
    create_demo_visitor();
    same(0, value($c, 'SELECT COUNT(*) FROM users WHERE id = ?', [$a['id']]), 'Expired visitor is deleted');
    check(find_user($b['id']) !== null, 'Other visitors are left alone');
});

test('a booking can be read only by its owner', function () {
    $c = use_accounts_database();
    $a = create_demo_visitor();
    $b = create_demo_visitor();
    add_booking($c, $a['id'], '5000000001', 10);
    same('5000000001', booking_of($a['id'], '5000000001')['pnr'] ?? null, 'Owner');
    same(null, booking_of($b['id'], '5000000001'), 'Another visitor who knows the PNR');
    same([1, 0], [count(bookings_of($a['id'])), count(bookings_of($b['id']))], 'Booking lists');
});

test('reset links work once, expire, and replace earlier links', function () {
    $c = use_accounts_database();
    $id = create_user('Reset Person', 'reset@example.com', 'railway pass 1');
    $old = issue_reset_token($id, 1);
    $token = issue_reset_token($id, 1);
    same(0, value($c, 'SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]), 'The code itself is never stored');
    check(!reset_password($old, 'railway pass 2'), 'Replaced link');
    check(!reset_password('', 'railway pass 2') && !reset_password("' OR 1=1", 'railway pass 2'), 'Made-up links');
    check(reset_password($token, 'railway pass 2'), 'Current link');
    check(!reset_password($token, 'railway pass 3'), 'Second use');
    check(check_user_login('reset@example.com', 'railway pass 2') !== null, 'New password');
    same(null, check_user_login('reset@example.com', 'railway pass 1'), 'Old password');
    $late = issue_reset_token($id, 1);
    db_query('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 SECOND WHERE used_at IS NULL');
    check(!reset_password($late, 'railway pass 3'), 'Expired link');
});

test('login attempts are limited', function () {
    use_accounts_database();
    $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
    for ($i = 1; $i <= 5; $i++) {
        check(!login_is_limited('user', 'target@example.com'), "Attempt $i");
    }
    check(login_is_limited('user', 'target@example.com'), 'Sixth attempt');
    check(login_is_limited('user', 'TARGET@example.com'), 'Capital letters do not help');
    check(!login_is_limited('user', 'someone@example.com'), 'Another account');
    login_succeeded('user', 'target@example.com');
    check(!login_is_limited('user', 'target@example.com'), 'After a successful login');
});

test('sessions: hashed IDs, separate portals, expiry', function () {
    $c = use_accounts_database();
    $user = new DatabaseSessions($c, 'user');
    $admin = new DatabaseSessions($c, 'admin');
    $user->write('abc', 'secret-data');
    same('secret-data', $user->read('abc'), 'Same portal');
    same('', $admin->read('abc'), 'The same ID in the admin portal');
    check(!$admin->validateId('abc') && !$user->validateId('invented'), 'Unknown IDs');
    same(0, value($c, "SELECT COUNT(*) FROM app_sessions WHERE id = 'abc'"), 'The ID itself is never stored');
    $c->query('UPDATE app_sessions SET expires_at = NOW() - INTERVAL 1 SECOND');
    same('', $user->read('abc'), 'Expired session');
});

test('real people are hidden from the view-only admin', function () {
    $real = ['name' => 'Real Person', 'email' => 'real@example.com', 'is_demo' => 0];
    $visitor = ['name' => 'Riya Demo', 'email' => 'visitor-1@example.invalid', 'is_demo' => 1];
    $shown = user_for_display($real, ['role' => 'viewer']);
    check(!str_contains(implode(' ', $shown), 'eal'), 'Hidden from the viewer');
    same($real, user_for_display($real, ['role' => 'full']), 'Shown to the owner');
    $shown = user_for_display($visitor, ['role' => 'viewer']);
    same(['Demo visitor', 'visitor-1@example.invalid'], [$shown['name'], $shown['email']], 'A visitor shows only the generated address');
});

test('code rules: no old hashing, no request values inside SQL, no unguarded admin page', function () {
    $files = array_filter(repository_text_files(), fn ($path) => preg_match('~^(app|public|bin)/.*\.php$~', $path) === 1, ARRAY_FILTER_USE_KEY);
    check(count($files) > 20, 'Files to check');
    foreach ($files as $path => $code) {
        check(preg_match('/\b(md5|sha1|eval|extract|unserialize|shell_exec|phpinfo|var_dump|print_r)\s*\(/', $code) === 0, "Unsafe function in $path");
        check(preg_match('/(SELECT|INSERT|UPDATE|DELETE)[^;]*(\$_(GET|POST|COOKIE|REQUEST|SERVER)|\{\$_)[^;]*(FROM|SET|VALUES)/', $code) === 0, "Request value inside SQL in $path");
        check(preg_match('/(<\?=|echo)\s*\$_(GET|POST|COOKIE|SERVER)/', $code) === 0, "Unescaped request value in $path");
        if (str_starts_with($path, 'public/admin/') && !in_array(basename($path), ['login.php', 'logout.php'], true)) {
            check(str_contains($code, '$admin = require_admin();'), "$path does not require an admin");
        }
        if (str_starts_with($path, 'public/') && str_contains($code, 'method="post"')) {
            check(substr_count($code, 'method="post"') === substr_count($code, 'csrf_field()'), "A form without a CSRF token in $path");
        }
    }
});
