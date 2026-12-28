<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

if (current_user() !== null) {
    redirect('/account.php');
}

$name = clean_name(posted('name'));
$email = trim(posted('email'));
$problems = [];
$blocked = null;
if (form_submitted()) {
    $problems = array_filter([
        'name' => name_problem($name),
        'email' => email_problem($email),
        'password' => password_problem(posted('password'), posted('repeat'), $email),
    ]);
    // People never see the "website" field, so only automated senders fill it in.
    if (posted('website') !== '') {
        http_response_code(422);
        $blocked = t('The account could not be created. Reload the page and try again.');
    } elseif ($problems === []) {
        if (too_many_attempts('register-address', visitor_address(), 10, 60)) {
            http_response_code(429);
            $blocked = t('Too many accounts were created from your connection. Try again in an hour.');
        } elseif (($id = create_user($name, $email, posted('password'))) === null) {
            $problems['email'] = t('This email already has an account. Log in instead.');
        } else {
            sign_in_user(find_user($id));
            flash(t('Your account is ready.'));
            redirect(landing_page());
        }
    }
    if ($problems !== []) {
        http_response_code(422);
    }
}

page_start(t('Create account'));
user_header(null, '/register.php');
?>
<main id="main" class="wrap form-page">
  <div>
    <h1><?= t('Create account') ?></h1>
    <?php message('bad', $blocked ?? ($problems === [] ? null : t('Check the marked fields.'))) ?>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <?php field('name', t('Name'), ['autocomplete' => 'name', 'maxlength' => '80', 'value' => $name], $problems['name'] ?? null) ?>
      <?php field('email', t('Email'), ['type' => 'email', 'autocomplete' => 'username', 'value' => $email], $problems['email'] ?? null, t('Used only to log in. Or2S never sends email.')) ?>
      <?php field('password', t('Password'), ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => '10'], $problems['password'] ?? null, t('At least 10 characters. Use one you use nowhere else.')) ?>
      <?php field('repeat', t('Repeat password'), ['type' => 'password', 'autocomplete' => 'new-password']) ?>
      <div class="visually-hidden" aria-hidden="true"><label for="website">Leave this empty</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
      <button class="button button-main"><?= t('Create account') ?></button>
    </form>
    <p><?= t('Already have an account?') ?> <a href="/login.php"><?= t('Log in') ?></a></p>
  </div>
  <?php form_aside('Purulia Junction', 'PRR, Adra division') ?>
</main>
<?php
page_end();
