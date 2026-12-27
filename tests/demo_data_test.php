<?php
declare(strict_types=1);

const DEMO_STATIONS = ['ADRA', 'BKSC', 'BQA', 'CKP', 'DGHA', 'KGP', 'MDN', 'PRR', 'RNC', 'ROU', 'SRC', 'TATA'];

test('every train has a timetable, seats in at least one class, and a fare', function () {
    same(0, value(migrated(), 'SELECT COUNT(*) FROM trains LEFT JOIN timetable ON train_id = trains.id WHERE train_id IS NULL'), 'Trains without times');
    same(0, value(migrated(), 'SELECT COUNT(*) FROM trains WHERE id NOT IN (SELECT train_id FROM train_seats)'), 'Trains without seats');
    same(0, value(migrated(), 'SELECT COUNT(*) FROM train_seats WHERE berth_id IS NULL'), 'Seats without a type');
    same(0, value(migrated(), 'SELECT COUNT(*) FROM train_class WHERE fare_per_km <= 0 OR minimum_fare <= 0'), 'Classes without a fare');
    same(8, value(migrated(), 'SELECT COUNT(DISTINCT class_id) FROM train_seats'), 'Classes in use');
});

test('trains move at believable speeds', function () {
    $odd = rows(migrated(), 'SELECT train_num FROM trains JOIN timetable ON train_id = trains.id
        WHERE distance / ((TIME_TO_SEC(arrive_time) - TIME_TO_SEC(depart_time)) / 3600 + 24 * arrive_day) NOT BETWEEN 25 AND 90');
    same([], $odd, 'Trains with odd speeds');
});

test('invented trains are marked as demonstrations', function () {
    same(0, value(migrated(), "SELECT COUNT(*) FROM trains WHERE id > 29 AND (train_name NOT LIKE '%(Demo)' OR train_num < 99001)"), 'Unmarked trains');
});

test('direct trains run every day of the week in both directions', function () {
    $routes = rows(migrated(), "SELECT f.stop_code AS a, t.stop_code AS b, BIT_OR(runs_on + 0) AS days
        FROM trains JOIN timetable ON train_id = trains.id
        JOIN stops f ON f.stop_id = from_stop_id JOIN stops t ON t.stop_id = to_stop_id GROUP BY a, b");
    $served = [];
    foreach ($routes as $route) {
        same(127, (int) $route['days'], "Days served from {$route['a']} to {$route['b']}");
        $served[$route['a'] . $route['b']] = true;
    }
    foreach ($routes as $route) {
        check(isset($served[$route['b'] . $route['a']]), "No return train from {$route['b']} to {$route['a']}");
    }
    $stations = array_unique(array_column($routes, 'a'));
    sort($stations);
    same(DEMO_STATIONS, $stations, 'Stations with trains');
});

test('every demo station can reach every other, some only by changing trains', function () {
    $next = [];
    foreach (rows(migrated(), 'SELECT DISTINCT f.stop_code AS a, t.stop_code AS b FROM trains
        JOIN stops f ON f.stop_id = from_stop_id JOIN stops t ON t.stop_id = to_stop_id') as $route) {
        $next[$route['a']][] = $route['b'];
    }
    $most = 0;
    foreach (DEMO_STATIONS as $start) {
        $legs = [$start => 0];
        for ($queue = [$start]; $queue !== [];) {
            $station = array_shift($queue);
            foreach ($next[$station] as $neighbour) {
                if (!isset($legs[$neighbour])) {
                    $legs[$neighbour] = $legs[$station] + 1;
                    $queue[] = $neighbour;
                }
            }
        }
        same(count(DEMO_STATIONS), count($legs), "Stations reachable from $start");
        $most = max($most, ...array_values($legs));
    }
    check($most >= 3, 'Some journeys should need at least two changes');
});
