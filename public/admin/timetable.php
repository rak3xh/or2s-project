<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
if (asked('train') === '') {
    $filters = ['q' => asked('q'), 'day' => in_array(asked('day'), DAYS, true) ? asked('day') : ''];
    $like = text_match($filters['q']);
    $list = page_of(
        't.id, t.train_num, t.train_name, t.is_active, f.stop_name AS origin, d.stop_name AS destination, tt.depart_time, tt.arrive_time, tt.arrive_day, tt.runs_on, (SELECT COUNT(*) FROM train_stops ts WHERE ts.train_id = t.id) AS stops',
        "trains t JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id LEFT JOIN timetable tt ON tt.train_id = t.id
         WHERE (t.train_name LIKE ? OR t.train_num LIKE ? OR f.stop_name LIKE ? OR d.stop_name LIKE ?) AND (? = '' OR FIND_IN_SET(?, tt.runs_on))",
        'tt.depart_time IS NOT NULL, tt.depart_time, t.train_num', [$like, $like, $like, $like, $filters['day'], $filters['day']], (int) asked('page')
    );
    admin_start($admin, 'Timetable', '/admin/timetable.php');
    message('good', take_flash());
    ?>
<form class="admin-filters" role="search" data-loading="Searching">
  <div class="field"><label for="q">Train or station</label><input id="q" name="q" type="search" value="<?= e($filters['q']) ?>"></div>
  <?php select_field('day', 'Runs on', ['' => 'Any day'] + array_combine(DAYS, DAYS), $filters['day']) ?>
  <button class="button">Search</button>
</form>
<?php if ($list['rows'] === []): ?><div class="empty"><p>No trains match. <a href="/admin/timetable.php">Show the whole timetable</a></p></div><?php else: ?>
<div class="table-box" tabindex="0" role="region" aria-label="Timetable"><table class="table figures">
  <thead><tr><th>Departs</th><th>From</th><th>Arrives</th><th>To</th><th>Train</th><th>Stops</th><th>Days</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $row): $set = $row['depart_time'] !== null ?>
    <tr><td><strong><?= $set ? substr($row['depart_time'], 0, 5) : 'Not set' ?></strong></td><td><?= e($row['origin']) ?></td>
      <td><?= $set ? substr($row['arrive_time'], 0, 5) . ($row['arrive_day'] > 0 ? ' <span class="muted">+' . $row['arrive_day'] . '</span>' : '') : '' ?></td><td><?= e($row['destination']) ?></td>
      <td><?= $row['train_num'] ?> <?= e($row['train_name']) ?><?= $row['is_active'] ? '' : ' <span class="muted">(off)</span>' ?></td><td><?= $row['stops'] ?></td>
      <td><?= $set ? e(days_text($row['runs_on'])) : '' ?></td>
      <td><a href="/admin/timetable.php?train=<?= $row['id'] ?>"><?= $set ? 'Edit' : 'Set times' ?><span class="visually-hidden"> for <?= e($row['train_name']) ?></span></a></td></tr>
  <?php endforeach ?>
  </tbody>
</table></div>
    <?php endif;
    pager($list, $filters);
    admin_end();
    exit;
}

$id = (int) asked('train');
$train = train_details($id) ?? stop_with(404, 'Train not found', 'No train has this address.');
$clock = fn (int $after) => gmdate('H:i', (int) ((strtotime('1970-01-01 ' . $train['depart_time'] . ' UTC') + 60 * $after) % 86400));
$form = [
    'departs' => substr($train['depart_time'] ?? '', 0, 5), 'arrives' => substr($train['arrive_time'] ?? '', 0, 5), 'day' => (string) ($train['arrive_day'] ?? 0),
    'days' => $train['runs_on'] === null ? DAYS : explode(',', $train['runs_on']),
    'stops' => array_map(fn ($stop, $i) => ['order' => (string) ($i + 1), 'station' => "{$stop['name']} ({$stop['code']})", 'arrives' => $clock($stop['arrives_after']), 'halt' => (string) $stop['halt_minutes'], 'km' => (string) $stop['distance_km']],
        $train['stops'], array_keys($train['stops'])),
];
$problems = [];
if (form_submitted()) {
    $form = ['departs' => posted('departs'), 'arrives' => posted('arrives'), 'day' => posted('day'), 'days' => array_map(text_value(...), array_values(is_array($_POST['days'] ?? null) ? $_POST['days'] : [])), 'stops' => []];
    foreach (array_slice(array_values(is_array($_POST['stops'] ?? null) ? $_POST['stops'] : []), 0, MOST_STOPS + 3) as $row) {
        $form['stops'][] = array_map(fn ($key) => trim(text_value(is_array($row) ? ($row[$key] ?? '') : '')), ['order' => 'order', 'station' => 'station', 'arrives' => 'arrives', 'halt' => 'halt', 'km' => 'km']);
    }
    try {
        save_timetable($admin, $id, $form);
        flash('Timetable saved. New searches use it straight away.');
        redirect("/admin/timetable.php?train=$id");
    } catch (FormProblem $error) {
        $problems = $error->fields;
        http_response_code(422);
    }
}
$filled = count($form['stops']);
for ($i = $filled; $i < min(MOST_STOPS, $filled + 2); $i++) {
    $form['stops'][$i] = ['order' => (string) ($i + 1), 'station' => '', 'arrives' => '', 'halt' => '', 'km' => ''];
}

