<?php
declare(strict_types=1);

require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/bookings.php';

/**
 * Every change an admin can make, and the figures on the dashboard.
 * Pages call require_admin() first, which stops view-only visitors.
 */
const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const LONGEST_JOURNEY_MINUTES = 2880;
const MOST_STOPS = 12;

/** Seats in one new coach of each class, and the repeating order of berths, as in migration 005. */
const COACH_PLANS = [
    'FC' => [12, [1, 3]], '1AC' => [12, [1, 3]], '2A' => [24, [1, 3, 1, 3, 4, 5]], '3A' => [32, [1, 2, 3, 1, 2, 3, 4, 5]],
    'CC' => [40, [6, 8, 8, 7, 6]], 'SL' => [40, [1, 2, 3, 1, 2, 3, 4, 5]], 'EC' => [24, [6, 8, 8, 6]], '2S' => [48, [6, 7, 8, 8, 7, 6]],
];

/** Raised with one message per field when a form cannot be saved. */
final class FormProblem extends RuntimeException
{
    public function __construct(public readonly array $fields)
    {
        parent::__construct(implode(' ', $fields));
    }
}

/** Runs $body in one transaction, together with its line in the activity log. */
function changing(callable $body): mixed
{
    db()->begin_transaction();
    try {
        $result = $body();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function record_action(array $admin, string $action, string $subject, ?int $id, string $summary): void
{
    db_query('INSERT INTO admin_audit (admin_id, action, subject, subject_id, summary) VALUES (?, ?, ?, ?, ?)',
        [$admin['id'], $action, $subject, $id, mb_substr($summary, 0, 255)]);
}

function divisions(): array
{
    return array_column(db_query('SELECT division_id, div_name FROM division ORDER BY div_name')->fetch_all(MYSQLI_ASSOC), 'div_name', 'division_id');
}

/** @return list<string> "Adra Junction (ADRA)" for every station, for suggestions while typing */
function all_station_labels(): array
{
    return array_column(db_query("SELECT CONCAT(stop_name, ' (', stop_code, ')') FROM stops ORDER BY stop_name")->fetch_all(), 0);
}

/** Finds any station, including ones without trains, by code, exact name or label. */
function any_station(string $typed): ?int
{
    $typed = trim($typed);
    $code = preg_match('/\(([^()]+)\)$/', $typed, $match) === 1 ? $match[1] : $typed;
    $id = db_query('SELECT stop_id FROM stops WHERE stop_code = ?', [$code])->fetch_row()[0] ?? null;
    if ($id === null) {
        $named = db_query('SELECT stop_id FROM stops WHERE stop_name = ? LIMIT 2', [$typed])->fetch_all();
        $id = count($named) === 1 ? $named[0][0] : null;
    }
    return $id;
}

function whole_number(string $text, int $lowest, int $highest): ?int
{
    return preg_match('/^\d{1,6}$/', $text) === 1 && (int) $text >= $lowest && (int) $text <= $highest ? (int) $text : null;
}

function title_problem(string $name, int $longest = 80): ?string
{
    return mb_strlen($name) < 2 || mb_strlen($name) > $longest || preg_match('/[\p{C}<>]/u', $name) === 1
        ? "Use 2 to $longest letters, numbers and ordinary punctuation." : null;
}

/* ---- Trains ---- */

/** Locks a train for the rest of the transaction, so it cannot be booked and changed at once. */
function lock_train(int $id): array
{
    db_query('SELECT id FROM trains WHERE id = ? FOR UPDATE', [$id]);
    return train_details($id) ?? throw new FormProblem(['general' => 'This train no longer exists.']);
}

/**
 * Creates a train, or updates one when $id is given.
 *
 * @param array{number: string, name: string, from: string, to: string, distance: string, division: string, active: bool, classes: list<string>} $form
 */
function save_train(array $admin, ?int $id, array $form): int
{
    $number = whole_number($form['number'], 1, 99999);
    $distance = whole_number($form['distance'], 1, 5000);
    $name = clean_name($form['name']);
    $from = any_station($form['from']);
    $to = any_station($form['to']);
    $classes = array_values(array_intersect(array_keys(COACH_PLANS), $form['classes']));
    $problems = array_filter([
        'number' => $number === null ? 'Use a number from 1 to 99999.' : null,
        'name' => title_problem($name),
        'from' => $from === null ? 'Choose a station from the list.' : null,
        'to' => $to === null ? 'Choose a station from the list.' : ($from === $to ? 'Choose a different station from the start.' : null),
        'distance' => $distance === null ? 'Use whole kilometres, from 1 to 5000.' : null,
        'division' => isset(divisions()[(int) $form['division']]) ? null : 'Choose a division.',
        'classes' => $classes === [] ? 'Choose at least one class.' : null,
    ]);
    if ($problems !== []) {
        throw new FormProblem($problems);
    }
    try {
        return changing(function () use ($admin, $id, $form, $number, $distance, $name, $from, $to, $classes) {
            $values = [$number, $name, $distance, (int) $form['division'], $from, $to, (int) $form['active']];
            if ($id === null) {
                db_query('INSERT INTO trains (train_num, train_name, distance, division_id, from_stop_id, to_stop_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
                $id = db()->insert_id;
                record_action($admin, 'Created', 'train', $id, "$number $name");
            } else {
                $old = lock_train($id);
                $moved = $old['from_stop_id'] !== $from || $old['to_stop_id'] !== $to;
                if ($moved && $old['upcoming'] > 0) {
                    throw new FormProblem(['from' => 'Passengers hold tickets for this route. Switch this train off and create a new one instead.']);
                }
                foreach ($old['stops'] as $stop) {
                    if (in_array($stop['stop_id'], [$from, $to], true) || $stop['distance_km'] >= $distance) {
                        throw new FormProblem(['distance' => "This does not fit the stop at {$stop['name']}. Change the timetable first."]);
                    }
                }
                db_query('UPDATE trains SET train_num = ?, train_name = ?, distance = ?, division_id = ?, from_stop_id = ?, to_stop_id = ?, is_active = ? WHERE id = ?', [...$values, $id]);
                $changes = array_keys(array_filter([
                    'number' => (int) $old['train_num'] !== $number, 'name' => $old['train_name'] !== $name, 'distance' => (int) round($old['distance']) !== $distance,
                    'route' => $moved, 'division' => (int) $old['division_id'] !== (int) $form['division'],
                    $form['active'] ? 'switched on' : 'switched off' => (bool) $old['is_active'] !== $form['active'],
                    'classes' => array_diff($old['classes'], $classes) !== [] || array_diff($classes, $old['classes']) !== [],
                ]));
                record_action($admin, 'Updated', 'train', $id, "$number $name: " . ($changes === [] ? 'no changes' : implode(', ', $changes)));
            }
            offer_classes($id, $classes);
            return $id;
        });
    } catch (mysqli_sql_exception $error) {
        throw $error->getCode() === 1062 ? new FormProblem(['number' => 'Another train already has this number.']) : $error;
    }
}

/** Seats are added the first time a class is offered, and only marked as not sold when it is withdrawn. */
function offer_classes(int $train, array $codes): void
{
    db_query('UPDATE train_seats s JOIN train_class c ON c.class_id = s.class_id SET s.is_active = c.class_code IN ('
        . implode(',', array_fill(0, count($codes), '?')) . ') WHERE s.train_id = ?', [...$codes, $train]);
    foreach ($codes as $code) {
        if (db_query('SELECT 1 FROM train_seats s JOIN train_class c ON c.class_id = s.class_id WHERE s.train_id = ? AND c.class_code = ? LIMIT 1', [$train, $code])->fetch_row() !== null) {
            continue;
        }
        [$seats, $berths] = COACH_PLANS[$code];
        for ($seat = 1; $seat <= $seats; $seat++) {
            db_query("INSERT INTO train_seats (train_id, class_id, coach, seat_no, berth_id) SELECT ?, class_id, CONCAT(coach_prefix, '1'), ?, ? FROM train_class WHERE class_code = ?",
                [$train, $seat, $berths[($seat - 1) % count($berths)], $code]);
        }
    }
}

/** @param array<string, array{rate: string, minimum: string}> $fares by class code */
function save_fares(array $admin, array $fares): void
{
    $problems = $clean = [];
    foreach (array_keys(COACH_PLANS) as $code) {
        $rate = $fares[$code]['rate'] ?? '';
        $minimum = whole_number($fares[$code]['minimum'] ?? '', 1, 9999);
        if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $rate) !== 1 || (float) $rate <= 0) {
            $problems["$code-rate"] = 'Use 0.01 to 99.99.';
        }
        if ($minimum === null) {
            $problems["$code-minimum"] = 'Use 1 to 9999.';
        }
        $clean[$code] = [$rate, $minimum];
    }
    if ($problems !== []) {
        throw new FormProblem($problems);
    }
    changing(function () use ($admin, $clean) {
        $changed = [];
        foreach ($clean as $code => [$rate, $minimum]) {
            db_query('UPDATE train_class SET fare_per_km = ?, minimum_fare = ? WHERE class_code = ?', [$rate, $minimum, $code]);
            if (db()->affected_rows > 0) {
                $changed[] = "$code ₹$rate a km, minimum ₹$minimum";
            }
        }
        if ($changed !== []) {
            record_action($admin, 'Updated', 'fares', null, implode('; ', $changed));
        }
    });
}

/* ---- Timetable ---- */

function clock_minutes(string $time): ?int
{
    return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $match) === 1 ? (int) $match[1] * 60 + (int) $match[2] : null;
}

