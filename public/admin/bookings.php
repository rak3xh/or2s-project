<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$filters = ['q' => asked('q'), 'status' => asked('status'), 'payment' => asked('payment'), 'from' => asked('from'), 'to' => asked('to')];
$number = preg_replace('/\s/', '', $filters['q']);
$from = read_date($filters['from'])?->format('Y-m-d');
$to = read_date($filters['to'])?->format('Y-m-d');
$list = page_of(
    'b.id, b.pnr, b.book_date, b.train_num, b.train_name, b.from_name, b.to_name, b.departs_at, b.person, b.ticket_amount, b.status, p.status AS payment',
    "booking b LEFT JOIN payments p ON p.booking_id = b.id
     WHERE (? = '' OR b.pnr = ? OR b.reference = ?) AND (? IS NULL OR b.journey_date >= ?) AND (? IS NULL OR b.journey_date <= ?)"
        . (['upcoming' => " AND b.status = 'confirmed' AND b.departs_at > NOW()", 'completed' => " AND b.status = 'confirmed' AND b.departs_at <= NOW()", 'cancelled' => " AND b.status = 'cancelled'"][$filters['status']] ?? '')
        . (['paid' => " AND p.status = 'succeeded'", 'refunded' => " AND p.status = 'refunded'"][$filters['payment']] ?? ''),
    'b.id DESC', [$number, $number, strtolower($number), $from, $from, $to, $to], (int) asked('page')
);

admin_start($admin, 'Bookings', '/admin/bookings.php');
?>
<form class="admin-filters" role="search" data-loading="Searching">
  <div class="field"><label for="q">PNR or booking reference</label><input id="q" name="q" type="search" value="<?= e($filters['q']) ?>"></div>
  <?php select_field('status', 'Status', ['' => 'All', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'cancelled' => 'Cancelled'], $filters['status']) ?>
  <?php select_field('payment', 'Simulated payment', ['' => 'All', 'paid' => 'Paid', 'refunded' => 'Refunded'], $filters['payment']) ?>
  <div class="field"><label for="from">Travels from</label><input id="from" name="from" type="date" value="<?= e($from ?? '') ?>"></div>
  <div class="field"><label for="to">Until</label><input id="to" name="to" type="date" value="<?= e($to ?? '') ?>"></div>
  <button class="button">Search</button>
</form>
<?php if ($list['rows'] === []): ?>
<div class="empty"><p><?= array_filter($filters) === [] ? 'No bookings yet. They appear here as soon as a passenger books.' : 'No bookings match. <a href="/admin/bookings.php">Show every booking</a>' ?></p></div>
<?php else: ?>
<p class="muted"><?= $list['total'] ?> <?= $list['total'] === 1 ? 'booking' : 'bookings' ?></p>
<div class="table-box" tabindex="0" role="region" aria-label="Bookings"><table class="table figures">
  <thead><tr><th>PNR</th><th>Travels</th><th>Train</th><th>Route</th><th class="number">Passengers</th><th class="number">Fare</th><th>Status</th><th>Payment</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $row): $past = $row['departs_at'] <= date('Y-m-d H:i:s') ?>
    <tr><td><a href="/admin/booking.php?id=<?= $row['id'] ?>"><strong><?= e($row['pnr']) ?></strong></a></td><td><?= date('j M Y, H:i', strtotime($row['departs_at'])) ?></td>
      <td class="wraps-tight"><?= $row['train_num'] ?> <?= e($row['train_name']) ?></td><td class="wraps-tight"><?= e($row['from_name']) ?> to <?= e($row['to_name']) ?></td><td class="number"><?= $row['person'] ?></td><td class="number"><?= rupees($row['ticket_amount']) ?></td>
      <td><?php booking_status($row['status'], $past) ?></td><td><?= ['succeeded' => 'Paid', 'refunded' => 'Refunded'][$row['payment']] ?? 'None' ?></td></tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
pager($list, $filters);
admin_end();