admin_start($admin, "Timetable: {$train['train_num']} {$train['train_name']}", '/admin/timetable.php');
message('good', take_flash());
message('bad', $problems === [] ? null : ($problems['general'] ?? $problems['stops'] ?? 'The timetable was not saved. Check the marked details.'));
if ($train['upcoming'] > 0) {
    message('info', $train['upcoming'] . ($train['upcoming'] === 1 ? ' upcoming ticket keeps the times it was' : ' upcoming tickets keep the times they were') . ' sold with. Changes apply to new bookings.');
}
?>
<p><?= e($train['origin_name']) ?> to <?= e($train['destination_name']) ?>, <?= round($train['distance']) ?> km. <a href="/admin/train.php?id=<?= $id ?>">Edit train details</a></p>
<form class="stack" method="post" data-loading="Saving">
  <?= csrf_field() ?>
  <fieldset class="stack"<?= $admin['role'] === 'full' ? '' : ' disabled' ?>>
  <div class="form-pair form-three">
    <?php field('departs', "Leaves {$train['origin_name']}", ['type' => 'time', 'value' => $form['departs']], $problems['departs'] ?? null) ?>
    <?php field('arrives', "Reaches {$train['destination_name']}", ['type' => 'time', 'value' => $form['arrives']], $problems['arrives'] ?? null) ?>
    <?php select_field('day', 'Arrival day', ['Same day', 'Next day', 'Two days later'], $form['day'], $problems['day'] ?? null) ?>
  </div>
  <fieldset class="choices choices-row"><legend>Leaves on</legend>
    <?php foreach (DAYS as $day): ?><label class="tick"><input type="checkbox" name="days[]" value="<?= $day ?>"<?= in_array($day, $form['days'], true) ? ' checked' : '' ?>> <span><?= $day ?></span></label><?php endforeach ?>
    <?php if (isset($problems['days'])): ?><span class="field-error"><?= e($problems['days']) ?></span><?php endif ?>
  </fieldset>
  <h2>Stops on the way</h2>
  <p class="muted">Shown to passengers for information; tickets cover the whole route. Change the order numbers to rearrange stops. Clear a station to remove it.</p>
  <div class="table-box"><table class="table stop-table">
    <thead><tr><th>Order</th><th>Station</th><th>Arrives</th><th>Stops for (min)</th><th>Km from start</th></tr></thead>
    <tbody>
    <?php foreach ($form['stops'] as $i => $row): $wrong = $problems["stop-$i"] ?? null ?>
      <tr<?= $wrong === null ? '' : ' class="has-problem"' ?>><?php foreach (['order' => ['Order', 'number'], 'station' => ['Station', 'text'], 'arrives' => ['Arrives', 'time'], 'halt' => ['Minutes stopped', 'number'], 'km' => ['Kilometres', 'number']] as $key => [$label, $type]): ?>
        <td><input class="cell cell-<?= $key ?>" type="<?= $type ?>" name="stops[<?= $i ?>][<?= $key ?>]" aria-label="<?= $label ?>, stop <?= $i + 1 ?>" value="<?= e($row[$key]) ?>"<?= $type === 'number' ? ' min="1"' : '' ?><?= $key === 'station' ? ' list="stations" autocomplete="off"' : '' ?><?= $wrong !== null && $key === 'station' ? ' aria-invalid="true" aria-describedby="stop-' . $i . '-note"' : '' ?>><?php if ($wrong !== null && $key === 'station'): ?><span class="field-error" id="stop-<?= $i ?>-note"><?= e($wrong) ?></span><?php endif ?></td>
      <?php endforeach ?></tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <div class="spec-row"><button class="button button-main">Save timetable</button><a class="button" href="/admin/timetable.php">Back to the timetable</a></div>
  </fieldset>
  <datalist id="stations"><?php foreach (all_station_labels() as $label): ?><option value="<?= e($label) ?>"></option><?php endforeach ?></datalist>
</form>
<?php
admin_end();
