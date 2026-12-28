<?php
declare(strict_types=1);

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/trains.php';

const MOST_PASSENGERS = 6;
const MOST_UPCOMING_BOOKINGS = 12;
const PAYMENT_MINUTES = 30;
const GENDERS = ['Female', 'Male', 'Other'];
const PAYMENT_METHODS = ['simulated_upi' => 'UPI', 'simulated_card' => 'Card', 'simulated_netbanking' => 'Net banking'];

/** Kinds of seat, as numbered in the berth table: full name and the short form used on seat maps. */
const BERTHS = [1 => ['Lower', 'LB'], 2 => ['Middle', 'MB'], 3 => ['Upper', 'UB'], 4 => ['Side lower', 'SL'], 5 => ['Side upper', 'SU'],
    6 => ['Window', 'W'], 7 => ['Middle seat', 'M'], 8 => ['Aisle', 'A']];

/** Raised when an order can no longer be booked as it was priced and chosen. */
final class OrderProblem extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }
}

function quotas(): array
{
    static $quotas = null;
    return $quotas ??= array_map(t(...), array_column(db_query('SELECT quota_id, quota_name FROM train_quota ORDER BY quota_id')->fetch_all(MYSQLI_ASSOC), 'quota_name', 'quota_id'));
}

/** What each quota asks for, in the words shown to passengers. */
function quota_rule(int $quota): ?string
{
    return [
        2 => t('Every passenger must be female.'),
        3 => t('Every passenger must be 60 or older.'),
        4 => t('At least one passenger must have a disability.'),
        5 => t('Tatkal is only for journeys today or tomorrow.'),
        6 => t('At least one passenger must be a pregnant woman aged 18 to 55.'),
    ][$quota] ?? null;
}

/** These quotas rest on the passenger's word, because the demonstration never asks for proof. */
function quota_needs_declaration(int $quota): bool
{
    return $quota === 4 || $quota === 6;
}

function quota_date_problem(int $quota, DateTimeImmutable $date): ?string
{
    return $quota === 5 && $date > new DateTimeImmutable('tomorrow') ? quota_rule(5) . ' ' . t('Choose General for later dates.') : null;
}

/** @return array{passengers: array<int, array<string, string>>, general: ?string} empty lists mean no problems */
function passenger_problems(array $passengers, int $quota, bool $declared, bool $berths): array
{
    $problems = [];
    foreach ($passengers as $i => $passenger) {
        $problems[$i] = array_filter([
            'name' => name_problem($passenger['name']),
            'age' => $passenger['age'] >= 1 && $passenger['age'] <= 120 ? null : t('Enter an age from 1 to 120.'),
            'gender' => in_array($passenger['gender'], GENDERS, true) ? null : t('Choose one.'),
            'berth' => $passenger['berth'] === 0 || ($berths && isset(BERTHS[$passenger['berth']])) ? null : t('Choose one from the list.'),
        ]);
    }
    $problems = array_filter($problems);
    $general = null;
    if ($passengers === [] || count($passengers) > MOST_PASSENGERS) {
        $general = t('Add 1 to %d passengers.', MOST_PASSENGERS);
    } elseif (!isset(quotas()[$quota])) {
        $general = t('Choose a quota from the list.');
    } elseif ($problems === []) {
        $women = array_filter($passengers, fn ($p) => $p['gender'] === 'Female');
        $met = match ($quota) {
            2 => count($women) === count($passengers),
            3 => min(array_column($passengers, 'age')) >= 60,
            6 => array_filter($women, fn ($p) => $p['age'] >= 18 && $p['age'] <= 55) !== [],
            default => true,
        };
        if (!$met) {
            $general = t('%1$s quota: %2$s', quotas()[$quota], quota_rule($quota)) . ' ' . t('Change the passengers, or choose General.');
        } elseif (quota_needs_declaration($quota) && !$declared) {
            $general = t('Tick the box to confirm that you qualify for this quota.');
        } elseif (min(array_column($passengers, 'age')) < 5 && max(array_column($passengers, 'age')) < 18) {
            $general = t('A child under 5 needs an adult on the same ticket.');
        }
    }
    return ['passengers' => $problems, 'general' => $general];
}

