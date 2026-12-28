<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$user = db_query("SELECT id, TRIM(CONCAT(f_name, ' ', l_name)) AS name, email, status, is_demo, demo_expires_at, created_at, last_login_at FROM users WHERE id = ?", [(int) asked('id')])->fetch_assoc()
    ?? stop_with(404, 'User not found', 'This account does not exist. Demo visitors are deleted automatically.');
$user = user_for_display($user, $admin);
$bookings = array_reverse(bookings_of($user['id']));
$moment = fn (?string $when) => $when === null ? 'Never' : date('j M Y, H:i', strtotime($when));

admin_start($admin, $user['name'], '/admin/users.php');
?>
<dl class="panel trip-facts figures">
  <div><dt>Email</dt><dd><?= e($user['email']) ?></dd></div>
  <div><dt>Type</dt><dd><?= $user['is_demo'] ? 'Demo visitor' : 'Registered' ?></dd></div>
  <div><dt>Status</dt><dd><span class="status <?= $user['status'] === 'active' ? 'status-good' : 'status-bad' ?>"><?= $user['status'] === 'active' ? 'Active' : 'Disabled' ?></span></dd></div>
  <div><dt>Created</dt><dd><?= $moment($user['created_at']) ?></dd></div>
  <div><dt>Last login</dt><dd><?= $moment($user['last_login_at']) ?></dd></div>
  <?php if ($user['is_demo']): ?><div><dt>Deleted on</dt><dd><?= $moment($user['demo_expires_at']) ?></dd></div><?php endif ?>
</dl>
<h2>Bookings</h2>
<?php if ($bookings === []): ?><p class="muted">No bookings.</p><?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Bookings of this user"><table class="table figures">
  <thead><tr><th>PNR</th><th>Travels</th><th>Train</th><th>Route</th><th class="number">Fare</th><th>Status</th></tr></thead>
  <tbody><?php foreach ($bookings as $row): ?>
    <tr><td><a href="/admin/booking.php?id=<?= $row['id'] ?>"><strong><?= e($row['pnr']) ?></strong></a></td><td><?= $moment($row['departs_at']) ?></td><td><?= $row['train_num'] ?> <?= e($row['train_name']) ?></td>
      <td><?= e($row['origin_name']) ?> to <?= e($row['destination_name']) ?></td><td class="number"><?= rupees($row['ticket_amount']) ?></td><td><?php booking_status($row['status'], strtotime($row['departs_at']) <= time()) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
<?php endif ?>
<p><a class="button" href="/admin/users.php">Back to users</a></p>
<?php
admin_end();