/**
 * Saves when a train runs and where it stops. Stop times are clock times in travel order, so each
 * one is taken as the next time the clock shows it.
 *
 * @param array{departs: string, arrives: string, day: string, days: list<string>, stops: list<array{order: string, station: string, arrives: string, halt: string, km: string}>} $form
 */
function save_timetable(array $admin, int $id, array $form): void
{
    $departs = clock_minutes($form['departs']);
    $arrives = clock_minutes($form['arrives']);
    $day = whole_number($form['day'], 0, 2);
    $days = array_values(array_intersect(DAYS, $form['days']));
    $duration = $departs === null || $arrives === null || $day === null ? null : $arrives - $departs + 1440 * $day;
    $problems = array_filter([
        'departs' => $departs === null ? 'Enter a time.' : null,
        'arrives' => $arrives === null ? 'Enter a time.' : ($duration !== null && ($duration < 5 || $duration > LONGEST_JOURNEY_MINUTES)
            ? 'The train must arrive 5 minutes to 48 hours after it leaves.' : null),
        'day' => $day === null ? 'Choose a day.' : null,
        'days' => $days === [] ? 'Choose at least one day.' : null,
    ]);
    if ($problems !== []) {
        throw new FormProblem($problems);
    }
    changing(function () use ($admin, $id, $form, $days, $day, $departs, $duration) {
        $train = lock_train($id);
        $rows = array_filter(array_slice($form['stops'], 0, MOST_STOPS + 3, true), fn ($row) => trim($row['station']) !== '');
        uasort($rows, fn ($a, $b) => (int) $a['order'] <=> (int) $b['order']);
        $problems = $stops = [];
        $seen = [$train['from_stop_id'], $train['to_stop_id']];
        $left = $kilometres = 0;
        foreach ($rows as $i => $row) {
            $station = any_station($row['station']);
            $clock = clock_minutes($row['arrives']);
            $halt = whole_number($row['halt'], 1, 60);
            $km = whole_number($row['km'], 1, 5000);
            $after = $clock === null ? null : ($clock - $departs + 2880) % 1440;
            while ($after !== null && $after <= $left) {
                $after += 1440;
            }
            $problem = match (true) {
                $station === null => 'Choose a station from the list.',
                in_array($station, $seen, true) => 'This station is already on the route.',
                $after === null => 'Enter an arrival time.',
                $halt === null => 'Stops last 1 to 60 minutes.',
                $after + $halt >= $duration => 'This stop does not fit before the train reaches its last station.',
                $km === null || $km <= $kilometres || $km >= $train['distance'] => 'Distances must grow along the route and stay under ' . round($train['distance']) . ' km.',
                default => null,
            };
            if ($problem !== null) {
                $problems["stop-$i"] = $problem;
                continue;
            }
            [$seen[], $left, $kilometres] = [$station, $after + $halt, $km];
            $stops[] = [$id, count($stops) + 1, $station, $after, $halt, $km];
        }
        if (count($rows) > MOST_STOPS) {
            $problems['stops'] = 'Use at most ' . MOST_STOPS . ' stops.';
        }
        if ($problems !== []) {
            throw new FormProblem($problems);
        }
        db_query(
            'INSERT INTO timetable (train_id, depart_time, arrive_time, arrive_day, runs_on) VALUES (?, ?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE depart_time = new.depart_time, arrive_time = new.arrive_time, arrive_day = new.arrive_day, runs_on = new.runs_on',
            [$id, $form['departs'], $form['arrives'], $day, implode(',', $days)]
        );
        db_query('DELETE FROM train_stops WHERE train_id = ?', [$id]);
        foreach ($stops as $stop) {
            db_query('INSERT INTO train_stops (train_id, position, stop_id, arrives_after, halt_minutes, distance_km) VALUES (?, ?, ?, ?, ?, ?)', $stop);
        }
        record_action($admin, 'Updated', 'timetable', $id,
            "{$train['train_num']} {$train['train_name']}: {$form['departs']} to {$form['arrives']}, " . count($days) . ' days a week, ' . count($stops) . ' stops');
    });
}

