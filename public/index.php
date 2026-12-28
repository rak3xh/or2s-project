<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$routes = [['ADRA', 'KGP'], ['KGP', 'RNC'], ['SRC', 'KGP'], ['DGHA', 'BKSC']];
$search = fn (string $from, string $to) => '/search.php?' . http_build_query(['from' => $from, 'to' => $to, 'date' => $tomorrow, 'quota' => 1]);
$steps = [
    t('Train') => t('Search by station and date. See times, fares and free seats in every class.'),
    t('Passengers') => t('Add up to six people. Only a name, age and gender are asked for, and made-up ones are fine.'),
    t('Seats') => t('Pick exact seats and berths on a map of the coach.'),
    t('Payment') => t('Simulate a payment that succeeds or fails. No money or card details are involved.'),
    t('Ticket') => t('Get a PNR and a QR code, print the ticket, or cancel it and free the seats.'),
];
// A real example from the timetable: the route with the fewest changes between two of its stations.
$example = null;
foreach (routes_by_changes(timetable(), 'DGHA', 'BKSC') as $example) {
    break;
}

page_start(t('Book a demonstration journey'));
user_header($user, '/');
?>
<main id="main">
<section class="home-coach">
  <div class="wrap">
    <div class="home-intro">
      <h1><?= t('Where would you like to go?') ?></h1>
      <p><?= t('Or2S is a working demonstration of a railway booking system. Every train, fare and payment here is fictional.') ?></p>
      <?php if ($user === null): ?>
      <form method="post" action="/demo.php"><?= csrf_field() ?><button class="button button-main"><?= t('Try the demo') ?></button> <span><?= t('No account needed') ?></span></form>
      <?php endif ?>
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
    <h2><?= t('Try one of these') ?></h2>
    <ul class="route-links">
    <?php foreach ($routes as [$from, $to]): ?>
      <li><a href="<?= e($search($from, $to)) ?>"><?= e(served_stations()[$from] ?? $from) ?> <?= icon('arrow') ?> <?= e(served_stations()[$to] ?? $to) ?></a></li>
    <?php endforeach ?>
    </ul>
  </div>
  <div>
    <h2><?= t('Why it exists') ?></h2>
    <p><?= t('Booking a train looks simple until two people want the same seat, a payment fails half-way, or no direct train exists. Or2S was built to handle those moments properly, and to show how.') ?></p>
    <p><a href="/about.php"><?= t('How it was built') ?></a></p>
  </div>
</section>
<section class="home-band">
  <div class="wrap">
    <h2><?= t('From search to ticket') ?></h2>
    <ol class="line-map">
    <?php foreach ($steps as $name => $text): ?>
      <li><h3><?= $name ?></h3><p><?= $text ?></p></li>
    <?php endforeach ?>
    </ol>
  </div>
</section>
<section class="wrap home-more">
  <div>
    <h2><?= t('No direct train? It finds the changes') ?></h2>
    <p><?= t('A breadth-first search looks through the timetable and offers the journey with the fewest changes, with enough time at each station.') ?></p>
    <?php if ($example !== null): ?>
    <p><a class="button" href="<?= e($search('DGHA', 'BKSC')) ?>"><?= t('See this journey') ?></a></p>
    <?php endif ?>
  </div>
  <?php if ($example !== null): ?>
  <ol class="route-example" aria-label="<?= t('Example journey') ?>">
    <?php foreach ($example as $i => $code): ?><li><strong><?= e(served_stations()[$code] ?? $code) ?></strong> <span class="muted"><?= $i === 0 ? t('Start') : ($i === count($example) - 1 ? t('Arrive') : t('Change trains')) ?></span></li><?php endforeach ?>
  </ol>
  <?php endif ?>
</section>
<section class="home-admin">
  <div class="wrap">
    <img src="<?= asset('images/admin-portal.webp') ?>" width="1100" height="688" loading="lazy" alt="<?= t('The admin dashboard, with booking totals, a chart and popular routes') ?>">
    <div>
      <h2><?= t('Look behind the counter') ?></h2>
      <p><?= t('Staff manage trains, timetables, fares, stations and bookings in a separate portal. Visitors can open all of it, but the database itself refuses their changes.') ?></p>
      <p><a class="button button-light" href="/admin/login.php"><?= t('Look around the admin portal') ?></a></p>
    </div>
  </div>
</section>
<section class="wrap home-more">
  <div>
    <h2><?= t('Built to be trusted') ?></h2>
    <ul class="check-list">
      <li><?= icon('check') ?><?= t('A seat can be sold only once for each date. The database enforces it, even when two people pay together.') ?></li>
      <li><?= icon('check') ?><?= t('Only you can open your tickets.') ?></li>
      <li><?= icon('check') ?><?= t('No Aadhaar, PAN, phone or card number is ever asked for.') ?></li>
      <li><?= icon('check') ?><?= t('No trackers and no outside services.') ?></li>
    </ul>
  </div>
  <?php if ($user === null): ?>
  <div class="demo-panel">
    <h2><?= t('No account needed') ?></h2>
    <p><?= t('The demo gives you your own temporary visitor, so you can book and cancel right away.') ?></p>
    <div class="spec-row">
      <form method="post" action="/demo.php"><?= csrf_field() ?><button class="button button-main"><?= t('Try the demo') ?></button></form>
      <a class="button" href="/register.php"><?= t('Create account') ?></a>
    </div>
  </div>
  <?php endif ?>
</section>
</main>
<?php
page_end();
