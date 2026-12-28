<?php
declare(strict_types=1);

require __DIR__ . '/../../app/admin.php';
require __DIR__ . '/../../app/layout.php';

if (current_admin() !== null) {
    redirect('/admin/');
}

$email = trim(posted('email'));
$problem = null;
if (form_submitted()) {
    if (posted('action') === 'demo') {
        if (too_many_attempts('admin-demo-address', visitor_address(), 30, 60)) {
            http_response_code(429);
            $problem = 'Too many demos were started from your connection. Try again in an hour.';
        } elseif (($viewer = demo_viewer()) !== null) {
            sign_in_admin($viewer);
            redirect('/admin/');
        } else {
            http_response_code(503);
            $problem = 'The admin demonstration is switched off.';
        }
    } elseif (login_is_limited('admin', $email)) {
        http_response_code(429);
        $problem = TOO_MANY;
    } elseif (($admin = check_admin_login($email, posted('password'))) !== null) {
        login_succeeded('admin', $email);
        sign_in_admin($admin);
        redirect('/admin/');
    } else {
        http_response_code(422);
        $problem = "That email and password don't match an admin account.";
    }
}

page_start('Admin login');
?>
<header class="coach"><div class="wrap"><a class="brand" href="/"><?= logo() ?></a><span>Admin portal</span></div></header>
<main id="main" class="wrap form-page">
  <div>
    <h1>Admin login</h1>
    <?php message('good', take_flash()); message('bad', $problem) ?>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <?php field('email', 'Email', ['type' => 'email', 'autocomplete' => 'username', 'value' => $email]) ?>
      <?php field('password', 'Password', ['type' => 'password', 'autocomplete' => 'current-password']) ?>
      <button class="button">Log in</button>
    </form>
  </div>
  <section class="demo-panel">
    <h2>Just looking?</h2>
    <p>Open the admin portal without an account. You can see every page, but you can't change anything.</p>
    <form method="post"><?= csrf_field() ?><button class="button button-main" name="action" value="demo">Explore the admin portal</button></form>
  </section>
</main>
<?php
page_end();
