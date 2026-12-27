<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/qr.php';

$user = require_user();
$ticket = booking_of($user['id'], asked('ref')) ?? stop_with(404, 'Ticket not found', 'None of your tickets has this reference.');
if (form_submitted()) {
    flash(cancel_booking($user['id'], $ticket['reference'])
        ? 'Ticket cancelled. Its seats are free again and the simulated payment was refunded.'
        : 'This ticket can no longer be cancelled.');
    redirect('/ticket.php?ref=' . $ticket['reference']);
}

$departs = new DateTimeImmutable($ticket['departs_at']);
$arrives = new DateTimeImmutable($ticket['arrives_at']);
$cancelled = $ticket['status'] === 'cancelled';
$upcoming = !$cancelled && $departs > new DateTimeImmutable();
$new = !$cancelled && new DateTimeImmutable($ticket['book_date']) > new DateTimeImmutable('-2 minutes');
$connection = $_SESSION['connection'] ?? null;
$pnr = implode(' ', [substr($ticket['pnr'], 0, 3), substr($ticket['pnr'], 3, 3), substr($ticket['pnr'], 6)]);

page_start('Ticket ' . $pnr);
user_header($user);
?>
<main id="main" class="wrap ticket-page">
  <?php if ($new): booking_steps(5); endif ?>
  <h1><?= $cancelled ? 'Cancelled ticket' : ($new ? 'You are booked' : 'Your ticket') ?></h1>
  <?php message('info', take_flash()) ?>
  <article class="ticket<?= $cancelled ? ' is-cancelled' : '' ?><?= $new ? ' is-new' : '' ?>">
    <header class="ticket-head"><span class="ticket-pnr figures">PNR <?= $pnr ?></span>
      <span class="status <?= $cancelled ? 'status-bad' : 'status-good' ?>"><?= icon($cancelled ? 'close' : 'check') . ($cancelled ? 'Cancelled' : ($upcoming ? 'Confirmed' : 'Completed')) ?></span></header>
    <div class="ticket-body">
      <div class="ticket-journey">
        <p class="ticket-date"><?= $departs->format('l j F Y') ?></p>
        <?php journey_times($departs, $arrives, $ticket['origin_name'] . ' (' . $ticket['origin'] . ')', $ticket['destination_name'] . ' (' . $ticket['destination'] . ')') ?>
        <dl class="facts figures">
          <div><dt>Train</dt><dd><?= $ticket['train_num'] ?> <?= e($ticket['train_name']) ?></dd></div>
          <div><dt>Class</dt><dd><?= e($ticket['class_name']) ?></dd></div>
          <div><dt>Quota</dt><dd><?= e($ticket['quota_name']) ?></dd></div>
        </dl>
      </div>
      <?= QrCode::svg('Or2S demonstration ticket, not valid for travel. PNR ' . $ticket['pnr'], 'QR code with the PNR of this demonstration ticket') ?>
      <div class="table-box ticket-people"><table class="table figures">
        <caption class="visually-hidden">Passengers</caption>
        <thead><tr><th>Passenger</th><th>Age</th><th>Gender</th><th>Seat</th><th>Berth</th></tr></thead>
        <tbody><?php foreach ($ticket['passengers'] as $person): ?>
          <tr><td><?= e($person['name']) ?></td><td><?= $person['age'] ?></td><td><?= e($person['gender']) ?></td><td><strong><?= e($person['coach'] . '-' . $person['seat_no']) ?></strong></td><td><?= BERTHS[$person['berth']][0] ?? '' ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
      <dl class="fare figures">
        <div><dt>Fare, <?= $ticket['distance_km'] ?> km</dt><dd><?= rupees($ticket['fare_each']) ?> × <?= $ticket['person'] ?></dd></div>
        <div class="trip-total"><dt>Total</dt><dd><?= rupees($ticket['ticket_amount']) ?></dd></div>
        <div><dt>Payment (simulated <?= e(PAYMENT_METHODS[$ticket['payment_method']]) ?>)</dt><dd><?= $ticket['payment_status'] === 'refunded' ? 'Refunded' : 'Paid' ?></dd></div>
        <div><dt>Booked</dt><dd><?= (new DateTimeImmutable($ticket['book_date']))->format('j M Y, H:i') ?></dd></div>
        <div><dt>Booking reference</dt><dd><?= e(strtoupper($ticket['reference'])) ?></dd></div>
      </dl>
    </div>
    <footer class="ticket-foot">Demonstration ticket with fictional railway data. Not valid for travel.</footer>
  </article>
  <div class="spec-row ticket-actions">
    <button class="button button-main" type="button" data-print hidden>Print or save as PDF</button>
    <?php if ($connection !== null && in_array((int) $ticket['train_id'], $connection['trains'], true)): ?><a class="button button-main" href="<?= e($connection['page']) ?>">Book the next leg</a><?php endif ?>
    <a class="button" href="/tickets.php">All my tickets</a>
    <?php if ($upcoming): ?>
    <details class="cancel"><summary class="button button-danger">Cancel this ticket</summary>
      <form method="post" data-loading="Cancelling"><?= csrf_field() ?><p>This frees <?= $ticket['person'] === 1 ? 'the seat' : 'all ' . $ticket['person'] . ' seats' ?> and can't be undone.</p><button class="button button-danger">Yes, cancel it</button></form></details>
    <?php endif ?>
  </div>
</main>
<?php
page_end();
