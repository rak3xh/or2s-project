<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/trains.php';

$user = current_user();
$date = new DateTimeImmutable('tomorrow');
$trains = array_slice(direct_trains('KGP', 'ADRA', $date), 0, 3);

page_start('Railway reservation demonstration');
user_header($user, '/');
?>
<main id="main">
<section class="wrap spec-hero">
  <div>
    <h1>Explore a railway reservation site</h1>
    <p>Or2S is a portfolio project. Its trains, fares and passengers are fictional, so explore it freely.</p>
    <?php message('info', take_flash()) ?>
    <div class="spec-row hero-actions">
    <?php if ($user === null): ?>
      <form method="post" action="/demo.php"><?= csrf_field() ?><button class="button button-main">Try the demo</button></form>
      <a class="button" href="/register.php">Create account</a>
    <?php else: ?>
      <a class="button button-main" href="/account.php">Open your account</a>
    <?php endif ?>
    </div>
    <p class="hero-note"><a href="/admin/login.php">Look around the admin portal</a></p>
  </div>
  <div class="nameboard"><span class="nameboard-name">Kharagpur Junction</span><span class="nameboard-code">KGP, Kharagpur division</span></div>
</section>
<section class="spec"><div class="wrap">
  <h2>Kharagpur to Adra, <?= $date->format('l j F') ?></h2>
  <?php journey_list($trains) ?>
</div></section>
</main>
<?php
page_end();