/* ---- Stations ---- */

function save_station(array $admin, ?int $id, array $form): int
{
    $code = strtoupper(trim($form['code']));
    $name = clean_name($form['name']);
    $problems = array_filter([
        'code' => preg_match('/^[A-Z]{1,8}$/', $code) === 1 ? null : 'Use 1 to 8 letters, such as ADRA.',
        'name' => title_problem($name),
        'division' => isset(divisions()[(int) $form['division']]) ? null : 'Choose a division.',
    ]);
    if ($problems === []) {
        $same = db_query('SELECT stop_code FROM stops WHERE stop_name = ? AND stop_id <> ? LIMIT 1', [$name, $id ?? 0])->fetch_row();
        $before = $id === null ? null : (db_query('SELECT stop_name FROM stops WHERE stop_id = ?', [$id])->fetch_row() ?? throw new FormProblem(['name' => 'This station no longer exists.']))[0];
        if ($same !== null && $before !== $name) {
            $problems['name'] = "Station {$same[0]} already has this name.";
        }
    }
    if ($problems !== []) {
        throw new FormProblem($problems);
    }
    try {
        return changing(function () use ($admin, $id, $code, $name, $form) {
            if ($id === null) {
                db_query('INSERT INTO stops (stop_code, stop_name, division_id) VALUES (?, ?, ?)', [$code, $name, (int) $form['division']]);
                $new = db()->insert_id;
                record_action($admin, 'Created', 'station', $new, "$code $name");
                return $new;
            }
            db_query('UPDATE stops SET stop_code = ?, stop_name = ?, division_id = ? WHERE stop_id = ?', [$code, $name, (int) $form['division'], $id]);
            record_action($admin, 'Updated', 'station', $id, "$code $name");
            return $id;
        });
    } catch (mysqli_sql_exception $error) {
        throw $error->getCode() === 1062 ? new FormProblem(['code' => 'Another station already has this code.']) : $error;
    }
}

