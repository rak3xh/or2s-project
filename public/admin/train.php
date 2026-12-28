<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$id = asked('id') === '' ? null : (int) asked('id');
$train = $id === null ? null : (train_details($id) ?? stop_with(404, 'Train not found', 'No train has this address.'));
$form = $train === null
    ? ['number' => '', 'name' => '', 'from' => '', 'to' => '', 'distance' => '', 'division' => '', 'active' => true, 'classes' => ['SL', '2S']]
    : ['number' => (string) $train['train_num'], 'name' => $train['train_name'], 'from' => "{$train['origin_name']} ({$train['origin']})", 'to' => "{$train['destination_name']} ({$train['destination']})",
        'distance' => (string) round($train['distance']), 'division' => (string) $train['division_id'], 'active' => (bool) $train['is_active'], 'classes' => $train['classes']];
$problems = [];
if (form_submitted()) {
    foreach (['number', 'name', 'from', 'to', 'distance', 'division'] as $key) {
        $form[$key] = trim(posted($key));
    }
    $form['active'] = posted('active') === '1';
    $form['classes'] = array_map(text_value(...), array_values(is_array($_POST['classes'] ?? null) ? $_POST['classes'] : []));
    try {
        $saved = save_train($admin, $id, $form);
        flash($id === null ? 'Train added. Set its timetable so that it can be booked.' : 'Train saved.');
        redirect($id === null ? "/admin/timetable.php?train=$saved" : "/admin/train.php?id=$saved");
    } catch (FormProblem $error) {
        $problems = $error->fields;
        http_response_code(422);
    }
}

admin_start($admin, $train === null ? 'Add a train' : "{$train['train_num']} {$train['train_name']}", '/admin/trains.php');
message('good', take_flash());
message('bad', $problems === [] ? null : ($problems['general'] ?? 'The train was not saved. Check the marked details.'));
if ($train !== null && $train['upcoming'] > 0) {
    message('info', $train['upcoming'] . ($train['upcoming'] === 1 ? ' upcoming ticket uses' : ' upcoming tickets use') . ' this train. Tickets already sold keep their name, fare and seats, and the route cannot change until they have travelled.');
}
$value = fn (string $key, array $more = []) => ['value' => $form[$key]] + $more;
?>
<form class="stack admin-form" method="post" data-loading="Saving">
  <?= csrf_field() ?>
  <fieldset class="stack"<?= $admin['role'] === 'full' ? '' : ' disabled' ?>>
  <div class="form-pair">
    <?php field('number', 'Train number', $value('number', ['inputmode' => 'numeric', 'maxlength' => '5']), $problems['number'] ?? null) ?>
    <?php field('name', 'Name', $value('name', ['maxlength' => '80']), $problems['name'] ?? null) ?>
    <?php field('from', 'From', $value('from', ['list' => 'stations', 'autocomplete' => 'off']), $problems['from'] ?? null) ?>
    <?php field('to', 'To', $value('to', ['list' => 'stations', 'autocomplete' => 'off']), $problems['to'] ?? null) ?>
    <?php field('distance', 'Distance in km', $value('distance', ['inputmode' => 'numeric', 'maxlength' => '4']), $problems['distance'] ?? null, 'Fares are worked out from this.') ?>
    <?php select_field('division', 'Division', ['' => 'Choose'] + divisions(), $form['division'], $problems['division'] ?? null) ?>
  </div>
  <fieldset class="choices"><legend>Classes on sale</legend>
    <?php foreach (train_classes() as $code => $name): ?>
    <label class="tick"><input type="checkbox" name="classes[]" value="<?= e($code) ?>"<?= in_array($code, $form['classes'], true) ? ' checked' : '' ?>> <span><?= e($name) ?>, <?= COACH_PLANS[$code][0] ?> seats</span></label>
    <?php endforeach ?>
    <?php if (isset($problems['classes'])): ?><span class="field-error"><?= e($problems['classes']) ?></span><?php endif ?>
  </fieldset>
  <label class="tick"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> <span>Running. Untick to stop new bookings without affecting tickets already sold.</span></label>
  <div class="spec-row"><button class="button button-main"<?= $train !== null && $train['is_active'] ? ' data-confirm-unless="active" data-confirm="Stop selling this train? Tickets already sold stay valid."' : '' ?>>Save train</button>
    <a class="button" href="/admin/trains.php">Back to trains</a></div>
  </fieldset>
  <datalist id="stations"><?php foreach (all_station_labels() as $label): ?><option value="<?= e($label) ?>"></option><?php endforeach ?></datalist>
</form>
<?php if ($train !== null): ?>
<section class="stack">
  <div class="admin-bar"><h2>Schedule</h2><a class="button" href="/admin/timetable.php?train=<?= $id ?>"><?= $train['depart_time'] === null ? 'Set timetable' : 'Edit timetable' ?></a></div>
  <?php if ($train['depart_time'] === null): message('info', 'This train has no timetable, so passengers cannot find it yet.'); else: train_route($train); endif ?>
</section>
<?php endif;
admin_end();
