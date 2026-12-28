<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$counts = dashboard_counts();
$payments = payment_figures();
$trend = booking_trend();
$routes = popular_routes();
$usage = train_usage();
$recent = db_query('SELECT id, pnr, from_name, to_name, status, departs_at, book_date FROM booking ORDER BY id DESC LIMIT 6')->fetch_all(MYSQLI_ASSOC);
$people = db_query("SELECT id, TRIM(CONCAT(f_name, ' ', l_name)) AS name, email, is_demo, created_at FROM users ORDER BY id DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
$departures = db_query(
    'SELECT t.id, t.train_num, t.train_name, f.stop_name AS origin, d.stop_name AS destination, tt.depart_time
       FROM trains t JOIN timetable tt ON tt.train_id = t.id
       JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
      WHERE t.is_active AND FIND_IN_SET(?, tt.runs_on) AND tt.depart_time > CURRENT_TIME()
      ORDER BY tt.depart_time LIMIT 6',
    [date('D')]
)->fetch_all(MYSQLI_ASSOC);

admin_start($admin, 'Dashboard', '/admin/');
?>
<dl class="counts figures">
  <div><dt>Bookings</dt><dd><a href="/admin/bookings.php"><?= number_format($counts['bookings']) ?></a></dd></div>
  <div><dt>Confirmed</dt><dd><?= number_format($counts['confirmed']) ?></dd></div>
  <div><dt>Cancelled</dt><dd><a href="/admin/bookings.php?status=cancelled"><?= number_format($counts['cancelled']) ?></a></dd></div>
  <div><dt>Registered users</dt><dd><a href="/admin/users.php?type=registered"><?= number_format($counts['users']) ?></a></dd></div>
  <div><dt>Demo visitors now</dt><dd><?= number_format($counts['visitors']) ?></dd></div>
  <div><dt>Trains running</dt><dd><a href="/admin/trains.php"><?= $counts['active_trains'] ?></a> <small>of <?= $counts['trains'] ?></small></dd></div>
  <div><dt>Stations</dt><dd><a href="/admin/stations.php"><?= number_format($counts['stations']) ?></a></dd></div>
</dl>
<section class="panel"><h2>Tickets booked each day</h2>
<?php if (array_sum($trend) === 0): ?><p class="muted">No tickets were booked in the last 30 days.</p><?php else: day_chart($trend); endif ?>
</section>
<div class="spec-columns">
<section class="panel"><h2>Popular routes</h2>
<?php if ($routes === []): ?><p class="muted">Routes appear here after the first booking.</p><?php else: bar_list(array_map(fn ($row) => [
    'label' => "{$row['from_name']} to {$row['to_name']}", 'value' => (int) $row['tickets'], 'text' => $row['tickets'] . ((int) $row['tickets'] === 1 ? ' ticket' : ' tickets')], $routes)); endif ?>
</section>
<section class="panel"><h2>Busiest trains, next 7 days</h2>
<?php if ($usage === []): ?><p class="muted">No seats are reserved for the next week.</p><?php else: bar_list(array_map(fn ($row) => [
    'label' => "{$row['train_num']} {$row['train_name']}", 'value' => $row['share'], 'text' => "{$row['reserved']} of " . number_format($row['offered']) . ' seats'], $usage), 100); endif ?>
</section>
<section class="panel"><h2>Simulated payments</h2>
  <dl class="trip-facts figures">
    <?php foreach (['succeeded' => 'Paid', 'refunded' => 'Refunded', 'failed' => 'Failed'] as $key => $label): ?>
    <div><dt><?= $label ?></dt><dd><?= number_format($payments[$key]['number']) ?>, <?= rupees($payments[$key]['amount']) ?></dd></div>
    <?php endforeach ?>
  </dl><p class="muted">Demonstration amounts. No real money exists here.</p></section>
<section class="panel"><h2>Next departures today</h2>
<?php if ($departures === []): ?><p class="muted">No more trains leave today.</p><?php else: ?>
<ul class="feed figures"><?php foreach ($departures as $row): ?><li><strong><?= substr($row['depart_time'], 0, 5) ?></strong><span><a href="/admin/train.php?id=<?= $row['id'] ?>"><?= $row['train_num'] ?> <?= e($row['train_name']) ?></a><small><?= e($row['origin']) ?> to <?= e($row['destination']) ?></small></span></li><?php endforeach ?></ul>
<?php endif ?></section>
<section class="panel"><h2>Recent bookings</h2>
<?php if ($recent === []): ?><p class="muted">No bookings yet.</p><?php else: ?>
<ul class="feed figures"><?php foreach ($recent as $row): ?><li><span><a href="/admin/booking.php?id=<?= $row['id'] ?>"><?= e($row['pnr']) ?></a><small><?= e($row['from_name']) ?> to <?= e($row['to_name']) ?>, <?= date('j M, H:i', strtotime($row['book_date'])) ?></small></span><?php booking_status($row['status'], strtotime($row['departs_at']) <= time()) ?></li><?php endforeach ?></ul>
<?php endif ?></section>
<section class="panel"><h2>Recent registrations</h2>
<ul class="feed figures"><?php foreach ($people as $row): $row = user_for_display($row, $admin) ?><li><span><a href="/admin/user.php?id=<?= $row['id'] ?>"><?= e($row['name']) ?></a><small><?= $row['is_demo'] ? 'Demo visitor' : 'Registered' ?>, <?= date('j M, H:i', strtotime($row['created_at'])) ?></small></span></li><?php endforeach ?></ul></section>
</div>
<?php
admin_end();
