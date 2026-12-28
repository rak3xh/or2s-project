<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$full = $admin['role'] === 'full';
if (form_submitted()) {
    $status = posted('action') === 'new' ? 'new' : 'read';
    db_query('UPDATE contact_messages SET status = ? WHERE id = ?', [$status, (int) posted('message')]);
    flash($status === 'read' ? 'Marked as read.' : 'Marked as new.');
    redirect('/admin/messages.php');
}
$list = page_of('id, name, email, message, status, created_at', 'contact_messages', "status = 'read', id DESC", [], (int) asked('page'), 15);

admin_start($admin, 'Messages', '/admin/messages.php');
message('good', take_flash());
if ($list['rows'] === []): ?>
<div class="empty"><p>No messages yet. Messages from the contact page appear here.</p></div>
<?php endif ?>
<ul class="message-list">
<?php foreach ($list['rows'] as $row): ?>
  <li class="panel"><div class="admin-bar"><h2><?= $full ? e($row['name']) : 'Hidden' ?></h2><span class="status <?= $row['status'] === 'new' ? 'status-waiting' : 'status-good' ?>"><?= $row['status'] === 'new' ? 'New' : 'Read' ?></span></div>
    <p class="muted figures"><?= $full ? e($row['email']) . ', ' : '' ?><?= date('j M Y, H:i', strtotime($row['created_at'])) ?></p>
    <p class="message-text"><?= $full ? nl2br(e($row['message'])) : 'Messages are hidden in the view-only demonstration.' ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="message" value="<?= $row['id'] ?>"><button class="button" name="action" value="<?= $row['status'] === 'new' ? 'read' : 'new' ?>"<?= $full ? '' : ' disabled' ?>>Mark as <?= $row['status'] === 'new' ? 'read' : 'new' ?></button></form></li>
<?php endforeach ?>
</ul>
<?php
pager($list, []);
admin_end();
