<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$from = find_station(asked('from'));
$to = find_station(asked('to'));
$date = read_date(asked('date'));
$class = isset(train_classes()[asked('class')]) ? asked('class') : null;
$quota = isset(quotas()[(int) asked('quota')]) ? (int) asked('quota') : 1;

$unknown = 'Choose a station from the list.';
$problems = array_filter([
    'from' => $from === null ? $unknown : null,
    'to' => $to === null ? $unknown : ($to === $from ? 'Choose a different station from where you start.' : null),
    'date' => date_problem($date),
    'quota' => $date === null ? null : quota_date_problem($quota, $date),
]);
$values = [
    'from' => $from === null ? asked('from') : station_label($from),
    'to' => $to === null ? asked('to') : station_label($to),
    'date' => asked('date'), 'class' => $class ?? '', 'quota' => $quota,
];
$link = fn (array $changes) => '/search.php?' . http_build_query($changes + ['from' => $from, 'to' => $to, 'date' => $date?->format('Y-m-d'), 'class' => $class ?? '', 'quota' => $quota]);

$trains = $connections = $booked = [];
$nextDate = null;
unset($_SESSION['connection']);
if ($problems === []) {
    $trains = direct_trains($from, $to, $date, $class);
    $free = array_filter($trains, fn ($train) => $class === null ? has_free_seat($train) : $train['classes'][$class]['free'] > 0);
    if ($free === []) {
        $connections = connecting_journeys($from, $to, $date, $class);
        $nextDate = next_direct_date($from, $to, $date, $class);
    }
    if ($connections !== [] && $user !== null) {
        foreach (bookings_of($user['id']) as $booking) {
            if ($booking['status'] === 'confirmed') {
                $booked[$booking['train_id'] . $booking['journey_date']] = $booking['reference'];
            }
        }
        // Lets the ticket page lead back here for the next leg.
        $_SESSION['connection'] = ['page' => $link([]), 'trains' => array_merge(...array_map(fn ($journey) => array_column($journey['legs'], 'id'), $connections))];
    }
} else {
    http_response_code(422);
}

page_start($problems === [] ? served_stations()[$from] . ' to ' . served_stations()[$to] : 'Find trains');
user_header($user);
?>
<main id="main" class="wrap results-page">
  <h1><?= $problems === [] ? e(served_stations()[$from]) . ' to ' . e(served_stations()[$to]) : 'Find trains' ?></h1>
  <?php search_form($values, $problems) ?>
<?php if ($problems === []): ?>
  <div class="day-bar">
    <h2><?= $date->format('l j F Y') ?></h2>
    <nav class="spec-row" aria-label="Other days">
      <?php if (date_problem($date->modify('-1 day')) === null): ?><a class="button" href="<?= e($link(['date' => $date->modify('-1 day')->format('Y-m-d')])) ?>">Day before</a><?php endif ?>
      <?php if (date_problem($date->modify('+1 day')) === null): ?><a class="button" href="<?= e($link(['date' => $date->modify('+1 day')->format('Y-m-d')])) ?>">Day after</a><?php endif ?>
    </nav>
  </div>
  <?php if (quota_rule($quota) !== null): message('info', quotas()[$quota] . ' quota: ' . quota_rule($quota)); endif ?>
  <?php if ($trains !== []): ?>
    <p class="muted"><?= count($trains) ?> direct <?= count($trains) === 1 ? 'train' : 'trains' ?>. Choose a class to book.</p>
    <?php journey_list($trains, $quota) ?>
  <?php endif ?>
  <?php if ($free === []): ?>
    <div class="empty">
      <h3><?= $trains === [] ? 'No direct train' . ($class === null ? '' : ' with ' . e(class_title($class))) . ' on this date' : 'Every direct train is sold out' ?></h3>
      <?php if ($nextDate !== null): ?><p>The next one with seats leaves on <a href="<?= e($link(['date' => $nextDate->format('Y-m-d')])) ?>"><?= $nextDate->format('l j F') ?></a>.</p><?php endif ?>
      <?php if ($connections === []): ?><p>There is no connecting journey either. Try another date<?= $class === null ? '' : ' or any class' ?>.</p><?php endif ?>
    </div>
  <?php endif ?>
  <?php if ($connections !== []): $changes = count($connections[0]['legs']) - 1 ?>
    <h2>Change trains <?= $changes === 1 ? 'once' : "$changes times" ?></h2>
    <?php message('info', 'This is the fewest changes possible. Each train is a separate ticket, so book every leg yourself. If you miss a connection, the other tickets do not change.') ?>
    <ul class="journeys">
    <?php foreach ($connections as $journey): $last = end($journey['legs']) ?>
      <li class="connection">
        <header>
          <h3 class="figures"><?= $journey['legs'][0]['departs']->format('H:i') ?> to <?= $last['arrives']->format('H:i') ?><?= $last['arrives']->format('Y-m-d') !== $date->format('Y-m-d') ? $last['arrives']->format(', D j M') : '' ?></h3>
          <p class="figures"><?= duration_text($journey['minutes']) ?> in total, about <?= rupees($journey['fare']) ?> each for <?= count($journey['legs']) ?> tickets</p>
        </header>
        <ol class="legs">
        <?php foreach ($journey['legs'] as $i => $leg): $ticket = $booked[$leg['id'] . $leg['date']] ?? null ?>
          <?php if ($i > 0): ?><li class="transfer">Change at <strong><?= e($leg['origin_name']) ?></strong>, <?= duration_text($journey['waits'][$i - 1]) ?> to wait</li><?php endif ?>
          <li class="leg">
            <div><h4>Leg <?= $i + 1 ?>: <?= e($leg['name']) ?></h4><span class="muted figures"><?= $leg['number'] ?>, <?= $leg['departs']->format('D j M') ?></span>
              <?php if ($ticket !== null): ?><a class="status status-good" href="/ticket.php?ref=<?= e($ticket) ?>"><?= icon('check') ?>Booked</a><?php endif ?></div>
            <?php journey_times($leg['departs'], $leg['arrives'], $leg['origin_name'], $leg['destination_name']) ?>
            <?php class_options($leg, $quota === 5 && $leg['departs'] >= new DateTimeImmutable('tomorrow +1 day') ? 1 : $quota) ?>
          </li>
        <?php endforeach ?>
        </ol>
      </li>
    <?php endforeach ?>
    </ul>
  <?php endif ?>
<?php endif ?>
</main>
<?php
page_end();
