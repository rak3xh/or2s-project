<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

if (current_user() !== null) {
    redirect('/account.php');
}

$email = trim(posted('email'));
$problem = null;
if (form_submitted()) {
    if (login_is_limited('user', $email)) {
        http_response_code(429);
        $problem = t(TOO_MANY);
    } elseif (($user = check_user_login($email, posted('password'))) !== null) {
        login_succeeded('user', $email);
        sign_in_user($user);
        redirect(landing_page());
    } else {
        http_response_code(422);
        $problem = t("That email and password don't match an active account.");
    }
}

page_start(t('Log in'));
user_header(null, '/login.php');
?>
<main id="main" class="wrap form-page">
  <div>
    <h1><?= t('Log in') ?></h1>
    <?php message('info', isset($_SESSION['return_to']) && $problem === null ? t('Log in to continue your booking, or try the demo without an account.') : null); message('good', take_flash()); message('bad', $problem) ?>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <?php field('email', t('Email'), ['type' => 'email', 'autocomplete' => 'username', 'value' => $email]) ?>
      <?php field('password', t('Password'), ['type' => 'password', 'autocomplete' => 'current-password']) ?>
      <button class="button button-main"><?= t('Log in') ?></button>
    </form>
    <p><a href="/forgot-password.php"><?= t('Forgot your password?') ?></a></p>
    <form class="inline-offer" method="post" action="/demo.php"><?= csrf_field() ?><span><?= t('Just exploring?') ?></span> <button class="button"><?= t('Try the demo') ?></button></form>
    <p><?= t('New here?') ?> <a href="/register.php"><?= t('Create account') ?></a></p>
  </div>
  <?php form_aside('Adra Junction', 'ADRA, Adra division') ?>
</main>
<?php
page_end();
