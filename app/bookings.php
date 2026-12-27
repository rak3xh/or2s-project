<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

/**
 * Passengers' bookings are read only through these functions. Each one needs the owner's ID, so a
 * page cannot show or change a booking by its PNR alone.
 */
function bookings_of(int $userId): array
{
    return db_query('SELECT * FROM booking WHERE user_id = ? ORDER BY departs_at DESC', [$userId])->fetch_all(MYSQLI_ASSOC);
}

/** Null both when the PNR does not exist and when it belongs to somebody else. */
function booking_of(int $userId, string $pnr): ?array
{
    return db_query('SELECT * FROM booking WHERE user_id = ? AND pnr = ?', [$userId, $pnr])->fetch_assoc();
}
