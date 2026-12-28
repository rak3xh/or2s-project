<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$id = asked('id') === '' ? null : (int) asked('id');
$station = $id === null ? null : (db_query('SELECT stop_code, stop_name, division_id FROM stops WHERE stop_id = ?', [$id])->fetch_assoc() ?? stop_with(404, 'Station not found', 'No station has this address.'));
$form = ['code' => $station['stop_code'] ?? '', 'name' => $station['stop_name'] ?? '', 'division' => (string) ($station['division_id'] ?? '')];
$problems = [];
if (form_submitted()) {
    if ($id !== null && posted('action') === 'delete') {
        if (delete_station($admin, $id)) {
            flash('Station deleted.');
            redirect('/admin/stations.php');
        }
        $problems['general'] = 'This station is used by trains or tickets, so it cannot be deleted.';
    } else {
        $form = ['code' => trim(posted('code')), 'name' => trim(posted('name')), 'division' => posted('division')];
        try {
            save_station($admin, $id, $form);
            flash($id === null ? 'Station added. Trains can now use it.' : 'Station saved. Tickets already sold keep the old name.');
            redirect('/admin/stations.php?q=' . urlencode(strtoupper($form['code'])));
        } catch (FormProblem $error) {
            $problems = $error->fields;
        }
    }
    http_response_code(422);
}
$trains = $id === null ? [] : db_query(
    'SELECT DISTINCT t.id, t.train_num, t.train_name FROM trains t LEFT JOIN train_stops ts ON ts.train_id = t.id WHERE t.from_stop_id = ? OR t.to_stop_id = ? OR ts.stop_id = ? ORDER BY t.train_num', [$id, $id, $id]
)->fetch_all(MYSQLI_ASSOC);

admin_start($admin, $station === null ? 'Add a station' : "{$station['stop_name']} ({$station['stop_code']})", '/admin/stations.php');
message('bad', $problems === [] ? null : ($problems['general'] ?? 'The station was not saved. Check the marked details.'));
?>
<form class="stack admin-form" method="post" data-loading="Saving">
  <?= csrf_field() ?>
  <fieldset class="stack"<?= $admin['role'] === 'full' ? '' : ' disabled' ?>>
  <div class="form-pair">
    <?php field('code', 'Code', ['value' => $form['code'], 'maxlength' => '8', 'autocapitalize' => 'characters'], $problems['code'] ?? null, 'Letters only. Must be unique.') ?>
    <?php field('name', 'Name', ['value' => $form['name'], 'maxlength' => '80'], $problems['name'] ?? null) ?>
    <?php select_field('division', 'Division', ['' => 'Choose'] + divisions(), $form['division'], $problems['division'] ?? null) ?>
  </div>
  <div class="spec-row"><button class="button button-main" name="action" value="save">Save station</button>
    <a class="button" href="/admin/stations.php">Back to stations</a>
    <?php if ($id !== null && $trains === []): ?><button class="button button-danger" name="action" value="delete" formnovalidate data-confirm="Delete this station? This can't be undone.">Delete station</button><?php endif ?></div>
  </fieldset>
</form>
<?php if ($id !== null): ?>
<section class="stack"><h2>Trains here</h2>
<?php if ($trains === []): ?><p class="muted">No trains use this station.</p><?php else: ?>
<ul class="plain-list figures"><?php foreach ($trains as $train): ?><li><a href="/admin/train.php?id=<?= $train['id'] ?>"><?= $train['train_num'] ?> <?= e($train['train_name']) ?></a></li><?php endforeach ?></ul>
<?php endif ?></section>
<?php endif;
admin_end();
