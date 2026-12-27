<?php
declare(strict_types=1);

/** A browser with its own cookies, talking to the running website named by HTTP_BASE. */
final class Browser
{
    public array $cookies = [];
    public int $status = 0;
    public string $headers = '';
    public string $body = '';
    public string $location = '';

    public function get(string $path): self
    {
        return $this->send($path, null);
    }

    /** Opens a page, takes its form token, and submits $values to $target (or the same page). */
    public function submit(string $page, array $values, ?string $target = null): self
    {
        $this->get($page);
        return $this->send($target ?? $page, $values + ['csrf' => $this->token()]);
    }

    public function token(): string
    {
        return preg_match('/name="csrf" value="([0-9a-f]{64})"/', $this->body, $match) === 1 ? $match[1] : '';
    }

    public function send(string $path, ?array $post): self
    {
        $curl = curl_init(env_value('HTTP_BASE') . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20, CURLOPT_PATH_AS_IS => true,
            CURLOPT_COOKIE => implode('; ', array_map(fn ($name, $value) => "$name=$value", array_keys($this->cookies), $this->cookies)),
        ]);
        if ($post !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $response = curl_exec($curl);
        check($response !== false, 'No answer: ' . curl_error($curl));
        $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $this->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $this->headers = substr($response, 0, $size);
        $this->body = substr($response, $size);
        $this->location = preg_match('/^Location: (\S+)/mi', $this->headers, $match) === 1 ? $match[1] : '';
        preg_match_all('/^Set-Cookie: ([^=]+)=([^;\s]*)/mi', $this->headers, $set, PREG_SET_ORDER);
        foreach ($set as [, $name, $value]) {
            $this->cookies[$name] = $value;
        }
        return $this;
    }
}

/** @return array{int, string, string} status, headers, body */
function fetch(string $path): array
{
    $browser = (new Browser())->get($path);
    return [$browser->status, strtolower($browser->headers), $browser->body];
}

if (env_value('HTTP_BASE') === null) {
    echo "SKIP  website checks (HTTP_BASE is not set)\n";
    return;
}

/** The website's own database, used to prepare accounts and to check results. */
function site(): mysqli
{
    static $connection = null;
    $connection ??= connect_database();
    // Every test arrives from one address, so clear the counters.
    $connection->query('DELETE FROM login_attempts');
    return $connection;
}

function visitor(): Browser
{
    site();
    $browser = (new Browser())->submit('/', [], '/demo.php');
    same('/account.php', $browser->location, 'Where the demo starts');
    return $browser;
}

function viewer(): Browser
{
    site();
    $browser = (new Browser())->submit('/admin/login.php', ['action' => 'demo']);
    same('/admin/', $browser->location, 'Where the admin demo starts');
    return $browser;
}

/** Signs in as a full admin whose account exists only for this test run. */
function owner(): Browser
{
    static $login = null;
    if ($login === null) {
        $login = ['email' => 'owner-' . bin2hex(random_bytes(4)) . '@example.com', 'password' => bin2hex(random_bytes(12))];
        db_query("INSERT INTO admin_profile (name, email, password, role) VALUES ('Test owner', ?, ?, 'full')",
            [$login['email'], password_hash($login['password'], PASSWORD_BCRYPT)], site());
    }
    site();
    $browser = (new Browser())->submit('/admin/login.php', $login);
    same('/admin/', $browser->location, 'Where the owner arrives');
    return $browser;
}

/** Registers a new person and returns their browser and login. */
function registered(string $name = 'Web Tester'): array
{
    site();
    $login = ['email' => 'web-' . bin2hex(random_bytes(4)) . '@example.com', 'password' => bin2hex(random_bytes(8))];
    $browser = (new Browser())->submit('/register.php', ['name' => $name, 'repeat' => $login['password'], 'website' => ''] + $login);
    same('/account.php', $browser->location, 'Where registration ends');
    return [$browser, $login];
}

