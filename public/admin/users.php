<?php
declare(strict_types=1);

require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/layout.php';

const USERS_PER_PAGE = 25;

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
            $site = env_value('APP_URL', (is_production() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']);
            $link = rtrim($site, '/') . '/reset-password.php?token=' . $token;
        }
    } elseif (in_array(posted('action'), ['active', 'disabled'], true)) {
        db_query('UPDATE users SET status = ? WHERE id = ? AND is_demo = FALSE', [posted('action'), $id]);
        flash(posted('action') === 'disabled' ? 'Account disabled. That person is logged out.' : 'Account enabled.');
        redirect('/admin/users.php');
    }
}

// View-only visitors can search only generated addresses, or a search would reveal hidden details.
$full = $admin['role'] === 'full';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1));
$where = "(? = '' OR (? AND f_name LIKE ?) OR (email LIKE ? AND (? OR email LIKE '%@example.invalid')))";
$like = '%' . addcslashes($search, '%_\\') . '%';
$values = [$search, (int) $full, $like, $like, (int) $full];
$total = db_query("SELECT COUNT(*) FROM users WHERE $where", $values)->fetch_row()[0];
$users = db_query(
    "SELECT id, TRIM(CONCAT(f_name, ' ', l_name)) AS name, email, status, is_demo, created_at, last_login_at
       FROM users WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?",
    [...$values, USERS_PER_PAGE, ($page - 1) * USERS_PER_PAGE]
)->fetch_all(MYSQLI_ASSOC);

admin_start($admin, 'Users', '/admin/users.php');
message('good', take_flash());
message('bad', $problem);
if ($link !== null): ?>
<section class="message message-good reset-link"><div class="field">
  <label for="link">One-time reset link. Send it privately; it is shown only now and lasts 24 hours.</label>
  <input id="link" value="<?= e($link) ?>" readonly data-copy>
</div></section>
<?php endif ?>
<form class="admin-search" role="search"><div class="field"><label for="q">Search by name or email</label><input id="q" name="q" type="search" value="<?= e($search) ?>"></div><button class="button">Search</button></form>
<?php if ($users === []): ?>
<p class="muted">No users match. <a href="/admin/users.php">Show all users</a></p>
<?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Users"><table class="table figures">
  <thead><tr><th>Name</th><th>Email</th><th>Type</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($users as $row): $row = user_for_display($row, $admin); $active = $row['status'] === 'active' ?>
    <tr>
      <td><?= e($row['name']) ?></td><td><span class="cut" title="<?= e($row['email']) ?>"><?= e($row['email']) ?></span></td>
      <td><?= $row['is_demo'] ? 'Demo visitor' : 'Registered' ?></td>
      <td><span class="status <?= $active ? 'status-good' : 'status-bad' ?>"><?= $active ? 'Active' : 'Disabled' ?></span></td>
      <td><?= $row['last_login_at'] === null ? 'Never' : (new DateTimeImmutable($row['last_login_at']))->format('j M Y, H:i') ?></td>
      <td><?php if ($row['is_demo']): ?><span class="muted">Deleted automatically</span><?php else: ?>
        <form class="row-actions" method="post"><?= csrf_field() ?><input type="hidden" name="user" value="<?= $row['id'] ?>">
          <button class="button" name="action" value="reset"<?= $full && $active ? '' : ' disabled' ?>>Reset link</button>
          <button class="button<?= $active ? ' button-danger' : '' ?>" name="action" value="<?= $active ? 'disabled' : 'active' ?>"<?= $full ? '' : ' disabled' ?>><?= $active ? 'Disable' : 'Enable' ?></button>
        </form><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
if ($total > USERS_PER_PAGE): ?>
<nav class="spec-row" aria-label="Pages">
  <?php if ($page > 1): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'page' => $page - 1])) ?>">Newer</a><?php endif ?>
  <span>Page <?= $page ?> of <?= (int) ceil($total / USERS_PER_PAGE) ?></span>
  <?php if ($page * USERS_PER_PAGE < $total): ?><a class="button" href="?<?= e(http_build_query(['q' => $search, 'page' => $page + 1])) ?>">Older</a><?php endif ?>
</nav>
<?php endif;
admin_end();
