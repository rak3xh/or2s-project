<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$full = $admin['role'] === 'full';
$booking = db_query(BOOKING_DETAILS . 'WHERE b.id = ?', [(int) asked('id')])->fetch_assoc() ?? stop_with(404, 'Booking not found', 'No booking has this address.');
$person = db_query("SELECT u.id, TRIM(CONCAT(u.f_name, ' ', u.l_name)) AS name, u.email, u.is_demo FROM booking b JOIN users u ON u.id = b.user_id WHERE b.id = ?", [$booking['id']])->fetch_assoc();
$person = user_for_display($person, $admin);
$payment = db_query('SELECT finished_at FROM payments WHERE booking_id = ?', [$booking['id']])->fetch_assoc();
$departs = new DateTimeImmutable($booking['departs_at']);

admin_start($admin, "Booking {$booking['pnr']}", '/admin/bookings.php');
?>
<p><?php booking_status($booking['status'], $departs <= new DateTimeImmutable()) ?></p>
<div class="spec-columns">
<section class="panel"><h2>Journey</h2>
  <?php journey_times($departs, new DateTimeImmutable($booking['arrives_at']), "{$booking['origin_name']} ({$booking['origin']})", "{$booking['destination_name']} ({$booking['destination']})") ?>
  <dl class="trip-facts figures">
    <div><dt>Date</dt><dd><?= $departs->format('l j F Y') ?></dd></div>
    <div><dt>Train</dt><dd><a href="/admin/train.php?id=<?= $booking['train_id'] ?>"><?= $booking['train_num'] ?> <?= e($booking['train_name']) ?></a></dd></div>
    <div><dt>Class</dt><dd><?= e($booking['class_name']) ?></dd></div><div><dt>Quota</dt><dd><?= e($booking['quota_name']) ?></dd></div>
    <div><dt>Booked by</dt><dd><a href="/admin/user.php?id=<?= $person['id'] ?>"><?= e($person['name']) ?></a></dd></div>
    <div><dt>Booking reference</dt><dd><?= e(strtoupper($booking['reference'])) ?></dd></div>
  </dl></section>
<section class="panel"><h2>Simulated payment</h2>
  <dl class="trip-facts figures">
    <div><dt>Fare, <?= $booking['distance_km'] ?> km</dt><dd><?= rupees($booking['fare_each']) ?> × <?= $booking['person'] ?></dd></div>
    <div class="trip-total"><dt>Total</dt><dd><?= rupees($booking['ticket_amount']) ?></dd></div>
    <div><dt>Method</dt><dd><?= e(PAYMENT_METHODS[$booking['payment_method']]) ?></dd></div>
    <div><dt>Result</dt><dd><?= ['succeeded' => 'Paid', 'refunded' => 'Refunded'][$booking['payment_status']] ?? 'No record' ?></dd></div>
    <?php if ($payment !== null): ?><div><dt>Payment reference</dt><dd><?= e(strtoupper($booking['payment_reference'])) ?></dd></div><?php endif ?>
  </dl></section>
</div>
<section class="stack"><h2>Passengers</h2>
<?php if (!$full): ?><p class="muted">Names, ages and genders are hidden in the view-only demonstration.</p><?php endif ?>
<div class="table-box" tabindex="0" role="region" aria-label="Passengers"><table class="table figures">
  <thead><tr><th>Name</th><th>Age</th><th>Gender</th><th>Seat</th><th>Berth</th></tr></thead>
  <tbody><?php foreach (passengers_of($booking['id']) as $i => $row): ?>
    <tr><td><?= $full ? e($row['name']) : 'Passenger ' . ($i + 1) ?></td><td><?= $full ? $row['age'] : 'Hidden' ?></td><td><?= $full ? e($row['gender']) : 'Hidden' ?></td><td><strong><?= e($row['coach'] . '-' . $row['seat_no']) ?></strong></td><td><?= BERTHS[$row['berth']][0] ?? '' ?></td></tr>
  <?php endforeach ?></tbody></table></div></section>
<section class="stack"><h2>History</h2>
<ol class="timeline figures">
  <li><time><?= date('j M Y, H:i', strtotime($booking['book_date'])) ?></time> Booked and paid (simulated)</li>
  <?php if ($booking['cancelled_at'] !== null): ?><li><time><?= date('j M Y, H:i', strtotime($booking['cancelled_at'])) ?></time> Cancelled by the passenger. Seats freed<?= $booking['payment_status'] === 'refunded' ? ' and simulated payment refunded' : '' ?>.</li><?php endif ?>
</ol></section>
<p><a class="button" href="/admin/bookings.php">Back to bookings</a></p>
<?php
admin_end();
