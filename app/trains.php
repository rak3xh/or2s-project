<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Direct trains between two stations on one date, in departure order, with each class offered.
 *
 * @return list<array{number: int, name: string, departs: DateTimeImmutable, arrives: DateTimeImmutable,
 *     minutes: int, classes: list<array{code: string, name: string, fare: int, free: int}>}>
 */
function direct_trains(string $fromCode, string $toCode, DateTimeImmutable $date): array
{
    $day = $date->format('Y-m-d');
    $rows = db_query(
        "SELECT t.id, t.train_num, t.train_name, tt.depart_time, tt.arrive_time, tt.arrive_day,
                c.class_code, c.class_name,
                GREATEST(c.minimum_fare, CEIL(t.distance * c.fare_per_km)) AS fare,
                COUNT(s.id) - COUNT(r.train_seat_id) AS free
           FROM trains t
           JOIN stops f ON f.stop_id = t.from_stop_id AND f.stop_code = ?
           JOIN stops d ON d.stop_id = t.to_stop_id AND d.stop_code = ?
           JOIN timetable tt ON tt.train_id = t.id AND FIND_IN_SET(?, tt.runs_on)
           JOIN train_seats s ON s.train_id = t.id
           JOIN train_class c ON c.class_id = s.class_id
           LEFT JOIN seat_reservations r ON r.train_seat_id = s.id AND r.journey_date = ?
          WHERE t.is_active
          GROUP BY t.id, tt.id, c.class_id
          ORDER BY tt.depart_time, t.id, fare",
        [$fromCode, $toCode, $date->format('D'), $day]
    );

    $trains = [];
    foreach ($rows as $row) {
        if (!isset($trains[$row['id']])) {
            $departs = new DateTimeImmutable("$day {$row['depart_time']}");
            $arrives = (new DateTimeImmutable("$day {$row['arrive_time']}"))->modify("+{$row['arrive_day']} days");
            $trains[$row['id']] = [
                'number' => (int) $row['train_num'],
                'name' => $row['train_name'],
                'departs' => $departs,
                'arrives' => $arrives,
                'minutes' => intdiv($arrives->getTimestamp() - $departs->getTimestamp(), 60),
                'classes' => [],
            ];
        }
        $trains[$row['id']]['classes'][] = [
            'code' => $row['class_code'],
            'name' => $row['class_name'],
            'fare' => (int) $row['fare'],
            'free' => (int) $row['free'],
        ];
    }
    return array_values($trains);
}

function duration_text(int $minutes): string
{
    return intdiv($minutes, 60) . ' h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . ' min';
}