test('health check reports a working database without details', function () {
    [$status, , $body] = fetch('/health.php');
    same(200, $status, 'Status');
    same(['status' => 'ok', 'php' => 'ok', 'database' => 'ok'], json_decode($body, true), 'Body');
});

test('the design system page loads with live demonstration data and its label', function () {
    [$status, , $body] = fetch('/design-system.php');
    same(200, $status, 'Status');
    check(str_contains($body, 'Fictional demonstration data'), 'Demonstration label');
    check(str_contains($body, 'Samarsata SF Express'), 'A train from the database');
    check(!str_contains($body, '<b>Warning') && !str_contains($body, 'Fatal error'), 'PHP errors on the page');
    preg_match_all('~(?:href|src)="(/assets/[^"#]+)~', $body, $assets);
    check(count($assets[1]) >= 3, 'Linked assets');
    foreach (array_unique($assets[1]) as $asset) {
        same(200, fetch($asset)[0], "Status of $asset");
    }
});

test('register, log out, log in, and stay logged in', function () {
    [$browser, $login] = registered();
    check(str_contains($browser->get('/account.php')->body, $login['email']), 'Account page');
    $browser->submit('/account.php', [], '/logout.php');
    same('/login.php', $browser->get('/account.php')->location, 'After logging out');
    same('/account.php', $browser->submit('/login.php', $login)->location, 'After logging in');
    same(200, $browser->get('/account.php')->status, 'Account page after logging in');
});

test('registration explains mistakes and keeps what was typed, safely', function () {
    site();
    $browser = (new Browser())->submit('/register.php', ['name' => '"><script>alert(1)</script>', 'email' => 'nope', 'password' => 'short', 'repeat' => 'short']);
    same(422, $browser->status, 'Status');
    same(3, substr_count($browser->body, 'class="field-error"'), 'Marked fields');
    check(!str_contains($browser->body, '<script>alert'), 'Typed markup must be escaped');
    check(!str_contains($browser->body, 'value="short"'), 'Passwords are never sent back');
    [, $login] = registered();
    $again = (new Browser())->submit('/register.php', ['name' => 'Second', 'repeat' => $login['password']] + $login);
    check(str_contains($again->body, 'already has an account'), 'Repeated email');
});

test('automated registration is refused', function () {
    site();
    $robot = (new Browser())->submit('/register.php', ['name' => 'Bot', 'email' => 'bot@example.com', 'password' => 'railway pass 1', 'repeat' => 'railway pass 1', 'website' => 'http://spam.example']);
    same(422, $robot->status, 'Status');
    same(0, value(site(), "SELECT COUNT(*) FROM users WHERE email = 'bot@example.com'"), 'Accounts created');
});

test('forms without a valid token are refused', function () {
    site();
    foreach (['/login.php', '/register.php', '/demo.php', '/logout.php', '/admin/login.php'] as $page) {
        same(403, (new Browser())->send($page, ['email' => 'a@example.com', 'password' => 'x', 'csrf' => ''])->status, "$page without a token");
    }
    [$victim, $login] = registered();
    $attacker = (new Browser())->get('/login.php');
    same(403, $victim->send('/account.php', ['action' => 'name', 'name' => 'Changed', 'csrf' => $attacker->token()])->status, "Another session's token");
    same('Web Tester', value(site(), 'SELECT f_name FROM users WHERE email = ?', [$login['email']]), 'Name');
});

test('login: injection fails, guessing is limited, the reason stays vague', function () {
    [, $login] = registered();
    $browser = new Browser();
    $browser->submit('/login.php', ['email' => "' OR '1'='1' -- ", 'password' => 'x']);
    same(422, $browser->status, 'Injection attempt');
    $unknown = $browser->submit('/login.php', ['email' => 'nobody@example.com', 'password' => 'x'])->body;
    $wrong = $browser->submit('/login.php', ['email' => $login['email'], 'password' => 'x'])->body;
    foreach ([$unknown, $wrong] as $body) {
        check(str_contains($body, 'match an active account'), 'Same message for both');
    }
    for ($i = 0; $i < 5; $i++) {
        $browser->submit('/login.php', ['email' => $login['email'], 'password' => "guess $i"]);
    }
    same(429, $browser->status, 'Sixth wrong guess');
    same(429, $browser->submit('/login.php', $login)->status, 'Even the right password has to wait');
});

