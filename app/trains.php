<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

const BOOKING_DAYS_AHEAD = 120;
const BOOKING_CLOSES_MINUTES = 15;
const TRANSFER_MINUTES = 30;
const TRANSFER_MAXIMUM_MINUTES = 1080;
const MOST_LEGS = 6;

/** Stations that have at least one active train, by code. */
function served_stations(): array
{
    static $stations = null;
    return $stations ??= array_column(db_query(
        'SELECT stop_code AS code, stop_name AS name FROM stops
          WHERE stop_id IN (SELECT from_stop_id FROM trains JOIN timetable ON train_id = trains.id WHERE is_active
                             UNION SELECT to_stop_id FROM trains JOIN timetable ON train_id = trains.id WHERE is_active)
          ORDER BY stop_name'
    )->fetch_all(MYSQLI_ASSOC), 'name', 'code');
}

/** Finds the station meant by "Adra Junction (ADRA)", "adra" or "Adra Junction". Null when unclear. */
function find_station(string $typed): ?string
{
    $typed = mb_strtolower(trim($typed));
    if ($typed === '') {
        return null;
    }
    $partial = [];
    foreach (served_stations() as $code => $name) {
        $lower = mb_strtolower($name);
        if (in_array($typed, [mb_strtolower($code), $lower, $lower . ' (' . mb_strtolower($code) . ')'], true)) {
            return $code;
        }
        if (str_starts_with($lower, $typed)) {
            $partial[] = $code;
        }
    }
    return count($partial) === 1 ? $partial[0] : null;
}

function station_label(string $code): string
{
    return (served_stations()[$code] ?? $code) . ' (' . $code . ')';
}

function train_classes(): array
{
    static $classes = null;
    return $classes ??= array_map(t(...), array_column(db_query('SELECT class_code, class_name FROM train_class ORDER BY class_id')->fetch_all(MYSQLI_ASSOC), 'class_name', 'class_code'));
}

/** "Sleeper (SL)" becomes "Sleeper". */
function class_title(string $code): string
{
    return trim(preg_replace('/\s*\([^)]*\)$/', '', train_classes()[$code] ?? $code));
}

/** A date typed as YYYY-MM-DD, or null when it is not a real date. */
function read_date(string $text): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
    return $date !== false && $date->format('Y-m-d') === $text ? $date : null;
}

function date_problem(?DateTimeImmutable $date): ?string
{
    $today = new DateTimeImmutable('today');
    if ($date === null) {
        return t('Choose a journey date.');
    }
    if ($date < $today) {
        return t('Choose today or a later date.');
    }
    return $date > $today->modify('+' . BOOKING_DAYS_AHEAD . ' days')
        ? t('Bookings open %d days ahead. Choose an earlier date.', BOOKING_DAYS_AHEAD) : null;
}

/** The whole active timetable, for route search. Small enough to read at once. */
function timetable(): array
{
    static $rows = null;
    return $rows ??= db_query(
        'SELECT t.id, f.stop_code AS origin, d.stop_code AS destination, tt.depart_time, tt.arrive_time, tt.arrive_day, tt.runs_on
           FROM trains t JOIN timetable tt ON tt.train_id = t.id
           JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
          WHERE t.is_active ORDER BY tt.depart_time, t.id'
    )->fetch_all(MYSQLI_ASSOC);
}

/**
 * Trains leaving on one date that can still be booked, in departure order, with fares and free seats.
 *
 * @param list<int> $trainIds
 * @return array<int, array> keyed by train ID
 */
