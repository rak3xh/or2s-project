<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

start_session('user');
// The link's code must not be passed on to any other page.
header('Referrer-Policy: no-referrer');
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$limited = too_many_attempts('reset-address', visitor_address(), 30, 15);
if ($limited) {
    stop_with(429, 'Too many attempts', TOO_MANY);
}
$account = reset_token_user($token)
    ?? stop_with(410, 'This link no longer works', 'It was already used, has expired or is incomplete. Ask for a new one.');

$problem = null;
if (form_submitted()) {
    $problem = password_problem(posted('password'), posted('repeat'), $account['email']);
    if ($problem === null) {
        reset_password($token, posted('password'))
            || stop_with(410, 'This link no longer works', 'It was already used or has expired. Ask for a new one.');
        end_session();
        flash('Password changed. Log in with your new password.');
        redirect('/login.php');
    }
    http_response_code(422);
}

page_start('Choose a new password');
user_header(null);
?>
<main id="main" class="wrap form-page">
  <div>
    <h1>Choose a new password</h1>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <?php field('password', 'New password', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => '10'], $problem, 'At least 10 characters.') ?>
      <?php field('repeat', 'Repeat new password', ['type' => 'password', 'autocomplete' => 'new-password']) ?>
      <button class="button button-main">Save password</button>
    </form>
  </div>
  <?php form_aside('Bankura Junction', 'BQA, Adra division') ?>
</main>
<?php
page_end();