test('the session ID changes at login and an invented ID is not accepted', function () {
    [, $login] = registered();
    $browser = (new Browser())->get('/login.php');
    $name = array_key_first($browser->cookies);
    $before = $browser->cookies[$name];
    $browser->submit('/login.php', $login);
    check($browser->cookies[$name] !== $before, 'New ID after login');
    $old = new Browser();
    $old->cookies = [$name => $before];
    same('/login.php', $old->get('/account.php')->location, 'The earlier ID');
    $planted = new Browser();
    $planted->cookies = [$name => 'planted0123456789planted01234567'];
    check($planted->get('/login.php')->cookies[$name] !== 'planted0123456789planted01234567', 'Planted ID is replaced');
    check(preg_match('/Set-Cookie:.*HttpOnly.*SameSite=Lax/i', $planted->headers) === 1, 'Cookie protection');
});

test('changing a password logs out other devices', function () {
    [$phone, $login] = registered();
    $laptop = (new Browser())->submit('/login.php', $login);
    $phone->submit('/account.php', ['action' => 'password', 'current' => 'wrong one', 'password' => 'another pass 9', 'repeat' => 'another pass 9']);
    same(422, $phone->status, 'Wrong current password');
    $phone->submit('/account.php', ['action' => 'password', 'current' => $login['password'], 'password' => 'another pass 9', 'repeat' => 'another pass 9']);
    same(200, $phone->get('/account.php')->status, 'This device');
    same('/login.php', $laptop->get('/account.php')->location, 'The other device');
});

test('demo visitors get their own accounts, which end when they leave', function () {
    [$a, $b] = [visitor(), visitor()];
    $email = fn (Browser $x) => preg_match('/exploring as ([^,]+),/', $x->get('/account.php')->body, $m) === 1 ? $m[1] : '';
    check($email($a) !== '' && $email($b) !== '', 'Both see the demo notice');
    $count = fn () => value(site(), 'SELECT COUNT(*) FROM users WHERE is_demo');
    $before = $count();
    $a->submit('/account.php', ['action' => 'name', 'name' => 'Only Mine']);
    check(str_contains($a->get('/account.php')->body, 'Only Mine'), 'Own change is visible');
    check(!str_contains($b->get('/account.php')->body, 'Only Mine'), 'The other visitor does not see it');
    $a->submit('/account.php', [], '/logout.php');
    same($before - 1, $count(), 'The account is deleted');
    same(200, $b->get('/account.php')->status, 'The other visitor continues');
    same('/admin/login.php', $b->get('/admin/users.php')->location, 'Visitors have no admin access');
});

test('every admin page sends strangers and passengers to the admin login', function () {
    [$passenger] = registered();
    foreach (glob(ROOT . '/public/admin/*.php') as $file) {
        $path = '/admin/' . basename($file);
        if ($path !== '/admin/login.php') {
            same('/admin/login.php', (new Browser())->get($path)->location, "Stranger at $path");
            same('/admin/login.php', $passenger->get($path)->location, "Passenger at $path");
        }
    }
    // A passenger's session ID placed in the admin cookie must not open the admin portal.
    [$name, $id] = [array_key_first($passenger->cookies), current($passenger->cookies)];
    $forged = new Browser();
    $forged->cookies = [str_replace('user', 'admin', $name) => $id];
    same('/admin/login.php', $forged->get('/admin/')->location, 'Passenger session as admin');
});