function trains_on(array $trainIds, DateTimeImmutable $date): array
{
    if ($trainIds === []) {
        return [];
    }
    $day = $date->format('Y-m-d');
    $rows = db_query(
        'SELECT t.id, t.train_num, t.train_name, t.distance, t.from_stop_id, t.to_stop_id,
                f.stop_code AS origin, f.stop_name AS origin_name, d.stop_code AS destination, d.stop_name AS destination_name,
                tt.depart_time, tt.arrive_time, tt.arrive_day,
                c.class_id, c.class_code, c.class_name, c.fare_per_km, c.minimum_fare,
                GREATEST(c.minimum_fare, CEIL(ROUND(t.distance * c.fare_per_km, 2))) AS fare,
                COUNT(s.id) AS seats, COUNT(s.id) - COUNT(r.train_seat_id) AS free
           FROM trains t
           JOIN stops f ON f.stop_id = t.from_stop_id
           JOIN stops d ON d.stop_id = t.to_stop_id
           JOIN timetable tt ON tt.train_id = t.id AND FIND_IN_SET(?, tt.runs_on)
           JOIN train_seats s ON s.train_id = t.id AND s.is_active
           JOIN train_class c ON c.class_id = s.class_id
           LEFT JOIN seat_reservations r ON r.train_seat_id = s.id AND r.journey_date = ?
          WHERE t.is_active AND t.id IN (' . implode(',', array_fill(0, count($trainIds), '?')) . ')
          GROUP BY t.id, tt.id, c.class_id
          ORDER BY tt.depart_time, t.id, fare',
        [$date->format('D'), $day, ...$trainIds]
    );

    $closes = new DateTimeImmutable('+' . BOOKING_CLOSES_MINUTES . ' minutes');
    $trains = [];
    foreach ($rows as $row) {
        if (!isset($trains[$row['id']])) {
            $departs = new DateTimeImmutable("$day {$row['depart_time']}");
            if ($departs < $closes) {
                continue;
            }
            $arrives = (new DateTimeImmutable("$day {$row['arrive_time']}"))->modify("+{$row['arrive_day']} days");
            $trains[$row['id']] = [
                'id' => (int) $row['id'],
                'number' => (int) $row['train_num'],
                'name' => $row['train_name'],
                'origin' => $row['origin'],
                'origin_name' => $row['origin_name'],
                'origin_id' => (int) $row['from_stop_id'],
                'destination' => $row['destination'],
                'destination_name' => $row['destination_name'],
                'destination_id' => (int) $row['to_stop_id'],
                'distance' => (int) round($row['distance']),
                'date' => $day,
                'departs' => $departs,
                'arrives' => $arrives,
                'minutes' => minutes_between($departs, $arrives),
                'classes' => [],
            ];
        }
        $trains[$row['id']]['classes'][$row['class_code']] = [
            'id' => (int) $row['class_id'],
            'code' => $row['class_code'],
            'name' => $row['class_name'],
            'fare' => (int) $row['fare'],
            'per_km' => (float) $row['fare_per_km'],
            'minimum' => (int) $row['minimum_fare'],
            'seats' => (int) $row['seats'],
            'free' => (int) $row['free'],
        ];
    }
    return $trains;
}

/** Direct trains between two stations on one date. With a class, only trains that offer it. */
function direct_trains(string $fromCode, string $toCode, DateTimeImmutable $date, ?string $class = null): array
{
    $ids = [];
    foreach (timetable() as $row) {
        if ($row['origin'] === $fromCode && $row['destination'] === $toCode) {
            $ids[] = (int) $row['id'];
        }
    }
    $trains = array_values(trains_on($ids, $date));
    return $class === null ? $trains : array_values(array_filter($trains, fn ($train) => isset($train['classes'][$class])));
}

/** The next date after $date with a bookable direct train, within two weeks. */
function next_direct_date(string $fromCode, string $toCode, DateTimeImmutable $date, ?string $class = null): ?DateTimeImmutable
{
    for ($days = 1; $days <= 14; $days++) {
        $day = $date->modify("+$days days");
        if (date_problem($day) === null && array_filter(direct_trains($fromCode, $toCode, $day, $class), 'has_free_seat') !== []) {
            return $day;
        }
    }
    return null;
}

/** Stops between a train's first and last station, in order. */
function train_stops(int $trainId): array
{
    return db_query(
        'SELECT s.stop_id, s.stop_code AS code, s.stop_name AS name, ts.arrives_after, ts.halt_minutes, ts.distance_km
           FROM train_stops ts JOIN stops s ON s.stop_id = ts.stop_id WHERE ts.train_id = ? ORDER BY ts.position',
        [$trainId]
    )->fetch_all(MYSQLI_ASSOC);
}

/** Everything about one train, whether or not it is running. */
function train_details(int $id): ?array
{
    $train = db_query(
        "SELECT t.id, t.train_num, t.train_name, t.distance, t.division_id, t.is_active, t.from_stop_id, t.to_stop_id,
                f.stop_code AS origin, f.stop_name AS origin_name, d.stop_code AS destination, d.stop_name AS destination_name,
                tt.depart_time, tt.arrive_time, tt.arrive_day, tt.runs_on,
                (SELECT COUNT(*) FROM booking b WHERE b.train_id = t.id AND b.status = 'confirmed' AND b.departs_at > NOW()) AS upcoming
           FROM trains t JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
           LEFT JOIN timetable tt ON tt.train_id = t.id WHERE t.id = ?",
        [$id]
    )->fetch_assoc();
    if ($train !== null) {
        $train['stops'] = train_stops($id);
        $train['classes'] = array_column(db_query(
            'SELECT DISTINCT c.class_code FROM train_seats s JOIN train_class c ON c.class_id = s.class_id WHERE s.train_id = ? AND s.is_active ORDER BY 1', [$id]
        )->fetch_all(), 0);
    }
    return $train;
}

function has_free_seat(array $train): bool
{
    return array_sum(array_column($train['classes'], 'free')) > 0;
}

/**
 * Breadth-first search over the station map. Yields routes in order of their number of trains, so the
 * first route that turns out to be possible always has the fewest changes.
 *
 * @return Generator<list<string>> station codes from start to finish, never visiting one twice
 */
