<?php
declare(strict_types=1);

require_once ROOT . '/app/bookings.php';
require_once ROOT . '/app/qr.php';

/** Each of these codes was read back correctly by an independent decoder. */
const QR_FINGERPRINTS = [
    'Or2S' => '2008aa553e80fcb1ea0f7b59fd4ea374813a7f3a959cc9824fa1450c63f3fdc2',
    'Or2S demonstration ticket, not valid for travel. PNR 4829157730' => '7993dfc17088dec152811f7921c1bb722ee0bcda9613a7b47fe65e82164b73fd',
];

/** Points the application at one throwaway database shared by the tests in this file. */
function use_booking_database(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = fresh_database();
        run_migrations($connection);
    }
    return db($connection);
}

function day(int $ahead): DateTimeImmutable
{
    return new DateTimeImmutable("today +$ahead days");
}

function booker(): int
{
    use_booking_database();
    return create_user('Test Booker', 'booker-' . bin2hex(random_bytes(5)) . '@example.com', 'railway pass 1');
}

function person(string $gender = 'Female', int $age = 30, int $berth = 0): array
{
    return ['name' => 'Asha Demo', 'age' => $age, 'gender' => $gender, 'berth' => $berth];
}

/** An order for the first free seats of a class on the first Adra to Kharagpur train that has it. */
function order_for(DateTimeImmutable $date, string $class = 'SL', ?array $people = null, int $quota = 1): array
{
    $train = direct_trains('ADRA', 'KGP', $date, $class)[0];
    $people ??= [person()];
    return ['train' => $train['id'], 'date' => $date->format('Y-m-d'), 'class' => $class, 'quota' => $quota, 'declared' => false,
        'passengers' => $people, 'seats' => suggest_seats($people, seats_on($train['id'], $class, $date->format('Y-m-d')))];
}

function booked(int $user, array $order): array
{
    $payment = finish_payment($user, start_payment($user, $order), 'simulated_upi', true);
    same('succeeded', $payment['status'], 'Payment');
    return booking_of($user, $payment['booking_reference']);
}

function refused(string $kind, callable $body, string $message): void
{
    try {
        $body();
    } catch (OrderProblem $problem) {
        same($kind, $problem->kind, $message);
        return;
    }
    throw new RuntimeException("$message: it was accepted");
}

function counts(mysqli $c): array
{
    return array_map('intval', $c->query('SELECT (SELECT COUNT(*) FROM booking), (SELECT COUNT(*) FROM passengers), (SELECT COUNT(*) FROM seat_reservations)')->fetch_row());
}

/** Runs the same PHP code in several separate processes that all start at one moment. */
function at_once(mysqli $c, string $code, array $arguments): array
{
    $start = microtime(true) + 1.5;
    $command = [PHP_BINARY, ...(php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : []), '-r',
        'require $argv[1]; db()->query("SELECT 1"); time_sleep_until((float) $argv[2]); ' . $code];
    $running = [];
    foreach ($arguments as $argument) {
        $process = proc_open([...$command, '--', ROOT . '/app/bookings.php', (string) $start, ...$argument], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
            ['DB_NAME' => value($c, 'SELECT DATABASE()')] + getenv());
        $running[] = [$process, $pipes];
    }
    return array_map(function ($entry) {
        $output = stream_get_contents($entry[1][1]) . stream_get_contents($entry[1][2]);
        proc_close($entry[0]);
        return trim($output);
    }, $running);
}

test('station names, codes and labels are understood; anything else is not', function () {
    use_booking_database();
    foreach (['ADRA', 'adra', 'Adra Junction (ADRA)', ' adra junction '] as $typed) {
        same('ADRA', find_station($typed), "Typed '$typed'");
    }
    foreach (['', 'Atlantis', "' OR 1=1 --", '%'] as $typed) {
        same(null, find_station($typed), "Typed '$typed'");
    }
});

test('journey dates run from today to 120 days ahead', function () {
    same(null, date_problem(day(0)), 'Today');
    same(null, date_problem(day(120)), 'Last day');
    check(date_problem(day(-1)) !== null && date_problem(day(121)) !== null && date_problem(null) !== null, 'Outside the range');
    same(null, read_date('2027-02-30'), 'A date that does not exist');
});

