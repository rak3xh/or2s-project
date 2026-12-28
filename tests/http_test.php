<?php
declare(strict_types=1);

require_once ROOT . '/app/manage.php';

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
    same('/', $browser->location, 'Where the demo starts');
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
    same('/', $browser->location, 'Where registration ends');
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
    same('/account.php', $browser->submit('/login.php', $login)->location, 'Back to the page asked for');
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
    foreach (['/admin/', '/admin/users.php', '/admin/account.php', '/admin/trains.php', '/admin/train.php?id=1', '/admin/timetable.php', '/admin/timetable.php?train=1', '/admin/fares.php',
        '/admin/stations.php', '/admin/station.php?id=1', '/admin/bookings.php', '/admin/messages.php', '/admin/activity.php'] as $page) {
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
    same('/', $person->location, 'New password');
    $owner->submit('/admin/users.php', ['user' => $id, 'action' => 'disabled']);
    same('/login.php', $person->get('/account.php')->location, 'Disabled person');
});

// The remaining checks are about Apache's own rules.
/** The address that starts booking the first Adra to Kharagpur train with this class. */
function booking_link(int $daysAhead, string $class = 'SL'): string
{
    $date = (new DateTimeImmutable("today +$daysAhead days"))->format('Y-m-d');
    $results = (new Browser())->get("/search.php?from=ADRA&to=KGP&date=$date&class=$class&quota=1");
    check(preg_match('~href="(/book\.php\?[^"]*class=' . $class . '[^"]*)"~', $results->body, $match) === 1, 'A class to book');
    return html_entity_decode($match[1]);
}

/** Goes from passengers to the payment page and returns its address. $seat picks a seat by its place among the free ones. */
function to_payment(Browser $browser, string $link, ?int $seat = null): string
{
    $browser->submit($link, ['action' => 'continue', 'quota' => 1, 'passengers' => [['name' => 'Asha Demo', 'age' => '30', 'gender' => 'Female', 'berth' => '0']]]);
    $seats = $browser->location;
    check(str_starts_with($seats, '/seats.php?draft='), "Seat page, got {$browser->status} $seats");
    preg_match_all('/name="seats\[\]" value="(\d+)"[^>]*?( disabled| checked)?>/', $browser->get($seats)->body, $found, PREG_SET_ORDER);
    $free = array_values(array_filter($found, fn ($one) => ($one[2] ?? '') !== ' disabled'));
    $browser->submit($seats, ['seats' => [$free[$seat ?? 0][1]]]);
    check(str_starts_with($browser->location, '/payment.php?ref='), "Payment page, got {$browser->status} {$browser->location}");
    return $browser->location;
}

test('public booking pages load, are labelled, and explain bad searches', function () {
    $date = (new DateTimeImmutable('today +3 days'))->format('Y-m-d');
    foreach (['/' => 'Where would you like to go', '/schedules.php?station=DGHA' => 'Sunrise Coast Express', "/search.php?from=adra&to=kgp&date=$date" => 'Samarsata SF Express',
        "/search.php?from=DGHA&to=BKSC&date=$date" => 'Change trains 3 times'] as $page => $text) {
        [$status, , $body] = fetch($page);
        same(200, $status, $page);
        check(str_contains($body, $text) && str_contains($body, 'Fictional demonstration data'), "Content of $page");
    }
    foreach (["from=ADRA&to=ADRA&date=$date", 'from=ADRA&to=KGP&date=2020-01-01', "from=%3Cscript%3E&to=KGP&date=$date", 'from[]=x&to=KGP', ''] as $query) {
        [$status, , $body] = fetch("/search.php?$query");
        same(422, $status, "Search for $query");
        check(!str_contains($body, '<script>') && !str_contains($body, 'Warning'), 'Safe page');
    }
});

test('booking asks strangers to log in, then continues where they were', function () {
    $link = booking_link(20);
    site();
    $browser = (new Browser())->get($link);
    same('/login.php', $browser->location, 'Stranger');
    same($link, $browser->submit('/login.php', [], '/demo.php')->location, 'After starting the demo');
    foreach (['/seats.php?draft=x', '/payment.php?ref=x', '/ticket.php?ref=x', '/tickets.php'] as $page) {
        same('/login.php', (new Browser())->get($page)->location, $page);
    }
    $browser = new Browser();
    $browser->get('/tickets.php?pnr=//example.com');
    same('/', $browser->submit('/login.php', [], '/demo.php')->location, 'Odd addresses are not remembered');
});