function routes_by_changes(array $timetable, string $from, string $to): Generator
{
    if ($from === $to) {
        return;
    }
    $next = [];
    foreach ($timetable as $row) {
        $next[$row['origin']][$row['destination']] = true;
    }
    for ($queue = [[$from]], $read = 0; $read < count($queue) && $read < 5000; $read++) {
        $route = $queue[$read];
        foreach (array_keys($next[end($route)] ?? []) as $station) {
            if ($station === $to) {
                yield [...$route, $station];
            } elseif (!in_array($station, $route, true) && count($route) < MOST_LEGS) {
                $queue[] = [...$route, $station];
            }
        }
    }
}

/**
 * Connecting journeys with the fewest possible changes, leaving on $date.
 * Every leg is a separate train that has to be booked as its own ticket.
 *
 * @return list<array{legs: list<array>, waits: list<int>, minutes: int, fare: int}>
 */
function connecting_journeys(string $from, string $to, DateTimeImmutable $date, ?string $class = null, int $limit = 4): array
{
    $found = [];
    $legs = null;
    foreach (routes_by_changes(timetable(), $from, $to) as $route) {
        if (count($route) < 3) {
            continue; // direct trains are shown separately
        }
        if ($legs !== null && count($route) - 1 > $legs) {
            break; // everything after this needs more changes
        }
        foreach (bookable_departures($route[0], $route[1], $date) as $first) {
            $journey = follow_route($route, $first);
            if ($journey !== null) {
                $found[] = $journey;
                $legs = count($route) - 1;
            }
        }
    }

    $journeys = [];
    foreach ($found as $trains) {
        $waits = [];
        $fare = 0;
        foreach ($trains as $i => $train) {
            $offer = leg_class($train, $class);
            $fare += $offer['fare'];
            if ($i > 0) {
                $waits[] = minutes_between($trains[$i - 1]['arrives'], $train['departs']);
            }
        }
        $journeys[] = [
            'legs' => $trains,
            'waits' => $waits,
            'minutes' => minutes_between($trains[0]['departs'], end($trains)['arrives']),
            'fare' => $fare,
        ];
    }
    // Leave out a journey when another one leaves no earlier and arrives no later.
    $end = fn ($journey) => end($journey['legs'])['arrives'];
    $journeys = array_filter($journeys, function ($journey) use ($journeys, $end) {
        foreach ($journeys as $other) {
            $later = $other['legs'][0]['departs'] <=> $journey['legs'][0]['departs'];
            $sooner = $end($journey) <=> $end($other);
            if ($later >= 0 && $sooner >= 0 && $later + $sooner > 0) {
                return false;
            }
        }
        return true;
    });
    usort($journeys, fn ($a, $b) => [$end($a), $a['minutes'], $a['fare']] <=> [$end($b), $b['minutes'], $b['fare']]);
    return array_slice($journeys, 0, $limit);
}

/** Takes the first train that can be caught at each change. Null when a connection is missing. */
function follow_route(array $route, array $first): ?array
{
    $trains = [$first];
    for ($i = 1; $i < count($route) - 1; $i++) {
        $ready = end($trains)['arrives']->modify('+' . TRANSFER_MINUTES . ' minutes');
        $latest = end($trains)['arrives']->modify('+' . TRANSFER_MAXIMUM_MINUTES . ' minutes');
        $next = null;
        foreach ([$ready->setTime(0, 0), $ready->setTime(0, 0)->modify('+1 day')] as $day) {
            foreach (bookable_departures($route[$i], $route[$i + 1], $day) as $train) {
                if ($train['departs'] >= $ready && $train['departs'] <= $latest) {
                    $next = $train;
                    break 2;
                }
            }
        }
        if ($next === null) {
            return null;
        }
        $trains[] = $next;
    }
    return $trains;
}

/** Direct trains with a free seat, remembered because route search asks for the same ones repeatedly. */
function bookable_departures(string $from, string $to, DateTimeImmutable $date): array
{
    static $known = [];
    return $known["$from $to " . $date->format('Y-m-d')] ??= array_values(array_filter(direct_trains($from, $to, $date), 'has_free_seat'));
}

/** The chosen class if the train has a free seat in it, otherwise the cheapest class with one. */
function leg_class(array $train, ?string $class): array
{
    if ($class !== null && ($train['classes'][$class]['free'] ?? 0) > 0) {
        return $train['classes'][$class];
    }
    $free = array_filter($train['classes'], fn ($offer) => $offer['free'] > 0);
    usort($free, fn ($a, $b) => $a['fare'] <=> $b['fare']);
    return $free[0] ?? reset($train['classes']);
}

function minutes_between(DateTimeImmutable $start, DateTimeImmutable $end): int
{
    return intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
}

function duration_text(int $minutes): string
{
    $rest = $minutes % 60;
    return match (true) {
        $minutes < 60 => t('%d min', $minutes),
        $rest === 0 => t('%d h', intdiv($minutes, 60)),
        default => t('%1$d h %2$02d min', intdiv($minutes, 60), $rest),
    };
}

function rupees(int $amount): string
{
    return '₹' . number_format($amount);
}
