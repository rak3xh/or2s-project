<?php
declare(strict_types=1);

const DUPLICATE = 1062;
const MISSING_PARENT = 1452;
const CHECK_FAILED = 3819;
const LOCK_TIMEOUT = 1205;
const READ_ONLY = 1792;

function add_user(mysqli $c, string $email): int
{
    db_query("INSERT INTO users (f_name, l_name, email, password) VALUES ('Test', 'Demo', ?, '!')", [$email], $c);
    return $c->insert_id;
}

/** Books one passenger into one seat and returns the booking ID. */
function add_booking(mysqli $c, int $user, string $pnr, int $seat, string $date = '2027-01-10'): int
{
    db_query("INSERT INTO booking (user_id, train_id, class_id, quota_id, person, ticket_amount, pnr, reference, journey_date,
            from_stop_id, to_stop_id, departs_at, arrives_at, payment_method,
            train_num, train_name, from_code, from_name, to_code, to_name)
        SELECT ?, t.id, s.class_id, 1, 1, 200, ?, LEFT(SHA2(UUID(), 256), 16), ?, t.from_stop_id, t.to_stop_id, '2027-01-10 06:00', '2027-01-10 09:00', 'simulated_upi',
            t.train_num, t.train_name, f.stop_code, f.stop_name, d.stop_code, d.stop_name
        FROM train_seats s JOIN trains t ON t.id = s.train_id JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id WHERE s.id = ?", [$user, $pnr, $date, $seat], $c);
    $booking = $c->insert_id;
    db_query("INSERT INTO passengers (booking_id, f_name, l_name, age, gender, coach, seat_no)
        SELECT ?, 'Ravi', 'Demo', 30, 'Male', coach, seat_no FROM train_seats WHERE id = ?", [$booking, $seat], $c);
    db_query('INSERT INTO seat_reservations VALUES (?, ?, ?, ?)', [$seat, $date, $booking, $c->insert_id], $c);
    return $booking;
}

test('one seat cannot be sold twice for one date, but can for another date', fn () => undone(function ($c) {
    $user = add_user($c, 'a@example.invalid');
    add_booking($c, $user, '1000000001', 1);
    add_booking($c, $user, '1000000002', 1, '2027-01-11');
    rejected([DUPLICATE], fn () => add_booking($c, $user, '1000000003', 1), 'Second sale of the seat');
}));

test('two people booking the last seat at the same moment: only one succeeds', function () {
    $first = fresh_database();
    run_migrations($first);
    $second = connect_database();
    $second->select_db(value($first, 'SELECT DATABASE()'));
    $second->query('SET SESSION innodb_lock_wait_timeout = 1');
    $a = add_user($first, 'a@example.invalid');
    $b = add_user($first, 'b@example.invalid');

    $first->begin_transaction();
    add_booking($first, $a, '1000000001', 1);
    $second->begin_transaction();
    rejected([LOCK_TIMEOUT], fn () => add_booking($second, $b, '1000000002', 1), 'Booking while the first is unfinished');
    $second->rollback();
    $first->commit();
    $second->begin_transaction();
    rejected([DUPLICATE], fn () => add_booking($second, $b, '1000000002', 1), 'Booking after the first finished');
    $second->rollback();
    same(1, value($first, 'SELECT COUNT(*) FROM booking'), 'Bookings saved');
});

test('cancelling frees the seat and keeps the booking and passenger', fn () => undone(function ($c) {
    $user = add_user($c, 'a@example.invalid');
    $booking = add_booking($c, $user, '1000000001', 1);
    db_query("UPDATE booking SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$booking], $c);
    db_query('DELETE FROM seat_reservations WHERE booking_id = ?', [$booking], $c);
    add_booking($c, $user, '1000000002', 1);
    same(1, value($c, "SELECT COUNT(*) FROM booking b JOIN passengers p ON p.booking_id = b.id
        WHERE b.id = ? AND b.status = 'cancelled' AND p.seat_no = 1", [$booking]), 'Cancelled record');
}));

test('PNRs are unique ten-digit numbers', fn () => undone(function ($c) {
    $user = add_user($c, 'a@example.invalid');
    add_booking($c, $user, '1000000001', 1);
    rejected([DUPLICATE], fn () => add_booking($c, $user, '1000000001', 2), 'Repeated PNR');
    rejected([CHECK_FAILED], fn () => add_booking($c, $user, 'ABC', 3), 'Badly formed PNR');
}));

test('bookings need a real user, and a seat cannot be tied to another booking', fn () => undone(function ($c) {
    rejected([MISSING_PARENT], fn () => add_booking($c, 999999, '1000000001', 1), 'Booking without a user');
    $user = add_user($c, 'a@example.invalid');
    add_booking($c, $user, '1000000002', 2);
    $other = add_booking($c, $user, '1000000003', 3);
    $passenger = value($c, 'SELECT MIN(id) FROM passengers');
    db_query('DELETE FROM seat_reservations WHERE passenger_id = ?', [$passenger], $c);
    rejected([MISSING_PARENT], fn () => db_query('INSERT INTO seat_reservations VALUES (4, ?, ?, ?)', ['2027-01-10', $other, $passenger], $c), 'Mixed-up seat');
}));

test('removing a demo visitor removes only their own bookings', fn () => undone(function ($c) {
    $a = add_user($c, 'a@example.invalid');
    $b = add_user($c, 'b@example.invalid');
    add_booking($c, $a, '1000000001', 1);
    add_booking($c, $b, '1000000002', 2);
    db_query('DELETE FROM users WHERE id = ?', [$a], $c);
    same([['user_id' => $b]], rows($c, 'SELECT user_id FROM booking'), 'Remaining bookings');
    same(1, value($c, 'SELECT COUNT(*) FROM passengers'), 'Remaining passengers');
    same(1, value($c, 'SELECT COUNT(*) FROM seat_reservations'), 'Remaining seats');
}));

test('accounts: unique email, no Aadhaar or PAN, demo accounts must expire', fn () => undone(function ($c) {
    $user = add_user($c, 'a@example.invalid');
    rejected([DUPLICATE], fn () => add_user($c, 'A@EXAMPLE.invalid'), 'Same email in capitals');
    rejected([CHECK_FAILED], fn () => db_query("UPDATE users SET aadhar = '1' WHERE id = ?", [$user], $c), 'Aadhaar value');
    rejected([CHECK_FAILED], fn () => db_query("UPDATE users SET pan = 'X' WHERE id = ?", [$user], $c), 'PAN value');
    rejected([CHECK_FAILED], fn () => db_query('UPDATE users SET is_demo = 1 WHERE id = ?', [$user], $c), 'Demo account with no expiry');
}));

test('a read-only connection can read but not change anything', function () {
    $c = connect_database();
    $c->select_db(value(migrated(), 'SELECT DATABASE()'));
    make_read_only($c);
    check(value($c, 'SELECT COUNT(*) FROM trains') > 0, 'Reading should work');
    rejected([READ_ONLY], fn () => $c->query('UPDATE trains SET is_active = 0'), 'Update');
    rejected([READ_ONLY], fn () => $c->query('DELETE FROM users'), 'Delete');
    rejected([READ_ONLY], fn () => $c->query("INSERT INTO berth (name) VALUES ('x')"), 'Insert');
    rejected([READ_ONLY], fn () => $c->query('CREATE TABLE x (id INT)'), 'Create table');
});

test('prepared values are treated as text, not as SQL', function () {
    $found = rows(migrated(), 'SELECT stop_id FROM stops WHERE stop_code = ?', ["' OR '1'='1"]);
    same([], $found, 'Injection attempt');
});

test('the owner admin is created from settings and can be reset', function () {
    $c = fresh_database();
    run_migrations($c);
    $run = function (string $email, string $password) use ($c): int {
        $env = ['DB_NAME' => value($c, 'SELECT DATABASE()'), 'ADMIN_EMAIL' => $email, 'ADMIN_PASSWORD' => $password] + getenv();
        $process = proc_open([PHP_BINARY, ...php_ini_arguments(), ROOT . '/bin/create-admin.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        check($password === '' || !str_contains($output, $password), 'The password must not be printed');
        return proc_close($process);
    };
    same(1, $run('owner@example.invalid', 'too-short'), 'Exit code for a short password');
    same(0, $run('owner@example.invalid', ''), 'Exit code with no password set');
    same(0, value($c, "SELECT COUNT(*) FROM admin_profile WHERE role = 'full'"), 'Full admins so far');
    same(0, $run('owner@example.invalid', 'first-example-pass'), 'Exit code when created');
    same(0, $run('owner@example.invalid', 'second-example-pass'), 'Exit code when reset');
    $admins = rows($c, "SELECT password FROM admin_profile WHERE role = 'full' AND status = 1");
    same(1, count($admins), 'Full admins');
    check(password_verify('second-example-pass', $admins[0]['password']), 'The new password should work');
    check(!password_verify('first-example-pass', $admins[0]['password']), 'The old password should not work');
});

/** Lets child processes use the same php.ini as this one. */
function php_ini_arguments(): array
{
    return php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : [];
}