test('the view-only admin sees pages but cannot change anything', function () {
    [, $login] = registered('Private Person');
    $id = value(site(), 'SELECT id FROM users WHERE email = ?', [$login['email']]);
    $viewer = viewer();
    foreach (['/admin/', '/admin/users.php', '/admin/account.php'] as $page) {
        same(200, $viewer->get($page)->status, $page);
        check(str_contains($viewer->body, 'View-only demonstration'), "Notice on $page");
    }
    $viewer->get('/admin/users.php');
    check(!str_contains($viewer->body, $login['email']) && !str_contains($viewer->body, 'Private Person'), 'Real details are hidden');
    check(!str_contains($viewer->get('/admin/users.php?q=' . urlencode($login['email']))->body, 'Registered</td>'), 'Search does not reveal them');
    $visitor = visitor()->submit('/account.php', ['action' => 'name', 'name' => 'Typed By Visitor']);
    check(!str_contains($viewer->get('/admin/users.php')->body, 'Typed By Visitor'), 'A name typed by a visitor is hidden');
    check(!str_contains($viewer->get('/admin/users.php?q=Typed')->body, 'visitor-'), 'Search does not reveal a visitor name');
    foreach ([['user' => $id, 'action' => 'disabled'], ['user' => $id, 'action' => 'reset']] as $change) {
        same(403, $viewer->submit('/admin/users.php', $change)->status, "Sending {$change['action']} directly");
    }
    same(403, $viewer->submit('/admin/account.php', ['current' => '!', 'password' => 'railway pass 1', 'repeat' => 'railway pass 1'])->status, 'Changing the password');
    same('active', value(site(), 'SELECT status FROM users WHERE id = ?', [$id]), 'Account status');
    same(0, value(site(), 'SELECT COUNT(*) FROM password_resets WHERE user_id = ?', [$id]), 'Reset links');
});

test('the owner can issue a reset link that works once, and can disable accounts', function () {
    [$person, $login] = registered('Forgetful Person');
    $id = value(site(), 'SELECT id FROM users WHERE email = ?', [$login['email']]);
    $owner = owner();
    check(str_contains($owner->get('/admin/users.php')->body, $login['email']), 'The owner sees real accounts');
    $owner->submit('/admin/users.php', ['user' => $id, 'action' => 'reset']);
    check(preg_match('~(/reset-password\.php\?token=[0-9a-f]{64})~', $owner->body, $match) === 1, 'Link is shown');
    $new = ['password' => 'brand new pass 7', 'repeat' => 'brand new pass 7'];
    same('/login.php', (new Browser())->submit($match[1], $new)->location, 'Link is used');
    same(410, (new Browser())->get($match[1])->status, 'Link is used again');
    same('/login.php', $person->get('/account.php')->location, 'Old session after the reset');
    $person = (new Browser())->submit('/login.php', ['email' => $login['email'], 'password' => $new['password']]);
    same('/account.php', $person->location, 'New password');
    $owner->submit('/admin/users.php', ['user' => $id, 'action' => 'disabled']);
    same('/login.php', $person->get('/account.php')->location, 'Disabled person');
});

// The remaining checks are about Apache's own rules.
if (!str_contains(fetch('/health.php')[1], 'server: apache')) {
    echo "SKIP  Apache rules (this copy of the website is not running in the Docker image)\n";
    return;
}

test('private files cannot be requested', function () {
    foreach (['/.env', '/../.env.example', '/app/config.php', '/bin/migrate.php', '/database/migrations/001_baseline.sql',
        '/User/db/or2s.sql', '/User/index.php', '/Admin/index.php', '/Dockerfile', '/.git/config'] as $path) {
        check(in_array(fetch($path)[0], [400, 403, 404], true), "$path should not be served");
    }
    check(in_array(fetch('/assets/')[0], [403, 404], true), 'Folder listings should be off');
});

test('responses carry security headers and hide versions', function () {
    [, $headers] = fetch('/design-system.php');
    foreach (['content-security-policy:', 'x-content-type-options: nosniff', 'referrer-policy:'] as $expected) {
        check(str_contains($headers, $expected), "Missing header $expected");
    }
    check(!str_contains($headers, 'x-powered-by'), 'PHP version is hidden');
    check(preg_match('~server: apache/\d~', $headers) === 0, 'Apache version is hidden');
});
