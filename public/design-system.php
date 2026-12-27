<?php
declare(strict_types=1);

require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/trains.php';

$date = new DateTimeImmutable('tomorrow');
try {
    $trains = direct_trains('ADRA', 'KGP', $date);
} catch (Throwable $error) {
    error_log('Design system: database error ' . $error->getCode());
    $trains = null;
}

page_start('Design system');
?>
<header class="coach">
  <div class="wrap"><a class="brand" href="/">Or2S</a><span>Design system</span></div>
</header>

<main id="main">
<section class="wrap spec-hero">
  <div>
    <h1>One railway, two portals</h1>
    <p>The shared parts for the passenger and admin portals, drawn from station nameboards, coach stripes and departure boards. Controls on this page show appearance only.</p>
  </div>
  <div class="nameboard"><span class="nameboard-name">Kharagpur Junction</span><span class="nameboard-code">KGP, Kharagpur division</span></div>
</section>

<section class="spec"><div class="wrap">
  <h2>Colour</h2>
  <p class="spec-intro">Maroon carries structure. Yellow marks the one main action, the current step and station names, always with dark text. Green and red are kept for outcomes.</p>
  <ul class="swatches">
    <li class="swatch-maroon">Coach maroon<span>#7E2525</span></li>
    <li class="swatch-dark">Deep maroon<span>#571618</span></li>
    <li class="swatch-yellow">Signal yellow<span>#FFC107</span></li>
    <li class="swatch-ink">Ink<span>#241416</span></li>
    <li class="swatch-paper">Surface<span>#FFFFFF</span></li>
    <li class="swatch-good">Confirmed<span>#17603B</span></li>
    <li class="swatch-bad">Problem<span>#A81C14</span></li>
  </ul>
</div></section>

<section class="spec"><div class="wrap">
  <h2>Search and results</h2>
  <form class="journey-search">
    <div class="field"><label for="from">From</label><input id="from" value="Adra Junction (ADRA)"></div>
    <button class="button button-square" type="button" aria-label="Swap stations"><?= icon('swap') ?></button>
    <div class="field"><label for="to">To</label><input id="to" value="Kharagpur Junction (KGP)"></div>
    <div class="field"><label for="date">Date</label><input id="date" type="date" value="<?= $date->format('Y-m-d') ?>"></div>
    <button class="button button-main" type="button">Find trains</button>
  </form>
<?php if ($trains === null): ?>
  <p class="message message-bad" role="status"><?= icon('alert') ?>Trains can't be loaded right now. Please try again in a moment.</p>
<?php else: ?>
  <h3>Adra to Kharagpur, <?= $date->format('l j F') ?></h3>
  <ul class="journeys">
  <?php foreach (array_slice($trains, 0, 4) as $train): ?>
    <li class="journey">
      <div><h4><?= e($train['name']) ?></h4><span class="muted figures"><?= $train['number'] ?></span></div>
      <div class="journey-times figures">
        <time datetime="<?= $train['departs']->format('Y-m-d\TH:i') ?>"><?= $train['departs']->format('H:i') ?></time>
        <span class="track"><?= duration_text($train['minutes']) ?></span>
        <time datetime="<?= $train['arrives']->format('Y-m-d\TH:i') ?>"><?= $train['arrives']->format('H:i') ?></time>
      </div>
      <ul class="classes figures">
      <?php foreach ($train['classes'] as $class): ?>
        <li class="class-option<?= $class['free'] === 0 ? ' is-full' : '' ?>">
          <strong><abbr title="<?= e($class['name']) ?>"><?= e($class['code']) ?></abbr> <span>₹<?= number_format($class['fare']) ?></span></strong>
          <span><?= $class['free'] === 0 ? 'Sold out' : $class['free'] . ' seats left' ?></span>
        </li>
      <?php endforeach ?>
      </ul>
    </li>
  <?php endforeach ?>
  </ul>
<?php endif ?>
</div></section>