test('the whole journey: failed payment, retry, ticket, cancellation', function () {
    $browser = visitor();
    $wrong = $browser->submit(booking_link(21), ['action' => 'continue', 'passengers' => [['name' => '', 'age' => '200']]]);
    check($wrong->status === 422 && str_contains($wrong->body, 'Enter an age from 1 to 120'), 'Mistakes are explained');
    $payment = to_payment($browser, booking_link(21));

    $bookings = fn () => value(site(), 'SELECT COUNT(*) FROM booking');
    $before = $bookings();
    $browser->submit($payment, ['action' => 'decline', 'method' => 'simulated_upi']);
    check(str_contains($browser->get($payment)->body, 'Nothing was booked'), 'Failure is explained');
    same($before, $bookings(), 'Bookings after a failed payment');

    $again = $browser->submit($payment, ['action' => 'retry'])->location;
    check($again !== $payment && str_starts_with($again, '/payment.php?ref='), 'A new payment');
    $ticket = $browser->submit($again, ['action' => 'pay', 'method' => 'simulated_card'])->location;
    check(str_starts_with($ticket, '/ticket.php?ref='), 'Ticket');
    same($ticket, $browser->get($again)->location, 'Going back to a finished payment');
    same($before + 1, $bookings(), 'Bookings after a successful payment');
    $page = $browser->get($ticket)->body;
    foreach (['Confirmed', 'Asha Demo', 'class="qr"', 'Not valid for travel', 'Paid'] as $text) {
        check(str_contains($page, $text), "Ticket shows $text");
    }
    preg_match('/PNR (\d{3} \d{3} \d{4})/', $page, $pnr);
    same($ticket, $browser->get('/tickets.php?pnr=' . urlencode($pnr[1]))->location, 'Finding the ticket by PNR');

    $browser->submit($ticket, []);
    $page = $browser->get($ticket)->body;
    check(str_contains($page, 'Cancelled') && str_contains($page, 'Refunded'), 'Cancelled ticket');
});

test('nobody else can see, pay for or cancel a booking', function () {
    [$owner, $other] = [visitor(), visitor()];
    $payment = to_payment($owner, booking_link(22));
    same(404, $other->get($payment)->status, "Another visitor's payment page");
    $other->get('/account.php');
    same(404, $other->send($payment, ['action' => 'pay', 'method' => 'simulated_upi', 'csrf' => $other->token()])->status, "Paying another visitor's payment");
    $ticket = $owner->submit($payment, ['action' => 'pay', 'method' => 'simulated_upi'])->location;
    $page = $owner->get($ticket)->body;
    preg_match('/PNR (\d{3}) (\d{3}) (\d{4})/', $page, $pnr);
    $number = $pnr[1] . $pnr[2] . $pnr[3];

    same(403, $owner->send($ticket, [])->status, 'Cancelling without a form token');
    foreach (['registered person' => registered()[0], 'demo visitor' => $other] as $who => $browser) {
        $browser->get('/account.php');
        $token = $browser->token();
        same(404, $browser->get($ticket)->status, "Ticket for a $who");
        same(404, $browser->get("/ticket.php?ref=$number")->status, "Ticket by PNR for a $who");
        check(str_contains($browser->get("/tickets.php?pnr=$number")->body, 'None of your tickets'), "PNR search by a $who");
        same(404, $browser->send($ticket, ['csrf' => $token])->status, "Cancelling by a $who");
    }
    foreach (['view-only admin' => viewer(), 'full admin' => owner()] as $who => $browser) {
        $browser->get('/admin/account.php');
        foreach ([$ticket, $payment] as $page) {
            $answer = $browser->send($page, ['action' => 'pay', 'method' => 'simulated_upi', 'csrf' => $browser->token()]);
            check($answer->location === '/login.php' || $answer->status === 403, "Booking pages for a $who: {$answer->status}");
        }
    }
    same('confirmed', value(site(), 'SELECT status FROM booking WHERE pnr = ?', [$number]), 'Status after every attempt');
});

