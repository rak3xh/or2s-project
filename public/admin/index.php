<?php
declare(strict_types=1);

require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$counts = db_query(
    "SELECT (SELECT COUNT(*) FROM booking WHERE status = 'confirmed' AND departs_at > NOW()) AS 'Upcoming bookings',
            (SELECT COUNT(*) FROM trains WHERE is_active) AS 'Active trains',
            (SELECT COUNT(DISTINCT from_stop_id) FROM trains WHERE is_active) AS 'Stations with trains',
            (SELECT COUNT(*) FROM users WHERE is_demo = FALSE) AS 'Registered users',
            (SELECT COUNT(*) FROM users WHERE is_demo AND demo_expires_at > NOW()) AS 'Demo visitors now'"
)->fetch_assoc();
$departures = db_query(
    'SELECT t.train_num, t.train_name, f.stop_name AS origin, d.stop_name AS destination, tt.depart_time
       FROM trains t JOIN timetable tt ON tt.train_id = t.id
       JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
      WHERE t.is_active AND FIND_IN_SET(?, tt.runs_on) AND tt.depart_time > CURRENT_TIME()
      ORDER BY tt.depart_time LIMIT 8',
    [date('D')]
)->fetch_all(MYSQLI_ASSOC);

admin_start($admin, 'Dashboard', '/admin/');
?>
<dl class="counts figures">
<?php foreach ($counts as $label => $count): ?>
  <div><dt><?= e($label) ?></dt><dd><?= number_format((int) $count) ?></dd></div>
<?php endforeach ?>
</dl>
<h2>Next departures today</h2>
<?php if ($departures === []): ?>
<p class="muted">No more trains leave today.</p>
<?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Next departures"><table class="table figures">
  <thead><tr><th>Departs</th><th>Train</th><th>Name</th><th>From</th><th>To</th></tr></thead>
  <tbody>
  <?php foreach ($departures as $row): ?>
    <tr><td><strong><?= substr($row['depart_time'], 0, 5) ?></strong></td><td><?= $row['train_num'] ?></td><td><?= e($row['train_name']) ?></td><td><?= e($row['origin']) ?></td><td><?= e($row['destination']) ?></td></tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
admin_end();