/** Deletes a station that nothing refers to. MySQL itself refuses to delete one that is in use. */
function delete_station(array $admin, int $id): bool
{
    try {
        return changing(function () use ($admin, $id) {
            $station = db_query('SELECT stop_code, stop_name FROM stops WHERE stop_id = ? FOR UPDATE', [$id])->fetch_row();
            if ($station === null) {
                return false;
            }
            db_query('DELETE FROM stops WHERE stop_id = ?', [$id]);
            record_action($admin, 'Deleted', 'station', $id, implode(' ', $station));
            return true;
        });
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1451) {
            return false;
        }
        throw $error;
    }
}

/* ---- Users ---- */

function set_user_status(array $admin, int $id, string $status): bool
{
    return changing(function () use ($admin, $id, $status) {
        db_query('UPDATE users SET status = ? WHERE id = ? AND is_demo = FALSE', [$status, $id]);
        $changed = db()->affected_rows > 0;
        if ($changed) {
            record_action($admin, $status === 'active' ? 'Enabled' : 'Disabled', 'user', $id, "Account number $id");
        }
        return $changed;
    });
}

/* ---- Lists and figures ---- */

/** One page of rows. $from is everything after FROM, with its values. */
function page_of(string $columns, string $from, string $order, array $values, int $page, int $size = 25): array
{
    $total = (int) db_query("SELECT COUNT(*) FROM $from", $values)->fetch_row()[0];
    $pages = max(1, (int) ceil($total / $size));
    $page = min(max(1, $page), $pages);
    return [
        'rows' => db_query("SELECT $columns FROM $from ORDER BY $order LIMIT ? OFFSET ?", [...$values, $size, ($page - 1) * $size])->fetch_all(MYSQLI_ASSOC),
        'total' => $total, 'page' => $page, 'pages' => $pages,
    ];
}

