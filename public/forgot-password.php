<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
page_start('Forgot your password');
user_header($user);
?>
<main id="main" class="wrap form-page">
  <div class="stack">
    <h1>Forgot your password?</h1>
    <p>Or2S doesn't send email. Ask the person who runs this site for a reset link.</p>
    <p>The link works once and lasts 24 hours. It opens a page where you choose a new password.</p>
    <p>Only exploring? <a href="/">Try the demo</a>, which needs no password.</p>
  </div>
  <?php form_aside('Bankura Junction', 'BQA, Adra division') ?>
</main>
<?php
page_end();
