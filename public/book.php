<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = require_user();
$draftId = asked('draft');
$draft = $_SESSION['drafts'][$draftId] ?? null;
$order = $draft ?? ['train' => (int) asked('train'), 'date' => asked('date'), 'class' => asked('class'), 'quota' => (int) asked('quota'), 'declared' => false, 'passengers' => [], 'seats' => []];

$date = read_date($order['date']);
$train = date_problem($date) === null ? (trains_on([$order['train']], $date)[$order['train']] ?? null) : null;
$class = $train['classes'][$order['class']] ?? null;
if ($class === null || $class['free'] === 0 || !isset(quotas()[$order['quota']])) {
    stop_with(410, t('This train cannot be booked'), t('It has left, is sold out or does not run on that date. Search again to see what is available.'));
}
$berths = array_values(array_unique(array_column(seats_on($train['id'], $class['code'], $train['date']), 'berth')));
sort($berths);

$blank = ['name' => '', 'age' => 0, 'gender' => '', 'berth' => 0];
$passengers = $order['passengers'] ?: [$blank];
$problems = ['passengers' => [], 'general' => null];
if (form_submitted()) {
    $passengers = [];
    foreach (array_slice(array_values(is_array($_POST['passengers'] ?? null) ? $_POST['passengers'] : []), 0, MOST_PASSENGERS) as $row) {
        $row = is_array($row) ? $row : [];
        $age = text_value($row['age'] ?? '');
        $passengers[] = [
            'name' => clean_name(text_value($row['name'] ?? '')),
            'age' => preg_match('/^\d{1,3}$/', $age) === 1 ? (int) $age : 0,
            'gender' => text_value($row['gender'] ?? ''),
            'berth' => (int) text_value($row['berth'] ?? ''),
        ];
    }
    $passengers = $passengers ?: [$blank];
    $order['quota'] = isset(quotas()[(int) posted('quota')]) ? (int) posted('quota') : 1;
    $order['declared'] = posted('declared') === '1';
    $action = posted('action');
    if ($action === 'add' && count($passengers) < MOST_PASSENGERS) {
        $passengers[] = $blank;
    } elseif (preg_match('/^remove-([0-5])$/', $action, $match) === 1 && count($passengers) > 1) {
        unset($passengers[(int) $match[1]]);
        $passengers = array_values($passengers);
    } elseif ($action === 'continue') {
        $problems = passenger_problems($passengers, $order['quota'], $order['declared'], true);
        $problems['general'] ??= quota_date_problem($order['quota'], $date);
        if (count($passengers) > $class['free']) {
            $problems['general'] ??= t('Seats left in this class: %d. Remove a passenger or choose another class.', $class['free']);
        }
        if ($problems['general'] === null && $problems['passengers'] === []) {
            $order['passengers'] = $passengers;
            $order['seats'] = [];
            $draftId = $draft === null ? bin2hex(random_bytes(8)) : $draftId;
            // Keeps a few unfinished bookings, so that two tabs do not disturb each other.
            $_SESSION['drafts'] = array_slice([$draftId => $order] + ($_SESSION['drafts'] ?? []), 0, 5, true);
            redirect('/seats.php?draft=' . $draftId);
        }
        http_response_code(422);
    }
}