test('made-up seats and unfinished steps are refused', function () {
    $browser = visitor();
    $browser->submit(booking_link(23), ['action' => 'continue', 'quota' => 1, 'passengers' => [['name' => 'Asha Demo', 'age' => '30', 'gender' => 'Female', 'berth' => '0']]]);
    $seats = $browser->location;
    foreach ([[], ['999999'], ['1', '2'], [['x']]] as $chosen) {
        same(422, $browser->submit($seats, ['seats' => $chosen])->status, 'Seats ' . json_encode($chosen));
    }
    same(410, $browser->get('/seats.php?draft=missing')->status, 'Unknown draft');
    same(410, $browser->get('/book.php?train=1&date=2020-01-01&class=SL&quota=1')->status, 'Past date');
});

test('two visitors paying for one seat through the website: one succeeds', function () {
    $link = booking_link(24);
    $tries = [];
    foreach ([visitor(), visitor()] as $browser) {
        $payment = to_payment($browser, $link, 4);
        $token = $browser->get($payment)->token();
        $curl = curl_init(env_value('HTTP_BASE') . $payment);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_COOKIE => implode('; ', array_map(fn ($name, $value) => "$name=$value", array_keys($browser->cookies), $browser->cookies)),
            CURLOPT_POSTFIELDS => http_build_query(['action' => 'pay', 'method' => 'simulated_upi', 'csrf' => $token])]);
        $tries[] = [$browser, $payment, $curl];
    }
    $together = curl_multi_init();
    foreach ($tries as [, , $curl]) {
        curl_multi_add_handle($together, $curl);
    }
    do {
        curl_multi_exec($together, $active);
        curl_multi_select($together, 0.1);
    } while ($active);
    $results = [];
    foreach ($tries as [$browser, $payment]) {
        $browser->get($payment);
        $results[] = str_starts_with($browser->location, '/ticket.php') ? 'ticket' : (str_contains($browser->body, 'Someone else booked') ? 'seat taken' : 'other');
    }
    sort($results);
    same(['seat taken', 'ticket'], $results, 'Results');
});

test('the view-only admin cannot save trains, times, fares, stations or messages', function () {
    $viewer = viewer();
    $marks = fn () => rows(site(), 'SELECT (SELECT COUNT(*) FROM trains) AS a, (SELECT COUNT(*) FROM stops) AS b, (SELECT SUM(fare_per_km) FROM train_class) AS c, (SELECT COUNT(*) FROM admin_audit) AS d, (SELECT depart_time FROM timetable WHERE train_id = 1) AS e');
    $before = $marks();
    foreach (['/admin/train.php', '/admin/train.php?id=1', '/admin/timetable.php?train=1', '/admin/fares.php', '/admin/station.php', '/admin/station.php?id=1', '/admin/messages.php'] as $page) {
        same(403, $viewer->submit($page, ['action' => 'delete', 'name' => 'Changed', 'departs' => '01:00', 'arrives' => '02:00'])->status, $page);
    }
    same($before, $marks(), 'Nothing changed');
});

