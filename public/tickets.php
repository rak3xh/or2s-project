<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = require_user();
$search = preg_replace('/\D/', '', asked('pnr'));
$problem = null;
if (asked('pnr') !== '') {
    $match = booking_of($user['id'], $search);
    if ($match !== null) {
        redirect('/ticket.php?ref=' . $match['reference']);
    }
    $problem = t('None of your tickets has this PNR.');
}

$now = new DateTimeImmutable();
$groups = ['Upcoming' => [], 'Completed' => [], 'Cancelled' => []];
foreach (bookings_of($user['id']) as $booking) {
    $groups[$booking['status'] === 'cancelled' ? 'Cancelled' : (new DateTimeImmutable($booking['departs_at']) > $now ? 'Upcoming' : 'Completed')][] = $booking;
}
$groups['Completed'] = array_reverse($groups['Completed']);
$groups['Cancelled'] = array_reverse($groups['Cancelled']);

page_start(t('My tickets'));
user_header($user, '/tickets.php');
?>
<main id="main" class="wrap results-page">
  <div class="day-bar">
    <h1><?= t('My tickets') ?></h1>
    <?php if (array_filter($groups) !== []): ?>
    <form class="admin-search" role="search"><div class="field"><label for="pnr"><?= t('Find by PNR') ?></label><input id="pnr" name="pnr" inputmode="numeric" maxlength="14" value="<?= e(asked('pnr')) ?>"></div><button class="button"><?= t('Find') ?></button></form>
    <?php endif ?>
  </div>
  <?php message('bad', $problem) ?>
  <?php if (array_filter($groups) === []): ?>
  <div class="empty"><h2><?= t('No tickets yet') ?></h2><p><?= t('Your bookings appear here, with past and cancelled journeys kept for reference.') ?></p><p><a class="button button-main" href="/"><?= t('Find a train') ?></a></p></div>
  <?php endif ?>
  <?php foreach (array_filter($groups) as $title => $bookings): ?>
  <section class="ticket-group">
    <h2><?= t($title) ?></h2>
    <ul class="journeys">
    <?php foreach ($bookings as $booking): $departs = new DateTimeImmutable($booking['departs_at']) ?>
      <li><a class="journey ticket-row" href="/ticket.php?ref=<?= e($booking['reference']) ?>">
        <div><h3><?= date_text($departs, 'D j M Y') ?></h3><span class="muted figures"><?= $booking['train_num'] ?> <?= e($booking['train_name']) ?></span></div>
        <?php journey_times($departs, new DateTimeImmutable($booking['arrives_at']), $booking['origin_name'], $booking['destination_name']) ?>
        <div class="ticket-row-end figures"><span>PNR <?= e($booking['pnr']) ?></span>
          <span class="muted"><?= e($booking['class_code']) ?>, <?= t($booking['person'] === 1 ? '%d passenger' : '%d passengers', $booking['person']) ?></span>
          <span class="status <?= ['Upcoming' => 'status-good', 'Completed' => 'status-waiting', 'Cancelled' => 'status-bad'][$title] ?>"><?= t($title === 'Upcoming' ? 'Confirmed' : $title) ?></span></div>
      </a></li>
    <?php endforeach ?>
    </ul>
  </section>
  <?php endforeach ?>
</main>
<?php
page_end();