page_start(t('Passengers'));
user_header($user);
?>
<main id="main" class="wrap booking-page">
  <?php booking_steps(1) ?>
  <div class="booking-main">
    <h1><?= t('Who is travelling?') ?></h1>
    <?php message('bad', $problems['general'] ?? ($problems['passengers'] === [] ? null : t('Check the marked details.'))) ?>
    <form method="post" class="stack" data-loading="<?= t('Saving') ?>" novalidate>
      <?= csrf_field() ?>
      <button class="visually-hidden" name="action" value="continue" tabindex="-1" aria-hidden="true"><?= t('Continue') ?></button>
      <?php foreach ($passengers as $i => $passenger): $wrong = $problems['passengers'][$i] ?? [] ?>
      <fieldset class="passenger">
        <legend><?= t('Passenger %d', $i + 1) ?></legend>
        <?php foreach (['name' => t('Name'), 'age' => t('Age')] as $key => $label): $id = "p$i-$key" ?>
        <div class="field field-<?= $key ?>"><label for="<?= $id ?>"><?= $label ?></label>
          <input id="<?= $id ?>" name="passengers[<?= $i ?>][<?= $key ?>]" required autocomplete="off"<?= $key === 'age' ? ' inputmode="numeric" maxlength="3"' : ' maxlength="80"' ?> value="<?= e($passenger[$key] ?: '') ?>"<?= isset($wrong[$key]) ? ' aria-invalid="true" aria-describedby="' . $id . '-note"' : '' ?>>
          <?php if (isset($wrong[$key])): ?><span class="field-error" id="<?= $id ?>-note"><?= e($wrong[$key]) ?></span><?php endif ?></div>
        <?php endforeach ?>
        <div class="field"><label for="p<?= $i ?>-gender"><?= t('Gender') ?></label>
          <select id="p<?= $i ?>-gender" name="passengers[<?= $i ?>][gender]" required<?= isset($wrong['gender']) ? ' aria-invalid="true" aria-describedby="p' . $i . '-gender-note"' : '' ?>><option value=""><?= t('Choose') ?></option>
            <?php foreach (GENDERS as $gender): ?><option value="<?= $gender ?>"<?= $gender === $passenger['gender'] ? ' selected' : '' ?>><?= t($gender) ?></option><?php endforeach ?></select>
          <?php if (isset($wrong['gender'])): ?><span class="field-error" id="p<?= $i ?>-gender-note"><?= e($wrong['gender']) ?></span><?php endif ?></div>
        <div class="field"><label for="p<?= $i ?>-berth"><?= t('Seat preference') ?></label>
          <select id="p<?= $i ?>-berth" name="passengers[<?= $i ?>][berth]"><option value="0"><?= t('No preference') ?></option>
            <?php foreach ($berths as $berth): ?><option value="<?= $berth ?>"<?= $berth === $passenger['berth'] ? ' selected' : '' ?>><?= t(BERTHS[$berth][0]) ?></option><?php endforeach ?></select></div>
        <?php if (count($passengers) > 1): ?><button class="button passenger-remove" name="action" value="remove-<?= $i ?>" formnovalidate><span aria-hidden="true"><?= t('Remove') ?></span><span class="visually-hidden"><?= t('Remove passenger %d', $i + 1) ?></span></button><?php endif ?>
      </fieldset>
      <?php endforeach ?>
      <?php if (count($passengers) < MOST_PASSENGERS): ?><button class="button" name="action" value="add" formnovalidate><?= t('Add another passenger') ?></button><?php endif ?>
      <div class="field narrow"><label for="quota"><?= t('Quota') ?></label><select id="quota" name="quota" aria-describedby="quota-note">
        <?php foreach (quotas() as $id => $name): ?><option value="<?= $id ?>"<?= $id === $order['quota'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select>
        <span class="field-hint" id="quota-note"><?= e(quota_rule($order['quota']) ?? t('Open to everyone.')) ?></span></div>
      <label class="tick"><input type="checkbox" name="declared" value="1"<?= $order['declared'] ? ' checked' : '' ?>> <span><?= t('We qualify for this quota. Needed only for Person with Disability and Pregnant Women; no proof is asked for.') ?></span></label>
      <p class="muted"><?= t('Made-up names are fine. No identity numbers or contact details are needed.') ?></p>
      <button class="button button-main" name="action" value="continue"><?= t('Continue to seats') ?></button>
    </form>
  </div>
  <?php trip_summary($train, $class, quotas()[$order['quota']], count($passengers)) ?>
</main>
<?php
page_end();
