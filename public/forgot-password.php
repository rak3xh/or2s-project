<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
page_start(t('Forgot your password'));
user_header($user);
?>
<main id="main" class="wrap form-page">
  <div class="stack">
    <h1><?= t('Forgot your password?') ?></h1>
    <p><?= t("Or2S doesn't send email. Ask the person who runs this site for a reset link.") ?></p>
    <p><?= t('The link works once and lasts 24 hours. It opens a page where you choose a new password.') ?></p>
    <p><?= t('Only exploring?') ?> <a href="/"><?= t('Try the demo') ?></a></p>
  </div>
  <?php form_aside('Bankura Junction', 'BQA, Adra division') ?>
</main>
<?php
page_end();