/** Every seat of one class on one date, in seat order. */
function seats_on(int $trainId, string $class, string $date): array
{
    return array_map(
        fn ($seat) => ['id' => (int) $seat['id'], 'number' => (int) $seat['seat_no'], 'coach' => $seat['coach'], 'berth' => (int) $seat['berth_id'], 'taken' => (bool) $seat['taken']],
        db_query(
            'SELECT s.id, s.coach, s.seat_no, s.berth_id, r.train_seat_id IS NOT NULL AS taken
               FROM train_seats s JOIN train_class c ON c.class_id = s.class_id
               LEFT JOIN seat_reservations r ON r.train_seat_id = s.id AND r.journey_date = ?
              WHERE s.train_id = ? AND s.is_active AND c.class_code = ? ORDER BY s.coach, s.seat_no',
            [$date, $trainId, $class]
        )->fetch_all(MYSQLI_ASSOC)
    );
}

/**
 * Gives each passenger one of the chosen seats, matching berth preferences where it can.
 *
 * @return array<int, array> passenger index => seat
 */
function match_seats(array $passengers, array $seats): array
{
    $given = [];
    foreach ([true, false] as $preferredOnly) {
        foreach ($passengers as $i => $passenger) {
            if (isset($given[$i])) {
                continue;
            }
            foreach ($seats as $key => $seat) {
                if (!$preferredOnly || $seat['berth'] === $passenger['berth']) {
                    $given[$i] = $seat;
                    unset($seats[$key]);
                    break;
                }
            }
        }
    }
    ksort($given);
    return $given;
}

/** Free seats that suit the passengers, used to fill in the seat map before they choose. */
function suggest_seats(array $passengers, array $seats): array
{
    return array_column(match_seats($passengers, array_values(array_filter($seats, fn ($seat) => !$seat['taken']))), 'id');
}

/**
 * Checks an order against the database and prices it. Nothing sent by the browser is trusted:
 * the train, date, class, fare, quota rules and seats are all looked up again here.
 *
 * @param array{train: int, date: string, class: string, quota: int, declared: bool, passengers: list<array>, seats: list<int>} $order
 * @return array{train: array, class: array, seats: array, total: int}
 */
function check_order(array $order): array
{
    $date = read_date($order['date']);
    $train = date_problem($date) === null ? (trains_on([$order['train']], $date)[$order['train']] ?? null) : null;
    $class = $train['classes'][$order['class']] ?? null;
    if ($class === null) {
        throw new OrderProblem('changed', t('This train can no longer be booked for that date and class.'));
    }
    $problems = passenger_problems($order['passengers'], $order['quota'], $order['declared'], true);
    $problem = $problems['general'] ?? ($problems['passengers'] === [] ? quota_date_problem($order['quota'], $date) : t('Check the passenger details.'));
    if ($problem !== null) {
        throw new OrderProblem('changed', $problem);
    }
    $all = array_column(seats_on($train['id'], $class['code'], $train['date']), null, 'id');
    $chosen = array_values(array_unique($order['seats']));
    if (count($chosen) !== count($order['passengers']) || array_diff($chosen, array_keys($all)) !== []) {
        throw new OrderProblem('seats', count($order['passengers']) === 1 ? t('Choose a seat') : t('Choose %d seats', count($order['passengers'])));
    }
    $seats = array_map(fn ($id) => $all[$id], $chosen);
    foreach ($seats as $seat) {
        if ($seat['taken']) {
            throw new OrderProblem('seat_taken', t('Seat %d was just taken. Choose another seat.', $seat['number']));
        }
    }
    return ['train' => $train, 'class' => $class, 'seats' => match_seats($order['passengers'], $seats), 'total' => $class['fare'] * count($order['passengers'])];
}

function check_booking_limit(int $userId): void
{
    $upcoming = db_query("SELECT COUNT(*) FROM booking WHERE user_id = ? AND status = 'confirmed' AND departs_at > NOW()", [$userId])->fetch_row()[0];
    if ($upcoming >= MOST_UPCOMING_BOOKINGS) {
        throw new OrderProblem('limit', t('You already have %d upcoming bookings, the most this demonstration allows. Cancel one first.', MOST_UPCOMING_BOOKINGS));
    }
}