test('the owner adds a station and a train, sets times, and passengers can book it', function () {
    $owner = owner();
    $code = 'ZZ' . chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
    same("/admin/stations.php?q=$code", $owner->submit('/admin/station.php', ['code' => $code, 'name' => "Web Halt $code", 'division' => '1', 'action' => 'save'])->location, 'Station saved');
    same(422, $owner->submit('/admin/station.php', ['code' => $code, 'name' => 'Another', 'division' => '1', 'action' => 'save'])->status, 'Repeated code');
    $number = (string) random_int(70000, 89999);
    $train = ['number' => $number, 'name' => 'Web <Test>', 'from' => 'ADRA', 'to' => $code, 'distance' => '90', 'division' => '1', 'active' => '1', 'classes' => ['SL']];
    $owner->submit('/admin/train.php', $train);
    check($owner->status === 422 && str_contains($owner->body, 'Web &lt;Test&gt;'), 'A bad name is explained and escaped');
    $page = $owner->submit('/admin/train.php', ['name' => 'Web Test'] + $train)->location;
    check(preg_match('~^/admin/timetable\.php\?train=(\d+)$~', $page, $match) === 1, "Next page: $page");
    same($page, $owner->submit($page, ['departs' => '07:00', 'arrives' => '09:00', 'day' => '0', 'days' => DAYS, 'stops' => [['order' => '1', 'station' => 'BQA', 'arrives' => '08:00', 'halt' => '5', 'km' => '52']]])->location, 'Times saved');
    check(str_contains($owner->get("/admin/train.php?id={$match[1]}")->body, '08:00'), 'The stop is shown');
    $search = '/search.php?' . http_build_query(['from' => 'ADRA', 'to' => $code, 'date' => date('Y-m-d', strtotime('+9 days'))]);
    check(str_contains((new Browser())->get($search)->body, 'Web Test'), 'Passengers find the train');
    check(str_contains($owner->get('/admin/activity.php')->body, "$number Web Test"), 'It is in the activity log');
    foreach (['/admin/trains.php?q=' . $number, '/admin/bookings.php?q=nothing', '/admin/trains.php?page=2', '/admin/users.php?type=demo&status=active', '/admin/timetable.php?day=Mon', '/admin/stations.php?use=no'] as $list) {
        same(200, $owner->get($list)->status, $list);
    }
    check(str_contains((new Browser())->get("/train.php?number=$number")->body, '08:05'), 'Passengers see the stop');
    same(404, (new Browser())->get('/train.php?number=1')->status, 'Unknown train');
    foreach (['/admin/train.php?id=999999', '/admin/booking.php?id=0', '/admin/user.php?id=0', '/admin/station.php?id=999999', '/admin/timetable.php?train=0'] as $missing) {
        same(404, $owner->get($missing)->status, $missing);
    }
});

test('admins find a booking by PNR; the view-only admin does not see its passengers', function () {
    $passenger = visitor();
    $payment = to_payment($passenger, booking_link(26), 6);
    $passenger->submit($payment, ['action' => 'pay', 'method' => 'simulated_upi']);
    $row = rows(site(), 'SELECT b.id, b.pnr, p.f_name, p.l_name FROM booking b JOIN passengers p ON p.booking_id = b.id ORDER BY b.id DESC LIMIT 1')[0];
    $name = trim($row['f_name'] . ' ' . $row['l_name']);
    foreach (['owner' => owner(), 'viewer' => viewer()] as $who => $browser) {
        check(str_contains($browser->get('/admin/bookings.php?q=' . $row['pnr'])->body, "/admin/booking.php?id={$row['id']}"), "$who finds it");
        $browser->get("/admin/booking.php?id={$row['id']}");
        same(200, $browser->status, "$who opens it");
        same($who === 'owner', str_contains($browser->body, $name), "$who sees the passenger name");
        check(!str_contains($browser->body, '$2y$'), 'No password hash');
    }
});

test('the language choice is kept, and never leads to another site', function () {
    $b = (new Browser())->get('/language.php?lang=hi&back=' . urlencode('/search.php?from=ADRA&to=KGP'));
    same('/search.php?from=ADRA&to=KGP', $b->location, 'Back to the page');
    check(str_contains($b->get('/')->body, '<html lang="hi">') && str_contains($b->body, 'आप कहाँ जाना चाहेंगे?'), 'Hindi home page');
    $b->get('/language.php?lang=bn&back=/');
    check(str_contains($b->get('/schedules.php')->body, 'প্রতিদিন'), 'Bengali schedules');
    check(str_contains($b->get('/admin/login.php')->body, '<html lang="en">'), 'The admin portal stays in English');
    foreach (['https://example.com/', '//example.com', '/\\example.com', '/language.php?lang=en', "/\r\nSet-Cookie: a=b"] as $bad) {
        same('/', $b->get('/language.php?lang=bn&back=' . urlencode($bad))->location, "Back to $bad");
    }
    $b->get('/language.php?lang=../../config&back=/');
    check(str_contains($b->get('/')->body, '<html lang="bn">'), 'An unknown language changes nothing');
    $b->cookies['or2s_language'] = 'xx';
    same(200, $b->get('/')->status, 'A made-up cookie');
});