<section class="spec"><div class="wrap">
  <h2>Booking</h2>
  <ol class="steps">
    <li class="is-done">Train</li><li class="is-done">Passengers</li><li aria-current="step">Seats</li><li>Payment</li><li>Ticket</li>
  </ol>
  <div class="spec-columns">
    <div>
      <h3>Actions</h3>
      <div class="spec-row">
        <button class="button button-main" type="button">Simulate payment</button>
        <button class="button" type="button">Back to seats</button>
        <button class="button button-danger" type="button">Cancel ticket</button>
        <button class="button" type="button" disabled>Sold out</button>
      </div>
      <h3>Fields</h3>
      <div class="field"><label for="age">Age</label><input id="age" inputmode="numeric" value="130" aria-invalid="true" aria-describedby="age-error"><span class="field-error" id="age-error">Enter an age from 1 to 120.</span></div>
      <h3>Messages and status</h3>
      <p class="message message-good"><?= icon('check') ?>Ticket cancelled. Seat S1-14 is available again.</p>
      <p class="message message-bad"><?= icon('alert') ?>Seat 14 was just taken. Choose another seat.</p>
      <p class="message"><?= icon('info') ?>This payment is simulated. No money is taken.</p>
      <div class="spec-row"><span class="status status-good"><?= icon('check') ?>Confirmed</span><span class="status status-bad"><?= icon('close') ?>Cancelled</span><span class="status status-waiting">Departs today</span></div>
    </div>
    <div>
      <h3>Seats</h3>
      <div class="seats figures" role="img" aria-label="Example seat map: seats 3, 6 and 7 are taken, seat 10 is chosen">
      <?php for ($seat = 1; $seat <= 16; $seat++): ?>
        <span class="seat<?= in_array($seat, [3, 6, 7], true) ? ' is-taken' : ($seat === 10 ? ' is-chosen' : '') ?>"><?= $seat ?></span>
      <?php endfor ?>
      </div>
    </div>
  </div>
  <h3>Ticket</h3>
  <article class="ticket">
    <header class="ticket-head"><span class="ticket-pnr figures">PNR 482 915 7730</span><span class="status status-good"><?= icon('check') ?>Confirmed</span></header>
    <div class="ticket-body">
      <div class="journey-times figures"><div><time>06:00</time><br>Adra Junction</div><span class="track">3 h 15 min</span><div><time>09:15</time><br>Kharagpur Junction</div></div>
      <dl class="facts"><div><dt>Passenger</dt><dd>Asha Demo, 32</dd></div><div><dt>Train</dt><dd>Samarsata SF Express</dd></div><div><dt>Class</dt><dd>Sleeper</dd></div><div><dt>Coach and seat</dt><dd class="figures">S1, 14 Upper</dd></div><div><dt>Fare</dt><dd class="figures">₹152</dd></div></dl>
    </div>
    <footer class="ticket-foot">Demonstration ticket. Not valid for travel.</footer>
  </article>
</div></section>

<section class="spec"><div class="wrap">
  <h2>Admin portal</h2>
  <p class="spec-intro">The same colours, type and controls, set tighter for daily work, with the current page marked in yellow.</p>
  <div class="admin-frame"><div class="admin">
    <nav class="admin-nav" aria-label="Example admin navigation"><ul><li aria-current="page">Trains</li><li>Stations</li><li>Timetable</li><li>Bookings</li><li>Users</li></ul></nav>
    <div class="admin-main">
      <div class="admin-bar"><h3>Trains</h3><button class="button button-main" type="button">Add train</button></div>
      <p class="message"><?= icon('info') ?>View-only demonstration. Changes are switched off.</p>
      <div class="table-box" tabindex="0" role="region" aria-label="Example train table"><table class="table figures">
        <thead><tr><th>Number</th><th>Train</th><th>Departs</th><th>Arrives</th><th class="number">Classes</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($trains ?? [], 0, 5) as $train): ?>
          <tr><td><?= $train['number'] ?></td><td><?= e($train['name']) ?></td><td><?= $train['departs']->format('H:i') ?></td><td><?= $train['arrives']->format('H:i') ?></td><td class="number"><?= count($train['classes']) ?></td><td><span class="status status-good">Running</span></td></tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
    </div>
  </div></div>
</div></section>
</main>
<?php
page_end();
