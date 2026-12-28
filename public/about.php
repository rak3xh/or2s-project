<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$size = db_query('SELECT (SELECT COUNT(*) FROM trains WHERE is_active) AS trains, (SELECT COUNT(*) FROM stops) AS stations')->fetch_assoc();

page_start(t('About this project'));
user_header($user, '/about.php');
?>
<main id="main" class="wrap about-page">
  <h1><?= t('About this project') ?></h1>
  <?php if (language() !== 'en'): message('info', t('The technical details on this page are in English.')); endif ?>
  <div class="about-text" lang="en">
  <p class="lead">Or2S, the Online Railway Reservation System, is a portfolio project that shows a complete booking journey: search, seats, payment, ticket and cancellation. It began as a student project and was rebuilt around correctness and security.</p>
  <p>Station names are real places. Times, fares, seats and many of the <?= $size['trains'] ?> trains are invented, and nothing here can be used to travel.</p>

  <h2>How it is put together</h2>
  <p>The site is plain PHP 8.4 with a MySQL database, in one Docker image running Apache. There is no framework and no build step. Pages are ordinary HTML forms that work without JavaScript; a small script adds the seat counter, voice search and confirmation questions.</p>
  <dl class="about-facts">
    <div><dt>Pages</dt><dd>PHP 8.4, HTML, CSS</dd></div>
    <div><dt>Browser script</dt><dd>One JavaScript file, no libraries</dd></div>
    <div><dt>Database</dt><dd>MySQL 8.4 or 9, InnoDB</dd></div>
    <div><dt>Hosting</dt><dd>One Docker container and one database</dd></div>
    <div><dt>Tests</dt><dd>PHP, run on GitHub for each push</dd></div>
  </dl>

  <h2>Database</h2>
  <p>The structure is built by numbered migration files that run once each, in order, and are never edited afterwards. Stations, trains, timetables, classes and seats describe what can be booked. Bookings, passengers, seat reservations and payments record what happened. Foreign keys keep them consistent, and a ticket keeps the train name, times and fare it was sold with, whatever changes later. There are <?= $size['stations'] ?> stations; trains run between a small group of them.</p>

  <h2>Finding a route</h2>
  <p>When no direct train has a free seat, a breadth-first search treats stations as points and trains as the links between them. It explores all journeys with one change before any with two, so the first possible answer has the fewest changes. Each candidate is then checked against the real timetable: the train must run that day, have a seat, and leave 30 minutes to 18 hours after the previous one arrives.</p>

  <h2>Selling a seat once</h2>
  <p>A reservation is identified by its seat and date, and the database accepts each pair only once. If two people pay for the same seat at the same moment, one gets a ticket and the other is asked to choose again. The payment, booking, passengers and seats are saved together or not at all.</p>

  <h2>Simulated payments</h2>
  <p>There is no payment company behind this site. You choose whether the payment succeeds or fails, which shows how both cases are handled. No card, bank or UPI details are asked for, and refunds are simulated too.</p>

  <h2>Security</h2>
  <ul>
    <li>Passwords are stored as bcrypt hashes, and repeated login attempts are limited.</li>
    <li>Every query with outside input uses prepared statements, and all output is escaped.</li>
    <li>Every form carries a token that other websites cannot guess.</li>
    <li>A strict content policy blocks scripts from anywhere else.</li>
    <li>Tickets are looked up by owner, so a guessed PNR opens nothing.</li>
    <li>The public admin demonstration uses a read-only database session, and admin changes are logged.</li>
  </ul>

  <h2>What it leaves out</h2>
  <ul>
    <li>Tickets cover a train's whole route. Stops on the way are shown but cannot be booked separately.</li>
    <li>There is no waiting list, and a journey with changes is booked one train at a time.</li>
    <li>The site never sends email, so password resets go through the site owner.</li>
  </ul>
  </div>
  <p class="spec-row"><a class="button button-main" href="/"><?= t('Find trains') ?></a> <a class="button" href="/contact.php"><?= t('Contact') ?></a></p>
</main>
<?php
page_end();
