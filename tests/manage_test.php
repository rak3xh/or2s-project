<?php
declare(strict_types=1);

require_once ROOT . '/app/manage.php';
require_once __DIR__ . '/booking_test.php';

function manager(): array
{
    static $id = null;
    if ($id === null) {
        db_query("INSERT INTO admin_profile (name, email, password, role) VALUES ('Test manager', 'manager@example.com', '!', 'full')", [], use_booking_database());
        $id = db()->insert_id;
    }
    use_booking_database();
    return ['id' => $id, 'role' => 'full'];
}

function train_form(array $changes = []): array
{
    static $number = 98000;
    return $changes + ['number' => (string) ++$number, 'name' => 'Test Passenger', 'from' => 'Adra Junction (ADRA)', 'to' => 'KGP', 'distance' => '168', 'division' => '1', 'active' => true, 'classes' => ['SL', '2S']];
}

function times_form(array $changes = []): array
{
    return $changes + ['departs' => '06:00', 'arrives' => '09:00', 'day' => '0', 'days' => DAYS, 'stops' => []];
}

function form_refused(string $field, callable $body, string $message): void
{
    try {
        $body();
    } catch (FormProblem $problem) {
        check(isset($problem->fields[$field]), "$message: wrong field " . json_encode($problem->fields));
        return;
    }
    throw new RuntimeException("$message: it was accepted");
}

function offered(int $train, DateTimeImmutable $date, string $class = 'SL'): bool
{
    return isset(trains_on([$train], $date)[$train]['classes'][$class]);
}

test('admin: a new train is found only after it gets a timetable, on the days it runs', function () {
    $admin = manager();
    $id = save_train($admin, null, train_form());
    same(40, value(db(), "SELECT COUNT(*) FROM train_seats WHERE train_id = ? AND coach = 'S1'", [$id]), 'Sleeper seats');
    check(!offered($id, day(10)), 'Not offered without times');
    save_timetable($admin, $id, times_form(['days' => [day(10)->format('D')]]));
    check(offered($id, day(10)) && !offered($id, day(11)), 'Offered only on its day');
    save_train($admin, $id, ['active' => false] + train_form());
    check(!offered($id, day(10)), 'Not offered when switched off');
});

test('admin: bad train details are refused and change nothing', function () {
    $admin = manager();
    $before = value(db(), 'SELECT COUNT(*) FROM trains');
    foreach (['number' => '0', 'name' => '<b>', 'from' => 'Nowhere', 'to' => 'ADRA', 'distance' => '-5', 'division' => '99', 'classes' => ['XX']] as $field => $bad) {
        form_refused($field, fn () => save_train($admin, null, train_form([$field => $bad])), "Bad $field");
    }
    $taken = (string) value(db(), 'SELECT MIN(train_num) FROM trains');
    form_refused('number', fn () => save_train($admin, null, train_form(['number' => $taken])), 'Number in use');
    same($before, value(db(), 'SELECT COUNT(*) FROM trains'), 'Trains');
});

test('admin: tickets already sold survive every later edit', function () {
    $admin = manager();
    $user = booker();
    $form = train_form();
    $id = save_train($admin, null, $form);
    save_timetable($admin, $id, times_form());
    $order = ['train' => $id, 'date' => day(15)->format('Y-m-d'), 'class' => 'SL', 'quota' => 1, 'declared' => false, 'passengers' => [person()]];
    $order['seats'] = suggest_seats($order['passengers'], seats_on($id, 'SL', $order['date']));
    $before = booked($user, $order);
    form_refused('from', fn () => save_train($admin, $id, ['from' => 'BQA'] + $form), 'Route of a sold train');
    save_train($admin, $id, ['name' => 'Renamed', 'distance' => '200', 'classes' => ['2S'], 'active' => false] + $form);
    save_timetable($admin, $id, times_form(['departs' => '10:00', 'arrives' => '14:00']));
    $adra = any_station('ADRA');
    $old = rows(db(), 'SELECT stop_code AS code, stop_name AS name, division_id AS division FROM stops WHERE stop_id = ?', [$adra])[0];
    save_station($admin, $adra, ['name' => 'Adra Renamed'] + $old);
    $after = booking_of($user, $before['reference']);
    save_station($admin, $adra, $old);
    foreach (['train_num', 'train_name', 'origin_name', 'destination_name', 'departs_at', 'arrives_at', 'distance_km', 'ticket_amount', 'passengers'] as $key) {
        same($before[$key], $after[$key], "Ticket $key");
    }
    check(cancel_booking($user, $before['reference']) !== false, 'It can still be cancelled');
});

