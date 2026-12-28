<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

$user = require_user();
$name = $user['name'];
$problems = [];
if (form_submitted()) {
    if (posted('action') === 'name') {
        $name = clean_name(posted('name'));
        $problems = array_filter(['name' => name_problem($name)]);
        if ($problems === []) {
            db_query("UPDATE users SET f_name = ?, l_name = '' WHERE id = ?", [$name, $user['id']]);
            flash(t('Name saved.'));
            redirect('/account.php');
        }
    } elseif (posted('action') === 'password' && !$user['is_demo']) {
        if (login_is_limited('user', $user['email'])) {
            $problems['current'] = t(TOO_MANY);
        } elseif (!password_matches(posted('current'), $user['password'])) {
            $problems['current'] = t('This is not your current password.');
        } else {
            login_succeeded('user', $user['email']);
            $problems = array_filter(['password' => password_problem(posted('password'), posted('repeat'), $user['email'])]);
        }
        if ($problems === []) {
            begin_signed_in_session($user['id'], change_user_password($user['id'], posted('password')));
            flash(t('Password changed. Any other devices have been logged out.'));
            redirect('/account.php');
        }
    }
    http_response_code(422);
}

page_start(t('Your account'));
user_header($user, '/account.php');
?>
<main id="main" class="wrap account-page">
  <h1><?= t('Your account') ?></h1>
  <?php message('good', take_flash()) ?>
  <div class="spec-columns">
    <section>
      <h2><?= t('Your name') ?></h2>
      <form class="stack" method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="name">
        <?php field('name', t('Name'), ['autocomplete' => 'name', 'maxlength' => '80', 'value' => $name], $problems['name'] ?? null) ?>
        <button class="button button-main"><?= t('Save name') ?></button>
      </form>
    </section>
    <?php if (!$user['is_demo']): ?>
    <section>
      <h2><?= t('Password') ?></h2>
      <p><?= t('You log in as %s', '<strong>' . e($user['email']) . '</strong>') ?></p>
      <form class="stack" method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <?php field('current', t('Current password'), ['type' => 'password', 'autocomplete' => 'current-password'], $problems['current'] ?? null) ?>
        <?php field('password', t('New password'), ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => '10'], $problems['password'] ?? null, t('At least 10 characters.')) ?>
        <?php field('repeat', t('Repeat new password'), ['type' => 'password', 'autocomplete' => 'new-password']) ?>
        <button class="button"><?= t('Change password') ?></button>
      </form>
    </section>
    <?php endif ?>
  </div>
</main>
<?php
page_end();