/** Starts a simulated payment for a checked order and returns its reference. */
function start_payment(int $userId, array $order): string
{
    $total = check_order($order)['total'];
    check_booking_limit($userId);
    // Passenger details of abandoned payments are not kept.
    db_query("UPDATE payments SET trip = NULL WHERE trip IS NOT NULL AND created_at < NOW() - INTERVAL 1 DAY");
    $reference = bin2hex(random_bytes(8));
    db_query('INSERT INTO payments (reference, user_id, amount, trip) VALUES (?, ?, ?, ?)',
        [$reference, $userId, $total, json_encode($order, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    return $reference;
}

/** One of this user's own payments, with its order. */
function payment_of(int $userId, string $reference): ?array
{
    $payment = db_query(
        'SELECT p.*, b.reference AS booking_reference, p.created_at < NOW() - INTERVAL ? MINUTE AS too_old
           FROM payments p LEFT JOIN booking b ON b.id = p.booking_id WHERE p.user_id = ? AND p.reference = ?',
        [PAYMENT_MINUTES, $userId, $reference]
    )->fetch_assoc();
    if ($payment !== null) {
        $payment['order'] = $payment['trip'] === null ? null : json_decode($payment['trip'], true);
    }
    return $payment;
}

/**
 * Ends a simulated payment. A booking exists only if this returns a payment that succeeded:
 * the payment, booking, passengers and seats are saved together or not at all.
 * Sending the same payment twice returns the first result and never books twice.
 */
function finish_payment(int $userId, string $reference, string $method, bool $approve): array
{
    if (!isset(PAYMENT_METHODS[$method])) {
        throw new OrderProblem('method', t('Choose how to pay.'));
    }
    for ($attempt = 1; ; $attempt++) {
        $failure = null;
        db()->begin_transaction();
        try {
            // Locks this payment, so a second click waits here and then sees the finished result.
            $payment = db_query(
                "SELECT id, status, amount, trip, created_at < NOW() - INTERVAL ? MINUTE AS too_old
                   FROM payments WHERE user_id = ? AND reference = ? FOR UPDATE",
                [PAYMENT_MINUTES, $userId, $reference]
            )->fetch_assoc() ?? throw new OrderProblem('missing', t('This payment does not exist.'));
            if ($payment['status'] !== 'started') {
                db()->rollback();
                break;
            }
            $order = $payment['trip'] === null ? null : json_decode($payment['trip'], true);
            if ($payment['too_old'] || $order === null) {
                $failure = 'expired';
            } elseif (!$approve) {
                $failure = 'declined';
            } else {
                $booking = save_booking($userId, $order, (int) $payment['amount'], $method);
                db_query("UPDATE payments SET status = 'succeeded', method = ?, booking_id = ?, trip = NULL, finished_at = NOW() WHERE id = ?",
                    [$method, $booking, $payment['id']]);
                db()->commit();
                break;
            }
            db()->rollback();
        } catch (OrderProblem $problem) {
            db()->rollback();
            if ($problem->kind === 'missing') {
                throw $problem;
            }
            $failure = $problem->kind === 'seat_taken' ? 'seat_taken' : 'changed';
        } catch (mysqli_sql_exception $error) {
            db()->rollback();
            $code = $error->getCode();
            if ($code === 1062 && str_contains($error->getMessage(), 'seat_reservations')) {
                $failure = 'seat_taken'; // someone else finished first
            } elseif ($attempt < 4 && (in_array($code, [1205, 1213], true)
                || $code === 1062 && preg_match('/booking_(pnr|reference)/', $error->getMessage()) === 1)) {
                continue; // a busy moment or a repeated random number: try again
            } else {
                throw $error;
            }
        }
        db_query("UPDATE payments SET status = 'failed', failure = ?, method = ?, finished_at = NOW() WHERE user_id = ? AND reference = ? AND status = 'started'",
            [$failure, $method, $userId, $reference]);
        break;
    }
    return payment_of($userId, $reference);
}

/** Saves a booking inside the caller's transaction and returns its ID. */
function save_booking(int $userId, array $order, int $paid, string $method): int
{
    // Waits for an admin who is changing this train, and makes the next one wait for this booking.
    db_query('SELECT id FROM trains WHERE id = ? FOR SHARE', [$order['train']]);
    check_booking_limit($userId);
    ['train' => $train, 'class' => $class, 'seats' => $seats, 'total' => $total] = check_order($order);
    if ($total !== $paid) {
        throw new OrderProblem('changed', t('The fare has changed.'));
    }
    db_query(
        'INSERT INTO booking (user_id, train_id, class_id, quota_id, person, ticket_amount, fare_each, distance_km, pnr, reference,
                              journey_date, from_stop_id, to_stop_id, departs_at, arrives_at, payment_method,
                              train_num, train_name, from_code, from_name, to_code, to_name)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $train['id'], $class['id'], $order['quota'], count($seats), $total, $class['fare'], $train['distance'],
            random_int(1, 9) . str_pad((string) random_int(0, 999_999_999), 9, '0', STR_PAD_LEFT), bin2hex(random_bytes(8)),
            $train['date'], $train['origin_id'], $train['destination_id'],
            $train['departs']->format('Y-m-d H:i:s'), $train['arrives']->format('Y-m-d H:i:s'), $method,
            $train['number'], $train['name'], $train['origin'], $train['origin_name'], $train['destination'], $train['destination_name']]
    );
    $booking = db()->insert_id;
    $taken = [];
    foreach ($order['passengers'] as $i => $passenger) {
        db_query(
            "INSERT INTO passengers (booking_id, f_name, l_name, age, gender, preferred_berth_id, coach, seat_no) VALUES (?, ?, '', ?, ?, ?, ?, ?)",
            [$booking, $passenger['name'], $passenger['age'], $passenger['gender'], $passenger['berth'] ?: null, $seats[$i]['coach'], $seats[$i]['number']]
        );
        $taken[$seats[$i]['id']] = db()->insert_id;
    }
    ksort($taken); // everyone reserves in the same order, which avoids deadlocks
    foreach ($taken as $seat => $passengerId) {
        db_query('INSERT INTO seat_reservations (train_seat_id, journey_date, booking_id, passenger_id) VALUES (?, ?, ?, ?)',
            [$seat, $train['date'], $booking, $passengerId]);
    }
    return $booking;
}

const BOOKING_DETAILS =
    'SELECT b.id, b.reference, b.pnr, b.status, b.person, b.ticket_amount, b.fare_each, b.distance_km, b.journey_date, b.departs_at,
            b.arrives_at, b.book_date, b.cancelled_at, b.payment_method, b.train_id, b.train_num, b.train_name,
            b.from_code AS origin, b.from_name AS origin_name, b.to_code AS destination, b.to_name AS destination_name,
            c.class_code, c.class_name, q.quota_name, p.status AS payment_status, p.reference AS payment_reference
       FROM booking b
       JOIN train_class c ON c.class_id = b.class_id
       JOIN train_quota q ON q.quota_id = b.quota_id
       LEFT JOIN payments p ON p.booking_id = b.id ';

/**
 * Passengers' bookings are read only through these functions. Each one needs the owner's ID, so a
 * page cannot show or change a booking by its PNR or reference alone.
 */
function bookings_of(int $userId): array
{
    return db_query(BOOKING_DETAILS . 'WHERE b.user_id = ? ORDER BY b.departs_at', [$userId])->fetch_all(MYSQLI_ASSOC);
}

/** Null both when the booking does not exist and when it belongs to somebody else. */
function booking_of(int $userId, string $referenceOrPnr): ?array
{
    $booking = db_query(BOOKING_DETAILS . 'WHERE b.user_id = ? AND (b.reference = ? OR b.pnr = ?)', [$userId, $referenceOrPnr, $referenceOrPnr])->fetch_assoc();
    if ($booking !== null) {
        $booking['passengers'] = passengers_of($booking['id']);
    }
    return $booking;
}

function passengers_of(int $bookingId): array
{
    return db_query(
            "SELECT TRIM(CONCAT(p.f_name, ' ', p.l_name)) AS name, p.age, p.gender, p.coach, p.seat_no, s.berth_id AS berth
               FROM passengers p JOIN booking b ON b.id = p.booking_id
               LEFT JOIN train_seats s ON s.train_id = b.train_id AND s.coach = p.coach AND s.seat_no = p.seat_no
              WHERE p.booking_id = ? ORDER BY p.id",
            [$bookingId]
        )->fetch_all(MYSQLI_ASSOC);
}

/** Cancels one of this user's own upcoming bookings and frees its seats. False when it cannot be cancelled. */
function cancel_booking(int $userId, string $reference): bool
{
    db()->begin_transaction();
    try {
        $id = db_query(
            "SELECT id FROM booking WHERE user_id = ? AND reference = ? AND status = 'confirmed' AND departs_at > NOW() FOR UPDATE",
            [$userId, $reference]
        )->fetch_row()[0] ?? null;
        if ($id !== null) {
            db_query("UPDATE booking SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
            db_query('DELETE FROM seat_reservations WHERE booking_id = ?', [$id]);
            db_query("UPDATE payments SET status = 'refunded' WHERE booking_id = ? AND status = 'succeeded'", [$id]);
        }
        db()->commit();
        return $id !== null;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