test('admin: a withdrawn class cannot be booked and returns with the same seats', function () {
    $admin = manager();
    $form = train_form();
    $id = save_train($admin, null, $form);
    save_timetable($admin, $id, times_form());
    save_train($admin, $id, ['classes' => ['2S']] + $form);
    check(!offered($id, day(10)) && offered($id, day(10), '2S'), 'Only 2S is offered');
    same([], seats_on($id, 'SL', day(10)->format('Y-m-d')), 'No sleeper seats on sale');
    save_train($admin, $id, $form);
    check(offered($id, day(10)), 'Offered again');
    same(40, value(db(), "SELECT COUNT(*) FROM train_seats WHERE train_id = ? AND coach = 'S1'", [$id]), 'Still 40 seats');
});

test('admin: stops are ordered, checked and may pass midnight', function () {
    $admin = manager();
    $id = save_train($admin, null, train_form());
    $stop = fn (string $order, string $station, string $at, string $km, string $halt = '5') => ['order' => $order, 'station' => $station, 'arrives' => $at, 'halt' => $halt, 'km' => $km];
    $night = times_form(['departs' => '22:00', 'arrives' => '02:00', 'day' => '1']);
    save_timetable($admin, $id, ['stops' => [$stop('2', 'MDN', '00:30', '154'), $stop('1', 'BQA', '23:00', '52'), $stop('3', '', '', '')]] + $night);
    same([['BQA', 60], ['MDN', 150]], array_map(fn ($s) => [$s['code'], $s['arrives_after']], train_stops($id)), 'Order and minutes');
    foreach (['repeated' => [$stop('1', 'BQA', '23:00', '52'), $stop('2', 'BQA', '23:30', '60')], 'end station' => [$stop('1', 'KGP', '23:00', '52')],
        'backwards distance' => [$stop('1', 'BQA', '23:00', '100'), $stop('2', 'MDN', '23:30', '90')], 'beyond the end' => [$stop('1', 'BQA', '23:00', '168')],
        'after arrival' => [$stop('1', 'BQA', '03:00', '52')], 'no halt' => [$stop('1', 'BQA', '23:00', '52', '0')]] as $what => $stops) {
        form_refused('stop-' . (count($stops) - 1), fn () => save_timetable($admin, $id, ['stops' => $stops] + $night), "Stop $what");
    }
    same(2, count(train_stops($id)), 'Refused changes leave the stops alone');
    foreach (['departs' => '25:00', 'arrives' => '22:01', 'day' => '9', 'days' => []] as $field => $bad) {
        form_refused($field, fn () => save_timetable($admin, $id, [$field => $bad] + times_form(['departs' => '22:00', 'arrives' => '23:00'])), "Bad $field");
    }
    form_refused('distance', fn () => save_train($admin, $id, train_form(['distance' => '100'])), 'Distance shorter than a stop');
});

test('admin: stations are unique, and only unused ones can be deleted', function () {
    $admin = manager();
    $form = ['code' => 'zzta', 'name' => 'Test Halt', 'division' => '1'];
    $id = save_station($admin, null, $form);
    same('ZZTA', value(db(), 'SELECT stop_code FROM stops WHERE stop_id = ?', [$id]), 'Code in capitals');
    form_refused('code', fn () => save_station($admin, null, ['name' => 'Other Halt'] + $form), 'Repeated code');
    form_refused('name', fn () => save_station($admin, null, ['code' => 'ZZTB'] + $form), 'Repeated name');
    form_refused('code', fn () => save_station($admin, null, ['code' => 'A-1'] + $form), 'Bad code');
    check(!delete_station($admin, any_station('ADRA')), 'A station in use stays');
    check(any_station('ADRA') !== null, 'Adra is still there');
    check(delete_station($admin, $id), 'An unused station goes');
    check(!delete_station($admin, $id), 'Deleting it twice');
});

