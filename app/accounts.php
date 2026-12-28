<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/limits.php';

const PASSWORD_MINIMUM = 10;
const PASSWORD_MAXIMUM_BYTES = 72; // bcrypt ignores anything longer
const RESET_LINK_HOURS = 24;
const DEMO_HOURS = 24;
const DEMO_VISITOR_LIMIT = 500;
const TOO_MANY = 'Too many attempts. Wait 15 minutes and try again.';

function clean_name(string $name): string
{
    return trim(preg_replace('/\s+/u', ' ', $name));
}

function name_problem(string $name): ?string
{
    if ($name === '' || mb_strlen($name) > 80) {
        return t('Enter your name, up to 80 characters.');
    }
    return preg_match('/[\p{C}<>]/u', $name) === 1 ? t('Use letters, spaces and ordinary punctuation in your name.') : null;
}

function email_problem(string $email): ?string
{
    return strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ? t('Enter an email address like name@example.com.') : null;
}

function password_problem(string $password, string $repeated, string $email = ''): ?string
{
    if (mb_strlen($password) < PASSWORD_MINIMUM) {
        return t('Use at least %d characters.', PASSWORD_MINIMUM);
    }
    if (strlen($password) > PASSWORD_MAXIMUM_BYTES) {
        return t('Use a shorter password, up to %d characters.', PASSWORD_MAXIMUM_BYTES);
    }
    if ($email !== '' && strcasecmp($password, $email) === 0) {
        return t("Don't use your email address as your password.");
    }
    if (count(array_unique(mb_str_split($password))) < 4) {
        return t('Use a password with more variety.');
    }
    return hash_equals($password, $repeated) ? null : t("The two passwords don't match.");
}

function hash_password(#[SensitiveParameter] string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT);
}

/** Checks a password. Takes the same time whether or not the account exists. */
function password_matches(#[SensitiveParameter] string $password, ?string $hash): bool
{
    static $unused = null;
    if ($hash === null || !str_starts_with($hash, '$2y$')) {
        $unused ??= hash_password('no account uses this');
        password_verify($password, $unused);
        return false;
    }
    return password_verify($password, $hash);
}

/** Creates an account and returns its ID, or null when the email is already registered. */
function create_user(string $name, string $email, #[SensitiveParameter] string $password): ?int
{
    try {
        db_query("INSERT INTO users (f_name, l_name, email, password) VALUES (?, '', ?, ?)", [$name, $email, hash_password($password)]);
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            return null;
        }
        throw $error;
    }
    return db()->insert_id;
}

function find_user(int $id): ?array
{
    return db_query(
        "SELECT id, TRIM(CONCAT(f_name, ' ', l_name)) AS name, email, password, is_demo, demo_expires_at
           FROM users WHERE id = ? AND status = 'active' AND (is_demo = FALSE OR demo_expires_at > NOW())",
        [$id]
    )->fetch_assoc();
}

/** Returns the user when the email and password are right and the account is active. */
function check_user_login(string $email, #[SensitiveParameter] string $password): ?array
{
    $row = db_query('SELECT id, password FROM users WHERE email = ? AND is_demo = FALSE', [$email])->fetch_assoc();
    return password_matches($password, $row['password'] ?? null) ? find_user($row['id']) : null;
}

function sign_in_user(array $user): void
{
    begin_signed_in_session((int) $user['id'], $user['password']);
    db_query('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
}

/** The signed-in user, read again on every request so that changes take effect at once. */
function current_user(): ?array
{
    start_session('user');
    static $user = false;
    if ($user === false) {
        $user = isset($_SESSION['account']) ? find_user($_SESSION['account']) : null;
        if ($user !== null && !hash_equals(credential_mark($user['password']), $_SESSION['credential'] ?? '')) {
            $user = null;
        }
        if ($user === null && isset($_SESSION['account'])) {
            end_session();
            flash(t('You have been signed out. Please log in again.'));
        }
    }
    return $user;
}

/** Sends strangers to the login page, and remembers which page of this site they wanted. */
function require_user(): array
{
    $user = current_user();
    if ($user === null) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('~^/[a-z-]+\.php(\?[\w=&.%+-]*)?$~', $_SERVER['REQUEST_URI']) === 1) {
            $_SESSION['return_to'] = $_SERVER['REQUEST_URI'];
        }
        redirect('/login.php');
    }
    return $user;
}

/** Where to go after logging in: the page asked for earlier, or the home page. */
function landing_page(): string
{
    $page = $_SESSION['return_to'] ?? '/';
    unset($_SESSION['return_to']);
    return $page;
}

/**
 * Creates a private, fictional visitor account that lasts one day. Returns null when too many exist.
 * Expired visitors are removed first; their bookings go with them and their seats become free.
 */
function create_demo_visitor(): ?array
{
    db_query('DELETE FROM users WHERE is_demo = TRUE AND demo_expires_at < NOW()');
    if (db_query('SELECT COUNT(*) FROM users WHERE is_demo = TRUE')->fetch_row()[0] >= DEMO_VISITOR_LIMIT) {
        return null;
    }
    $names = ['Aarav Demo', 'Diya Demo', 'Ishaan Demo', 'Kavya Demo', 'Meera Demo', 'Nikhil Demo', 'Riya Demo', 'Tara Demo'];
    db_query(
        "INSERT INTO users (f_name, l_name, email, password, is_demo, demo_expires_at)
         VALUES (?, '', ?, '!', TRUE, NOW() + INTERVAL ? HOUR)",
        [$names[array_rand($names)], 'visitor-' . bin2hex(random_bytes(5)) . '@example.invalid', DEMO_HOURS]
    );
    return find_user(db()->insert_id);
}

function change_user_password(int $userId, #[SensitiveParameter] string $password): string
{
    $hash = hash_password($password);
    db_query('UPDATE users SET password = ? WHERE id = ?', [$hash, $userId]);
    db_query('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$userId]);
    return $hash;
}

/** Issues a reset link token. Only its hash is stored, and any earlier link stops working. */
function issue_reset_token(int $userId, int $adminId): ?string
{
    $user = find_user($userId);
    if ($user === null || $user['is_demo']) {
        return null;
    }
    $token = bin2hex(random_bytes(32));
    db_query('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$userId]);
    db_query(
        'INSERT INTO password_resets (token_hash, user_id, created_by_admin_id, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? HOUR)',
        [hash('sha256', $token), $userId, $adminId, RESET_LINK_HOURS]
    );
    return $token;
}

function reset_token_user(#[SensitiveParameter] string $token): ?array
{
    $id = db_query(
        'SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
        [hash('sha256', $token)]
    )->fetch_row()[0] ?? null;
    return $id === null ? null : find_user($id);
}

/** Uses a reset token once. Two people using it at the same moment cannot both succeed. */
function reset_password(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): bool
{
    $user = reset_token_user($token);
    if ($user === null) {
        return false;
    }
    db_query('UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)]);
    if (db()->affected_rows !== 1) {
        return false;
    }
    change_user_password((int) $user['id'], $password);
    return true;
}
