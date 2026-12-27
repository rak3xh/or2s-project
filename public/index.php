<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$routes = [['ADRA', 'KGP'], ['KGP', 'RNC'], ['SRC', 'KGP'], ['DGHA', 'BKSC']];

page_start('Book a demonstration journey');
user_header($user, '/');
?>
<main id="main">
<section class="home-coach">
  <div class="wrap">
    <div class="home-intro">
      <h1>Where would you like to go?</h1>
      <p>Search, choose your seats and get a ticket. Every train, fare and payment here is fictional.</p>
    </div>
    <div class="home-windows" aria-hidden="true">
      <img src="<?= asset('images/window-family.webp') ?>" width="460" height="438" alt="">
      <img src="<?= asset('images/window-traveller.webp') ?>" width="460" height="438" alt="">
    </div>
  </div>
</section>
<div class="wrap home-search">
  <?php message('info', take_flash()) ?>
  <?php search_form(['from' => '', 'to' => '', 'date' => $tomorrow, 'class' => '', 'quota' => 1]) ?>
</div>
<section class="wrap home-more">
  <div>
    <h2>Try one of these</h2>
    <ul class="route-links">
    <?php foreach ($routes as [$from, $to]): ?>
      <li><a href="/search.php?<?= e(http_build_query(['from' => $from, 'to' => $to, 'date' => $tomorrow, 'quota' => 1])) ?>"><?= e(served_stations()[$from] ?? $from) ?> <?= icon('arrow') ?> <?= e(served_stations()[$to] ?? $to) ?></a></li>
    <?php endforeach ?>
    </ul>
  </div>
  <?php if ($user === null): ?>
  <div class="demo-panel">
    <h2>No account needed</h2>
    <p>The demo gives you your own temporary visitor, so you can book and cancel right away.</p>
    <div class="spec-row">
      <form method="post" action="/demo.php"><?= csrf_field() ?><button class="button button-main">Try the demo</button></form>
      <a class="button" href="/register.php">Create account</a>
    </div>
    <p><a href="/admin/login.php">Look around the admin portal</a></p>
  </div>
  <?php endif ?>
</section>
</main>
<?php
page_end();