test('a whole booking in Hindi leaves no translated text in English', function () {
    $b = visitor();
    $b->get('/language.php?lang=hi&back=/');
    $texts = array_filter(array_keys(dictionary('hi')), fn ($text) => strlen($text) > 3 && !str_contains($text, '%'));
    $look = function (string $page) use ($b, $texts) {
        preg_match_all('/>\s*([^<>]+?)\s*</', $b->body, $found);
        same([], array_values(array_intersect(array_map('html_entity_decode', $found[1]), $texts)), "English on $page");
    };
    $date = date('Y-m-d', strtotime('+27 days'));
    foreach (['/', '/schedules.php', '/train.php?number=12151', '/contact.php', '/account.php', "/search.php?from=ADRA&to=KGP&date=$date&quota=2", "/search.php?from=DGHA&to=BKSC&date=$date", '/search.php?from=x', '/ticket.php?ref=x'] as $page) {
        $b->get($page);
        $look($page);
    }
    $link = booking_link(27);
    $b->get($link);
    $look('passengers');
    $payment = to_payment($b, $link, 3);
    $b->get($payment);
    $look('payment');
    $ticket = $b->submit($payment, ['action' => 'pay', 'method' => 'simulated_card'])->location;
    $b->get($ticket);
    $look('ticket');
    $b->submit($ticket, []);
    $b->get($ticket);
    $look('cancelled ticket');
    $b->get('/tickets.php');
    $look('My tickets');
});

test('contact messages reach the admin, are checked and limited, and stay hidden from the view-only admin', function () {
    site();
    $mark = bin2hex(random_bytes(4));
    $good = ['name' => "Writer $mark", 'email' => 'writer@example.com', 'message' => "A <b>question</b> $mark", 'website' => ''];
    $b = new Browser();
    foreach ([['email' => 'nope'], ['message' => 'short'], ['message' => str_repeat('a', 2001)], ['name' => ''], ['website' => 'x']] as $bad) {
        same(422, $b->submit('/contact.php', $bad + $good)->status, 'Refused ' . key($bad));
    }
    same(403, $b->send('/contact.php', $good)->status, 'Without a form token');
    same('/contact.php', $b->submit('/contact.php', $good)->location, 'Sent');
    check(str_contains($b->get('/contact.php')->body, 'Message sent'), 'Confirmation');
    same(1, value(site(), 'SELECT COUNT(*) FROM contact_messages WHERE name = ?', [$good['name']]), 'Saved once');
    check(str_contains(owner()->get('/admin/messages.php')->body, "A &lt;b&gt;question&lt;/b&gt; $mark"), 'The owner reads it, escaped');
    check(!str_contains(viewer()->get('/admin/messages.php')->body, $mark), 'Hidden from the viewer');
    $statuses = array_map(fn () => $b->submit('/contact.php', $good)->status, range(1, 6));
    same([303, 303, 303, 303, 303, 429], $statuses, 'The sixth message in an hour');
});

test('no page links to something that does not exist', function () {
    $browser = visitor();
    foreach (['passenger' => [$browser, ['/', '/about.php', '/contact.php', '/schedules.php', '/tickets.php', '/account.php', '/search.php?from=DGHA&to=BKSC&date=' . date('Y-m-d', strtotime('+5 days'))]],
        'admin' => [viewer(), ['/admin/', '/admin/trains.php', '/admin/timetable.php', '/admin/stations.php', '/admin/bookings.php', '/admin/users.php']]] as [$b, $pages]) {
        $links = [];
        foreach ($pages as $page) {
            same(200, $b->get($page)->status, $page);
            preg_match_all('/(?:href|src|action)="(\/[^"#]*)"/', $b->body, $found);
            foreach ($found[1] as $link) {
                $links[preg_replace('/=[^&]*/', '', html_entity_decode($link))] ??= html_entity_decode($link);
            }
        }
        foreach ($links as $link) {
            // The search form's address needs its fields, so it is not opened on its own.
            if (!str_contains($link, 'logout') && $link !== '/search.php') {
                check(in_array($b->get($link)->status, [200, 303], true), "$link gives {$b->status}");
                check(!str_contains($b->body, '<b>Warning</b>'), "PHP warning at $link");
            }
        }
    }
});

if (!str_contains(fetch('/health.php')[1], 'server: apache')) {
    echo "SKIP  Apache rules (this copy of the website is not running in the Docker image)\n";
    return;
}

test('private files cannot be requested', function () {
    foreach (['/.env', '/../.env.example', '/app/config.php', '/bin/migrate.php', '/database/migrations/001_baseline.sql',
        '/User/db/or2s.sql', '/User/index.php', '/app/bookings.php', '/Admin/index.php', '/Dockerfile', '/.git/config'] as $path) {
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
