<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$problems = [];
if (form_submitted()) {
    if (login_is_limited('admin', $admin['email'])) {
        $problems['current'] = TOO_MANY;
    } elseif (!password_matches(posted('current'), $admin['password'])) {
        $problems['current'] = 'This is not your current password.';
    } else {
        login_succeeded('admin', $admin['email']);
        $problems = array_filter(['password' => password_problem(posted('password'), posted('repeat'), $admin['email'])]);
    }
    if ($problems === []) {
        $hash = hash_password(posted('password'));
        db_query('UPDATE admin_profile SET password = ? WHERE id = ?', [$hash, $admin['id']]);
        record_action($admin, 'Changed password of', 'account', $admin['id'], 'Own account');
        begin_signed_in_session($admin['id'], $hash);
        flash('Password changed. Any other devices have been logged out.');
        redirect('/admin/account.php');
    }
    http_response_code(422);
}

admin_start($admin, 'Your account', '/admin/account.php');
message('good', take_flash());
if ($admin['role'] === 'full'): ?>
<p>You log in as <strong><?= e($admin['email']) ?></strong>, with full access.</p>
<form class="stack narrow" method="post">
  <?= csrf_field() ?>
  <?php field('current', 'Current password', ['type' => 'password', 'autocomplete' => 'current-password'], $problems['current'] ?? null) ?>
  <?php field('password', 'New password', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => '10'], $problems['password'] ?? null, 'At least 10 characters.') ?>
  <?php field('repeat', 'Repeat new password', ['type' => 'password', 'autocomplete' => 'new-password']) ?>
  <button class="button button-main">Change password</button>
</form>
<?php else: ?>
<p>This shared demonstration account has no password and can't be edited.</p>
<?php endif;
admin_end();