test('search shows exactly the trains that run on that weekday, with correct times', function () {
    $c = use_booking_database();
    for ($ahead = 1; $ahead <= 7; $ahead++) {
        $expected = array_map('intval', array_column(rows($c, "SELECT t.id FROM trains t JOIN timetable tt ON tt.train_id = t.id
            JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
            WHERE f.stop_code = 'KGP' AND d.stop_code = 'CKP' AND t.is_active AND FIND_IN_SET(?, tt.runs_on) ORDER BY tt.depart_time, t.id", [day($ahead)->format('D')]), 'id'));
        $trains = direct_trains('KGP', 'CKP', day($ahead));
        same($expected, array_column($trains, 'id'), day($ahead)->format('l'));
        foreach ($trains as $train) {
            check($train['minutes'] > 0 && $train['minutes'] === minutes_between($train['departs'], $train['arrives']), 'Duration');
        }
    }
    $overnight = array_filter(direct_trains('KGP', 'ADRA', day(3)), fn ($train) => $train['arrives']->format('Y-m-d') !== $train['date']);
    check($overnight !== [], 'Trains arriving the next day carry that date');
    same([], direct_trains('ADRA', 'DGHA', day(3)), 'No direct train');
});

test('fares follow distance and class, and never pass through the browser', function () {
    use_booking_database();
    $train = direct_trains('ADRA', 'KGP', day(3))[0];
    same(101, $train['classes']['2S']['fare'], '168 km in Second Sitting');
    foreach (direct_trains('KGP', 'RNC', day(3)) as $train) {
        foreach ($train['classes'] as $class) {
            $exact = (int) round($train['distance'] * 100 * $class['per_km']);
            same(max($class['minimum'], intdiv($exact + 99, 100)), $class['fare'], $train['name'] . ' ' . $class['code']);
        }
    }
    $order = order_for(day(3)) + ['fare' => 1, 'total' => 1];
    check(check_order($order)['total'] > 1, 'A price sent with the order is ignored');
});

test('BFS finds the fewest changes first and handles impossible routes', function () {
    $line = fn (string $pairs) => array_map(fn ($pair) => ['origin' => $pair[0], 'destination' => $pair[1]], explode(' ', $pairs));
    $first = fn (string $pairs, string $from, string $to) => implode('', routes_by_changes($line($pairs), $from, $to)->current() ?? []);
    same('AXD', $first('AB BC CD AX XD', 'A', 'D'), 'Shorter of two routes');
    same('AD', $first('AB BD AD', 'A', 'D'), 'Direct before connecting');
    same('ABCD', $first('AB BA BC CB CD', 'A', 'D'), 'Loops are not followed');
    same('', $first('AB BC', 'C', 'A'), 'Wrong direction');
    same('', $first('AB CD', 'A', 'D'), 'Separate networks');
    same('', $first('AB', 'A', 'A'), 'Same station');
    same('', $first('AB', 'A', 'Z'), 'Unknown station');
});

test('connecting journeys: fewest changes, real connections, separate legs', function () {
    use_booking_database();
    $stations = array_keys(served_stations());
    $far = []; // fewest trains between stations, worked out a second way
    foreach ($stations as $a) {
        foreach ($stations as $b) {
            $far[$a][$b] = $a === $b ? 0 : 99;
        }
    }
    foreach (timetable() as $row) {
        $far[$row['origin']][$row['destination']] = 1;
    }
    foreach ($stations as $via) {
        foreach ($stations as $a) {
            foreach ($stations as $b) {
                $far[$a][$b] = min($far[$a][$b], $far[$a][$via] + $far[$via][$b]);
            }
        }
    }
    $seen = 0;
    foreach ($stations as $a) {
        foreach ($stations as $b) {
            if ($far[$a][$b] < 2) {
                continue;
            }
            foreach (connecting_journeys($a, $b, day(4)) as $journey) {
                $seen++;
                $legs = $journey['legs'];
                same($far[$a][$b], count($legs), "Trains from $a to $b");
                same([$a, $b], [$legs[0]['origin'], end($legs)['destination']], 'Ends of the journey');
                same(day(4)->format('Y-m-d'), $legs[0]['date'], 'Leaves on the chosen date');
                foreach ($journey['waits'] as $i => $wait) {
                    same($legs[$i]['destination'], $legs[$i + 1]['origin'], 'Change station');
                    check($wait >= TRANSFER_MINUTES && $wait <= TRANSFER_MAXIMUM_MINUTES, "Wait of $wait minutes");
                }
                same($journey['minutes'], array_sum(array_column($legs, 'minutes')) + array_sum($journey['waits']), 'Total duration');
                same($journey['fare'], array_sum(array_map(fn ($leg) => leg_class($leg, null)['fare'], $legs)), 'Total fare');
            }
        }
    }
    check($seen > 20, "Only $seen connecting journeys were checked");
});

test('a connection whose last train is not running is not offered', function () {
    $c = use_booking_database();
    check(connecting_journeys('ADRA', 'DGHA', day(30)) !== [], 'Normally possible');
    $c->query("UPDATE trains SET is_active = 0 WHERE to_stop_id = (SELECT stop_id FROM stops WHERE stop_code = 'DGHA')");
    try {
        same([], connecting_journeys('ADRA', 'DGHA', day(40)), 'Journeys without the last train');
    } finally {
        $c->query('UPDATE trains SET is_active = 1');
    }
});

test('passenger details and quota rules are checked', function () {
    use_booking_database();
    $general = fn (array $people, int $quota, bool $declared = false) => passenger_problems($people, $quota, $declared, true)['general'];
    same(null, $general([person(), person('Male', 4)], 1), 'Family');
    check($general([person('Male', 3)], 1) !== null, 'Small child alone');
    check($general([], 1) !== null && $general(array_fill(0, 7, person()), 1) !== null, 'None and seven');
    check($general([person()], 99) !== null, 'Unknown quota');
    same(null, $general([person()], 2), 'Ladies');
    check($general([person(), person('Male')], 2) !== null, 'Ladies with a man');
    same(null, $general([person('Male', 60)], 3), 'Senior');
    check($general([person('Male', 60), person('Male', 59)], 3) !== null, 'Senior with someone 59');
    check($general([person()], 4) !== null && $general([person()], 4, true) === null, 'Disability needs a declaration');
    check($general([person('Male')], 6, true) !== null && $general([person()], 6, true) === null, 'Pregnant women');
    check(quota_date_problem(5, day(1)) === null && quota_date_problem(5, day(2)) !== null, 'Tatkal dates');
    $wrong = passenger_problems([['name' => '<b>', 'age' => 0, 'gender' => 'x', 'berth' => 55]], 1, false, true)['passengers'][0];
    same(['name', 'age', 'gender', 'berth'], array_keys($wrong), 'Every wrong field is named');
});

test('berth preferences are used for suggested seats', function () {
    use_booking_database();
    $people = [person(berth: 3), person(berth: 1)];
    $order = order_for(day(5), 'SL', $people);
    $given = check_order($order)['seats'];
    same([3, 1], [$given[0]['berth'], $given[1]['berth']], 'Upper, then lower');
});

test('a successful payment creates one complete booking, even when sent twice', function () {
    $c = use_booking_database();
    $user = booker();
    $before = counts($c);
    $order = order_for(day(6), '3A', [person(), person('Male', 40)]);
    $reference = start_payment($user, $order);
    same($before, counts($c), 'Nothing is booked before payment');
    $first = finish_payment($user, $reference, 'simulated_card', true);
    $second = finish_payment($user, $reference, 'simulated_upi', true);
    same(['succeeded', $first['booking_id'], 'simulated_card'], [$second['status'], $second['booking_id'], $second['method']], 'Second request');
    same([$before[0] + 1, $before[1] + 2, $before[2] + 2], counts($c), 'Rows added');
    same(null, $second['trip'], 'Order details are cleared from the payment');
    $ticket = booking_of($user, $first['booking_reference']);
    same(['confirmed', 'succeeded', 2], [$ticket['status'], $ticket['payment_status'], count($ticket['passengers'])], 'Ticket');
    same((int) $ticket['ticket_amount'], 2 * $ticket['fare_each'], 'Fare breakdown');
    check(preg_match('/^[1-9]\d{9}$/', $ticket['pnr']) === 1 && preg_match('/^[0-9a-f]{16}$/', $ticket['reference']) === 1, 'PNR and reference');
});

test('failed, late and changed payments book nothing', function () {
    $c = use_booking_database();
    $user = booker();
    $before = counts($c);
    $order = order_for(day(7));

    $declined = start_payment($user, $order);
    same(['failed', 'declined'], array_values(array_intersect_key(finish_payment($user, $declined, 'simulated_upi', false), ['status' => 1, 'failure' => 1])), 'Declined');
    same('failed', finish_payment($user, $declined, 'simulated_upi', true)['status'], 'A failed payment cannot succeed later');

    $late = start_payment($user, $order);
    db_query('UPDATE payments SET created_at = NOW() - INTERVAL 31 MINUTE WHERE reference = ?', [$late]);
    same('expired', finish_payment($user, $late, 'simulated_upi', true)['failure'], 'Too late');

    $changed = start_payment($user, $order);
    $c->query("UPDATE train_class SET minimum_fare = minimum_fare + 1000 WHERE class_code = 'SL'");
    try {
        same('changed', finish_payment($user, $changed, 'simulated_upi', true)['failure'], 'Fare changed');
    } finally {
        $c->query("UPDATE train_class SET minimum_fare = minimum_fare - 1000 WHERE class_code = 'SL'");
    }
    refused('method', fn () => finish_payment($user, start_payment($user, $order), 'real_card', true), 'Unknown method');
    same($before, counts($c), 'Rows');
});

test('orders are checked against the database, not trusted', function () {
    use_booking_database();
    $user = booker();
    $order = order_for(day(10));
    $try = fn (string $kind, array $change, string $message) => refused($kind, fn () => start_payment($user, $change + $order), $message);
    $try('seats', ['seats' => []], 'No seat');
    $try('seats', ['seats' => [999999]], 'Seat of no train');
    $try('seats', ['seats' => [seats_on($order['train'], '2A', $order['date'])[0]['id'] ?? 999998]], 'Seat of another class');
    $try('seats', ['passengers' => [person(), person()], 'seats' => [$order['seats'][0], $order['seats'][0]]], 'One seat for two people');
    $try('changed', ['date' => day(-1)->format('Y-m-d')], 'Yesterday');
    $try('changed', ['date' => day(200)->format('Y-m-d')], 'Too far ahead');
    $try('changed', ['train' => 999999], 'Unknown train');
    $try('changed', ['class' => 'EC'], 'Class the train does not have');
    $try('changed', ['quota' => 3], 'Quota rule not met');
    $try('changed', ['quota' => 5], 'Tatkal too early');
});

test('a class sells out at its last seat', function () {
    use_booking_database();
    $date = day(11);
    $train = direct_trains('ADRA', 'KGP', $date, 'FC')[0];
    foreach ([6, 6] as $people) {
        booked(booker(), order_for($date, 'FC', array_fill(0, $people, person())));
    }
    same(0, direct_trains('ADRA', 'KGP', $date, 'FC')[0]['classes']['FC']['free'], 'Free seats');
    same(12, trains_on([$train['id']], day(18))[$train['id']]['classes']['FC']['free'], 'Same train a week later');
    $seat = seats_on($train['id'], 'FC', $date->format('Y-m-d'))[0]['id'];
    $late = ['date' => $date->format('Y-m-d'), 'seats' => [$seat]] + order_for(day(18), 'FC');
    refused('seat_taken', fn () => start_payment(booker(), $late), 'Booking a full class');
});

test('six people paying for the same seat at the same moment: one gets it', function () {
    $c = use_booking_database();
    $order = order_for(day(12));
    $attempts = [];
    for ($i = 0; $i < 6; $i++) {
        $user = booker();
        $attempts[] = [(string) $user, start_payment($user, $order)];
    }
    $before = counts($c);
    $results = at_once($c, '$p = finish_payment((int) $argv[3], $argv[4], "simulated_upi", true); echo $p["status"], $p["failure"];', $attempts);
    sort($results);
    same(['failedseat_taken', 'failedseat_taken', 'failedseat_taken', 'failedseat_taken', 'failedseat_taken', 'succeeded'], $results, 'Results');
    same([$before[0] + 1, $before[1] + 1, $before[2] + 1], counts($c), 'Rows added');
});

test('one payment sent four times at the same moment books once', function () {
    $c = use_booking_database();
    $user = booker();
    $reference = start_payment($user, order_for(day(13)));
    $before = counts($c);
    $results = at_once($c, '$p = finish_payment((int) $argv[3], $argv[4], "simulated_upi", true); echo $p["status"], $p["booking_id"];', array_fill(0, 4, [(string) $user, $reference]));
    same(1, count(array_unique($results)), 'Every request reports the same booking: ' . implode(' ', $results));
    check(str_starts_with($results[0], 'succeeded'), $results[0]);
    same($before[0] + 1, counts($c)[0], 'Bookings');
});

test('cancelling frees seats, keeps the record, and is only for the owner', function () {
    $c = use_booking_database();
    [$owner, $stranger] = [booker(), booker()];
    $order = order_for(day(14), 'SL', [person(), person('Male', 40)]);
    $ticket = booked($owner, $order);
    same(null, booking_of($stranger, $ticket['reference']), 'Stranger with the reference');
    same(null, booking_of($stranger, $ticket['pnr']), 'Stranger with the PNR');
    same(null, payment_of($stranger, $ticket['payment_reference']), 'Stranger with the payment');
    refused('missing', fn () => finish_payment($stranger, $ticket['payment_reference'], 'simulated_upi', true), 'Paying as a stranger');
    same(false, cancel_booking($stranger, $ticket['reference']), 'Cancelling as a stranger');
    same('confirmed', booking_of($owner, $ticket['reference'])['status'], 'Still confirmed');

    same(true, cancel_booking($owner, $ticket['reference']), 'Cancelling as the owner');
    same(false, cancel_booking($owner, $ticket['reference']), 'Cancelling twice');
    $after = booking_of($owner, $ticket['reference']);
    same(['cancelled', 'refunded', 2, $ticket['pnr']], [$after['status'], $after['payment_status'], count($after['passengers']), $after['pnr']], 'Kept record');
    same($order['seats'], order_for(day(14), 'SL', [person(), person('Male', 40)])['seats'], 'The same seats are offered again');
    booked($stranger, $order);

    $gone = booked($owner, order_for(day(15)));
    db_query('UPDATE booking SET departs_at = NOW() - INTERVAL 1 HOUR, arrives_at = NOW() + INTERVAL 1 HOUR WHERE id = ?', [$gone['id']]);
    same(false, cancel_booking($owner, $gone['reference']), 'Cancelling after departure');
    same(1, value($c, 'SELECT COUNT(*) FROM seat_reservations WHERE booking_id = ?', [$gone['id']]), 'Its seat');
});

test('QR codes match ones confirmed with a separate decoder', function () {
    foreach (['Or2S' => 21, 'Or2S demonstration ticket, not valid for travel. PNR 4829157730' => 37] as $text => $size) {
        $modules = QrCode::modules($text);
        same([$size, $size], [count($modules), count($modules[0])], 'Size');
        same(QR_FINGERPRINTS[$text], hash('sha256', implode('', array_map(fn ($row) => implode('', array_map('intval', $row)), $modules))), $text);
    }
    check(!str_contains(QrCode::svg('x', '"><script>'), '<script>'), 'Label is escaped');
});

test('bookings made before migration 006 get a reference and fare', function () {
    $c = fresh_database();
    run_migrations($c, ROOT . '/database/migrations', upTo: 5);
    $user = add_user($c, 'old@example.invalid');
    foreach (['1000000001', '1000000002'] as $pnr) {
        db_query("INSERT INTO booking (user_id, train_id, class_id, quota_id, person, ticket_amount, pnr, journey_date, from_stop_id, to_stop_id, departs_at, arrives_at, payment_method)
            SELECT ?, id, 1, 1, 2, 301, ?, '2027-01-10', from_stop_id, to_stop_id, '2027-01-10 06:00', '2027-01-10 09:00', 'simulated_upi' FROM trains LIMIT 1", [$user, $pnr], $c);
    }
    run_migrations($c);
    $rows = rows($c, 'SELECT reference, fare_each, distance_km FROM booking');
    check($rows[0]['reference'] !== $rows[1]['reference'] && strlen($rows[0]['reference']) === 16, 'References');
    same(151, (int) $rows[0]['fare_each'], 'Fare each');
    check($rows[0]['distance_km'] > 0, 'Distance');
});
