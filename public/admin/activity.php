<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$filters = ['subject' => in_array(asked('subject'), ['train', 'timetable', 'fares', 'station', 'user', 'account'], true) ? asked('subject') : ''];
$list = page_of('a.action, a.subject, a.summary, a.created_at, p.name', "admin_audit a JOIN admin_profile p ON p.id = a.admin_id WHERE (? = '' OR a.subject = ?)", 'a.id DESC',
    [$filters['subject'], $filters['subject']], (int) asked('page'));

admin_start($admin, 'Activity', '/admin/activity.php');
?>
<p>Every change made in the admin portal. Entries cannot be edited here.</p>
<form class="admin-filters"><?php select_field('subject', 'Show', ['' => 'Everything', 'train' => 'Trains', 'timetable' => 'Timetable', 'fares' => 'Fares', 'station' => 'Stations', 'user' => 'Users', 'account' => 'Admin accounts'], $filters['subject']) ?><button class="button">Show</button></form>
<?php if ($list['rows'] === []): ?>
<div class="empty"><p>Nothing recorded yet.</p></div>
<?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Activity"><table class="table figures">
  <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead>
  <tbody><?php foreach ($list['rows'] as $row): ?>
    <tr><td><?= date('j M Y, H:i', strtotime($row['created_at'])) ?></td><td><?= e($row['name']) ?></td><td><?= e($row['action'] . ' ' . $row['subject']) ?></td><td class="wraps"><?= e($row['summary']) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
<?php endif;
pager($list, $filters);
admin_end();
