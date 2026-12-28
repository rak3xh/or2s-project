<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

const SESSION_IDLE_SECONDS = ['user' => 7200, 'admin' => 3600];
const SESSION_MAXIMUM_SECONDS = 43200;

/**
 * Keeps sessions in MySQL, so they survive deployments. Only a hash of each session ID is stored,
 * and the hash includes the portal, so a passenger session can never be used as an admin session.
 */
final class DatabaseSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private readonly mysqli $connection, private readonly string $portal)
    {
    }

    private function key(string $id): string
    {
        return hash('sha256', $this->portal . '|' . $id);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function validateId(string $id): bool
    {
        return db_query('SELECT 1 FROM app_sessions WHERE id = ? AND expires_at > NOW()', [$this->key($id)], $this->connection)->num_rows === 1;
    }

    public function read(string $id): string
    {
        $row = db_query('SELECT data FROM app_sessions WHERE id = ? AND expires_at > NOW()', [$this->key($id)], $this->connection)->fetch_row();
        return $row[0] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        db_query(
            'INSERT INTO app_sessions (id, data, expires_at) VALUES (?, ?, NOW() + INTERVAL ? SECOND) AS new
             ON DUPLICATE KEY UPDATE data = new.data, expires_at = new.expires_at',
            [$this->key($id), $data, SESSION_IDLE_SECONDS[$this->portal]],
            $this->connection
        );
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    public function destroy(string $id): bool
    {
        db_query('DELETE FROM app_sessions WHERE id = ?', [$this->key($id)], $this->connection);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        db_query('DELETE FROM app_sessions WHERE expires_at < NOW()', [], $this->connection);
        return $this->connection->affected_rows;
    }
}

/** Starts the session for one portal: 'user' or 'admin'. Each has its own cookie. */
function start_session(string $portal): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // __Host- cookies are refused by browsers unless they are secure and belong to this exact site.
    session_name((is_production() ? '__Host-' : '') . 'or2s_' . $portal);
    session_set_cookie_params(['path' => '/', 'secure' => is_production(), 'httponly' => true, 'samesite' => 'Lax']);
    session_set_save_handler(new DatabaseSessions(db(), $portal), true);
    session_cache_limiter('');
    header('Cache-Control: no-store');
    session_start();

    $_SESSION['started'] ??= time();
    if (time() - $_SESSION['started'] > SESSION_MAXIMUM_SECONDS) {
        $_SESSION = ['started' => time()];
        session_regenerate_id(true);
    }
}

/** Signs an account in under a new session ID, so an ID known beforehand is useless. */
function begin_signed_in_session(int $accountId, string $passwordHash): void
{
    session_regenerate_id(true);
    $_SESSION = ['started' => time(), 'account' => $accountId, 'credential' => credential_mark($passwordHash)]
        + array_intersect_key($_SESSION, ['return_to' => true]);
}

function end_session(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Changes whenever the password does, which signs out every other session of that account. */
function credential_mark(string $passwordHash): string
{
    return hash('sha256', 'session|' . $passwordHash);
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/**
 * True when this request submits a form, after proving that the form came from this site.
 * Every page that changes anything must go through here.
 */
function form_submitted(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return false;
    }
    if (!hash_equals($_SESSION['csrf'] ?? random_bytes(8), posted('csrf'))) {
        stop_with(403, t('This form has expired'), t('Go back, reload the page and send the form again.'));
    }
    return true;
}

/** One submitted text value. Anything that is not text becomes an empty string. */
function posted(string $name): string
{
    return text_value($_POST[$name] ?? '');
}

/** One value from the page address, with the same care. */
function asked(string $name): string
{
    return trim(text_value($_GET[$name] ?? ''));
}

function text_value(mixed $value): string
{
    return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function take_flash(): ?string
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $message;
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function stop_with(int $status, string $heading, string $message): never
{
    require_once __DIR__ . '/layout.php';
    http_response_code($status);
    page_start($heading);
    echo '<main id="main" class="wrap notice-page"><h1>' . e($heading) . '</h1><p>' . e($message)
        . '</p><p><a class="button" href="/">' . t('Go to the home page') . '</a></p></main>';
    page_end();
    exit;
}