function text_match(string $search): string
{
    return '%' . addcslashes($search, '%_\\') . '%';
}

function dashboard_counts(): array
{
    return array_map('intval', db_query(
        "SELECT (SELECT COUNT(*) FROM users WHERE is_demo = FALSE) AS users,
                (SELECT COUNT(*) FROM users WHERE is_demo AND demo_expires_at > NOW()) AS visitors,
                (SELECT COUNT(*) FROM trains) AS trains, (SELECT COUNT(*) FROM trains WHERE is_active) AS active_trains,
                (SELECT COUNT(*) FROM stops) AS stations,
                (SELECT COUNT(*) FROM booking) AS bookings,
                (SELECT COUNT(*) FROM booking WHERE status = 'confirmed') AS confirmed,
                (SELECT COUNT(*) FROM booking WHERE status = 'cancelled') AS cancelled"
    )->fetch_assoc());
}

/** @return array<string, array{number: int, amount: int}> simulated payments by result */
function payment_figures(): array
{
    $figures = array_fill_keys(['succeeded', 'refunded', 'failed'], ['number' => 0, 'amount' => 0]);
    foreach (db_query("SELECT status, COUNT(*) AS number, SUM(amount) AS amount FROM payments WHERE status <> 'started' GROUP BY status") as $row) {
        $figures[$row['status']] = ['number' => (int) $row['number'], 'amount' => (int) $row['amount']];
    }
    return $figures;
}

/** @return array<string, int> tickets booked on each of the last $days days, oldest first */
function booking_trend(int $days = 30): array
{
    $found = array_column(db_query('SELECT DATE(book_date) AS day, COUNT(*) AS number FROM booking WHERE book_date >= CURDATE() - INTERVAL ? DAY GROUP BY day', [$days - 1])->fetch_all(MYSQLI_ASSOC), 'number', 'day');
    $trend = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $trend[$day] = (int) ($found[$day] ?? 0);
    }
    return $trend;
}

function popular_routes(int $limit = 6): array
{
    return db_query("SELECT from_name, to_name, COUNT(*) AS tickets, SUM(person) AS passengers FROM booking
        GROUP BY from_name, to_name ORDER BY tickets DESC, from_name, to_name LIMIT ?", [$limit])->fetch_all(MYSQLI_ASSOC);
}

/** Trains with the most reserved seats over the next week, and the share of their seats that is. */
function train_usage(int $limit = 6): array
{
    $rows = db_query(
        "SELECT t.id, t.train_num, t.train_name, tt.runs_on, COUNT(*) AS reserved,
                (SELECT COUNT(*) FROM train_seats s WHERE s.train_id = t.id AND s.is_active) AS seats
           FROM seat_reservations r JOIN booking b ON b.id = r.booking_id JOIN trains t ON t.id = b.train_id LEFT JOIN timetable tt ON tt.train_id = t.id
          WHERE r.journey_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 6 DAY
          GROUP BY t.id, tt.runs_on ORDER BY reserved DESC, t.train_num LIMIT ?",
        [$limit]
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$row) {
        $row['offered'] = $row['seats'] * max(1, count(array_filter(explode(',', (string) $row['runs_on']))));
        $row['share'] = min(100, 100 * $row['reserved'] / max(1, $row['offered']));
    }
    return $rows;
}
