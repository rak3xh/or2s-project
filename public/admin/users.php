<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$link = null;
$problem = null;
if (form_submitted()) {
    $id = (int) posted('user');
    if (posted('action') === 'reset') {
        $token = issue_reset_token($id, $admin['id']);
        if ($token === null) {
            $problem = 'A link can be made only for an active, registered account.';
        } else {
            record_action($admin, 'Made a reset link for', 'user', $id, "Account number $id");
            $site = env_value('APP_URL', (is_production() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']);
            $link = rtrim($site, '/') . '/reset-password.php?token=' . $token;
        }
    } elseif (in_array(posted('action'), ['active', 'disabled'], true)) {
        set_user_status($admin, $id, posted('action'));
        flash(posted('action') === 'disabled' ? 'Account disabled. That person is logged out.' : 'Account enabled.');
        redirect('/admin/users.php');
    }
}

// View-only visitors can search only generated addresses, or a search would reveal hidden details.
$full = $admin['role'] === 'full';
$filters = ['q' => asked('q'), 'type' => asked('type'), 'status' => asked('status')];
$search = $filters['q'];
$where = "(? = '' OR (? AND f_name LIKE ?) OR (email LIKE ? AND (? OR email LIKE '%@example.invalid')))"
    . (['registered' => ' AND is_demo = FALSE', 'demo' => ' AND is_demo'][$filters['type']] ?? '')
    . (['active' => " AND status = 'active'", 'disabled' => " AND status = 'disabled'"][$filters['status']] ?? '');
$like = text_match($search);
$values = [$search, (int) $full, $like, $like, (int) $full];
$list = page_of("id, TRIM(CONCAT(f_name, ' ', l_name)) AS name, email, status, is_demo, created_at, last_login_at", "users WHERE $where", 'id DESC', $values, (int) asked('page'));
$users = $list['rows'];

admin_start($admin, 'Users', '/admin/users.php');
message('good', take_flash());
message('bad', $problem);
if ($link !== null): ?>
<section class="message message-good reset-link"><div class="field">
  <label for="link">One-time reset link. Send it privately; it is shown only now and lasts 24 hours.</label>
  <input id="link" value="<?= e($link) ?>" readonly data-copy>
</div></section>
<?php endif ?>
<form class="admin-filters" role="search" data-loading="Searching">
  <div class="field"><label for="q">Name or email</label><input id="q" name="q" type="search" value="<?= e($search) ?>"></div>
  <?php select_field('type', 'Type', ['' => 'All', 'registered' => 'Registered', 'demo' => 'Demo visitors'], $filters['type']) ?>
  <?php select_field('status', 'Status', ['' => 'All', 'active' => 'Active', 'disabled' => 'Disabled'], $filters['status']) ?>
  <button class="button">Search</button>
</form>
<?php if ($users === []): ?>
<p class="muted">No users match. <a href="/admin/users.php">Show all users</a></p>
<?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Users"><table class="table figures">
  <thead><tr><th>Name</th><th>Email</th><th>Type</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($users as $row): $row = user_for_display($row, $admin); $active = $row['status'] === 'active' ?>
    <tr>
      <td><a href="/admin/user.php?id=<?= $row['id'] ?>"><?= e($row['name']) ?></a></td><td><span class="cut" title="<?= e($row['email']) ?>"><?= e($row['email']) ?></span></td>
      <td><?= $row['is_demo'] ? 'Demo visitor' : 'Registered' ?></td>
      <td><span class="status <?= $active ? 'status-good' : 'status-bad' ?>"><?= $active ? 'Active' : 'Disabled' ?></span></td>
      <td><?= $row['last_login_at'] === null ? 'Never' : (new DateTimeImmutable($row['last_login_at']))->format('j M Y, H:i') ?></td>
      <td><?php if ($row['is_demo']): ?><span class="muted">Deleted automatically</span><?php else: ?>
        <form class="row-actions" method="post"><?= csrf_field() ?><input type="hidden" name="user" value="<?= $row['id'] ?>">
          <button class="button" name="action" value="reset"<?= $full && $active ? '' : ' disabled' ?>>Reset link</button>
          <button class="button<?= $active ? ' button-danger' : '' ?>" name="action" value="<?= $active ? 'disabled' : 'active' ?>"<?= $active ? ' data-confirm="Disable this account? The person is logged out at once and cannot log in."' : '' ?><?= $full ? '' : ' disabled' ?>><?= $active ? 'Disable' : 'Enable' ?></button>
        </form><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
pager($list, $filters);
admin_end();