test('admin: a new connection made in the portal is used by the route search', function () {
    $admin = manager();
    $a = save_station($admin, null, ['code' => 'ZZA', 'name' => 'Far Halt', 'division' => '1']);
    $id = save_train($admin, null, train_form(['from' => 'KGP', 'to' => 'ZZA', 'distance' => '40']));
    save_timetable($admin, $id, times_form(['departs' => '23:00', 'arrives' => '23:50']));
    // served_stations() and timetable() are remembered for one request, so ask in a new one.
    $code = 'require "app/trains.php"; $d = new DateTimeImmutable($argv[1]);'
        . ' echo count(connecting_journeys("ADRA", "ZZA", $d)), " ", isset(served_stations()["ZZA"]) ? "served" : "missing";';
    $name = value(db(), 'SELECT DATABASE()');
    $process = proc_open([PHP_BINARY, ...(php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : []), '-r', $code, day(10)->format('Y-m-d')], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOT, ['DB_NAME' => $name] + getenv());
    $said = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($process);
    check(preg_match('/^[1-9]\d* served$/', $said) === 1, "Search says: $said");
});

test('admin: fares apply to new bookings only', function () {
    $admin = manager();
    $user = booker();
    $old = booked($user, order_for(day(12)));
    $fares = [];
    foreach (rows(db(), 'SELECT class_code, fare_per_km, minimum_fare FROM train_class') as $row) {
        $fares[$row['class_code']] = ['rate' => $row['fare_per_km'], 'minimum' => (string) $row['minimum_fare']];
    }
    form_refused('SL-rate', fn () => save_fares($admin, ['SL' => ['rate' => '0', 'minimum' => '10']] + $fares), 'Zero rate');
    save_fares($admin, ['SL' => ['rate' => '9.50', 'minimum' => '10']] + $fares);
    $new = booked($user, order_for(day(12)));
    same((int) ceil(round($new['distance_km'] * 9.5, 2)), (int) $new['fare_each'], 'New fare');
    same($old['ticket_amount'], booking_of($user, $old['reference'])['ticket_amount'], 'Old ticket');
    save_fares($admin, $fares);
});

test('admin: changes are recorded without personal details, and figures add up', function () {
    $admin = manager();
    $user = booker();
    $email = value(db(), 'SELECT email FROM users WHERE id = ?', [$user]);
    check(set_user_status($admin, $user, 'disabled') && !set_user_status($admin, $user, 'disabled'), 'Disabled once');
    $log = rows(db(), 'SELECT action, subject, summary FROM admin_audit ORDER BY id DESC LIMIT 1')[0];
    same(['Disabled', 'user', "Account number $user"], array_values($log), 'Log entry');
    check(!str_contains(json_encode(rows(db(), 'SELECT summary FROM admin_audit')), $email), 'No email in the log');
    booked(booker(), order_for(day(3)));
    $counts = dashboard_counts();
    same($counts['bookings'], $counts['confirmed'] + $counts['cancelled'], 'Bookings');
    same($counts['bookings'], array_sum(booking_trend()), 'Trend');
    same(30, count(booking_trend()), 'Days');
    check(payment_figures()['succeeded']['number'] > 0 && popular_routes() !== [] && train_usage() !== [], 'Figures are filled');
});

test('migration 007 copies names into tickets sold before it', function () {
    $c = fresh_database();
    run_migrations($c, upTo: 6);
    $c->query("INSERT INTO users (f_name, l_name, email, password) VALUES ('Old', 'Ticket', 'old-ticket@example.com', '!')");
    $user = $c->insert_id;
    $c->query("INSERT INTO booking (reference, pnr, user_id, train_id, class_id, quota_id, from_stop_id, to_stop_id, journey_date, person, distance_km, fare_each, ticket_amount, departs_at, arrives_at, payment_method)
        SELECT REPEAT('a', 16), '4829157730', $user, t.id, 1, 1, t.from_stop_id, t.to_stop_id, '2027-01-10', 1, 168, 100, 100, '2027-01-10 06:00', '2027-01-10 09:00', 'simulated_upi' FROM trains t WHERE t.train_num = 99001");
    run_migrations($c);
    $row = rows($c, 'SELECT b.train_name = t.train_name AS train, b.from_name = s.stop_name AS origin FROM booking b JOIN trains t ON t.id = b.train_id JOIN stops s ON s.stop_id = b.from_stop_id')[0];
    same([1, 1], array_values($row), 'Names copied');
    check(value($c, 'SELECT COUNT(*) FROM train_stops') > 0, 'Fictional stops are present');
});
