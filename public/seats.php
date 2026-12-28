<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

/** How each class is arranged: seats in one group, then its rows. 0 is the aisle. */
const SEAT_ROWS = [
    'SL' => [8, [[1, 2, 3, 0, 7], [4, 5, 6, 0, 8]]],
    '3A' => [8, [[1, 2, 3, 0, 7], [4, 5, 6, 0, 8]]],
    '2A' => [6, [[1, 2, 0, 5], [3, 4, 0, 6]]],
    '1AC' => [4, [[1, 2], [3, 4]]],
    'FC' => [4, [[1, 2], [3, 4]]],
    'CC' => [10, [[1, 2, 0, 3, 4, 5], [6, 7, 0, 8, 9, 10]]],
    'EC' => [8, [[1, 2, 0, 3, 4], [5, 6, 0, 7, 8]]],
    '2S' => [12, [[1, 2, 3, 0, 4, 5, 6], [7, 8, 9, 0, 10, 11, 12]]],
];

$user = require_user();
$draftId = asked('draft');
$order = $_SESSION['drafts'][$draftId] ?? stop_with(410, t('This booking was not finished'), t('It is no longer open. Search again to start a new one.'));
$date = read_date($order['date']);
$train = date_problem($date) === null ? (trains_on([$order['train']], $date)[$order['train']] ?? null) : null;
$class = $train['classes'][$order['class']] ?? stop_with(410, t('This train cannot be booked'), t('It has left or no longer runs on that date. Search again to see what is available.'));

$count = count($order['passengers']);
$problem = take_flash();
$chosen = null;
if (form_submitted()) {
    $chosen = array_map(fn ($id) => (int) text_value($id), array_slice(is_array($_POST['seats'] ?? null) ? $_POST['seats'] : [], 0, 100));
    $order['seats'] = $chosen;
    try {
        $reference = start_payment($user['id'], $order);
        $_SESSION['drafts'][$draftId] = $order;
        redirect('/payment.php?ref=' . $reference);
    } catch (OrderProblem $error) {
        http_response_code(422);
        $problem = $error->getMessage();
    }
}
$seats = seats_on($train['id'], $class['code'], $train['date']);
$free = array_column(array_filter($seats, fn ($seat) => !$seat['taken']), 'id');
$chosen = array_values(array_intersect($chosen ?? $order['seats'] ?: suggest_seats($order['passengers'], $seats), $free));
[$groupSize, $rows] = SEAT_ROWS[$class['code']];

page_start(t('Seats'));
user_header($user);
?>
<main id="main" class="wrap booking-page">
  <?php booking_steps(2) ?>
  <div class="booking-main">
    <h1><?= $count === 1 ? t('Choose a seat') : t('Choose %d seats', $count) ?></h1>
    <?php message('bad', $problem) ?>
    <?php if (count($free) < $count): ?>
      <?php message('bad', t('There are no longer enough seats in this class.')) ?>
      <p><a class="button" href="/search.php?<?= e(http_build_query(['from' => $train['origin'], 'to' => $train['destination'], 'date' => $train['date'], 'quota' => $order['quota']])) ?>"><?= t('See other trains and classes') ?></a></p>
    <?php else: ?>
    <p><?= t('We picked seats that suit your preferences. Change them if you like.') ?></p>
    <ul class="seat-key"><li><span class="seat">1</span> <?= t('Free') ?></li><li><span class="seat is-chosen">1</span> <?= t('Yours') ?></li><li><span class="seat is-taken">1</span> <?= t('Taken') ?></li></ul>
    <form method="post" class="stack" data-seats="<?= $count ?>" data-loading="<?= t('Checking seats') ?>">
      <?= csrf_field() ?>
      <?php foreach (array_unique(array_column($seats, 'coach')) as $coach): $inCoach = array_values(array_filter($seats, fn ($seat) => $seat['coach'] === $coach)) ?>
      <fieldset class="coach-map">
        <legend><?= e(t('Coach %1$s, %2$s', $coach, class_title($class['code']))) ?></legend>
        <div class="bays">
        <?php foreach (array_chunk($inCoach, $groupSize) as $bay): ?>
          <div class="bay"><?php foreach ($rows as $row): ?><div class="bay-row"><?php foreach ($row as $place): $seat = $place === 0 ? null : ($bay[$place - 1] ?? null) ?>
            <?php if ($seat === null): ?><span class="<?= $place === 0 ? 'aisle' : 'seat-gap' ?>"></span><?php else: ?>
            <label class="seat-choice"><input type="checkbox" name="seats[]" value="<?= $seat['id'] ?>" data-label="<?= e($coach . '-' . $seat['number']) ?>"<?= $seat['taken'] ? ' disabled' : (in_array($seat['id'], $chosen, true) ? ' checked' : '') ?>><span class="seat<?= $seat['taken'] ? ' is-taken' : '' ?>"><span class="visually-hidden"><?= t('Seat') ?> </span><?= $seat['number'] ?><small><span aria-hidden="true"><?= BERTHS[$seat['berth']][1] ?></span><span class="visually-hidden">, <?= t(BERTHS[$seat['berth']][0]) . ($seat['taken'] ? ', ' . t('Taken') : '') ?></span></small></span></label><?php endif ?>
          <?php endforeach ?></div><?php endforeach ?></div>
        <?php endforeach ?>
        </div>
      </fieldset>
      <?php endforeach ?>
      <p class="muted"><?= e(implode(', ', array_map(fn ($berth) => BERTHS[$berth][1] . ' ' . t(BERTHS[$berth][0]), array_unique(array_column($seats, 'berth'))))) ?></p>
      <div class="seat-bar"><output data-seat-status><?= t('Choose %d in total', $count) ?></output><button class="button button-main"><?= t('Continue to payment') ?></button></div>
    </form>
    <?php endif ?>
    <p><a href="/book.php?draft=<?= e($draftId) ?>"><?= t('Back to passengers') ?></a></p>
  </div>
  <?php trip_summary($train, $class, quotas()[$order['quota']], $count) ?>
</main>
<?php
page_end();
