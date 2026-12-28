<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$classes = db_query('SELECT class_code, class_name, fare_per_km, minimum_fare FROM train_class ORDER BY class_id')->fetch_all(MYSQLI_ASSOC);
$fares = [];
foreach ($classes as $class) {
    $fares[$class['class_code']] = ['rate' => $class['fare_per_km'], 'minimum' => (string) $class['minimum_fare']];
}
$problems = [];
if (form_submitted()) {
    foreach ($fares as $code => $_) {
        $row = is_array($_POST['fares'][$code] ?? null) ? $_POST['fares'][$code] : [];
        $fares[$code] = ['rate' => trim(text_value($row['rate'] ?? '')), 'minimum' => trim(text_value($row['minimum'] ?? ''))];
    }
    try {
        save_fares($admin, $fares);
        flash('Fares saved. They apply to new bookings only.');
        redirect('/admin/fares.php');
    } catch (FormProblem $error) {
        $problems = $error->fields;
        http_response_code(422);
    }
}

admin_start($admin, 'Fares', '/admin/fares.php');
message('good', take_flash());
message('bad', $problems === [] ? null : 'Nothing was saved. Check the marked fares.');
?>
<p>A demonstration fare is the distance times the rate, rounded up, and never less than the minimum. Tickets already sold keep their fare.</p>
<form class="stack" method="post" data-loading="Saving">
  <?= csrf_field() ?>
  <fieldset class="stack"<?= $admin['role'] === 'full' ? '' : ' disabled' ?>>
  <div class="table-box"><table class="table stop-table figures">
    <thead><tr><th>Class</th><th>Rate per km (₹)</th><th>Minimum (₹)</th><th>Example, 200 km</th></tr></thead>
    <tbody>
    <?php foreach ($classes as $class): $code = $class['class_code'] ?>
      <tr><th scope="row"><?= e($class['class_name']) ?></th>
      <?php foreach (['rate' => ['Rate per km', 'decimal'], 'minimum' => ['Minimum fare', 'numeric']] as $key => [$label, $mode]): $wrong = $problems["$code-$key"] ?? null ?>
        <td><input class="cell cell-km" name="fares[<?= e($code) ?>][<?= $key ?>]" inputmode="<?= $mode ?>" required aria-label="<?= $label ?>, <?= e($class['class_name']) ?>" value="<?= e($fares[$code][$key]) ?>"<?= $wrong !== null ? ' aria-invalid="true"' : '' ?>><?php if ($wrong !== null): ?><span class="field-error"><?= e($wrong) ?></span><?php endif ?></td>
      <?php endforeach ?>
      <td><?= rupees(max((int) $class['minimum_fare'], (int) ceil(round(200 * $class['fare_per_km'], 2)))) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <div class="spec-row"><button class="button button-main" data-confirm="Change demonstration fares for all new bookings?">Save fares</button></div>
  </fieldset>
</form>
<?php
admin_end();
