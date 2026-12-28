<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$filters = ['q' => asked('q'), 'station' => asked('station'), 'status' => asked('status')];
$station = $filters['station'] === '' ? 0 : (any_station($filters['station']) ?? -1);
$like = text_match($filters['q']);
$state = ['on' => 'AND t.is_active', 'off' => 'AND NOT t.is_active', 'untimed' => 'AND tt.id IS NULL'][$filters['status']] ?? '';
$list = page_of(
    "t.id, t.train_num, t.train_name, t.is_active, t.distance, f.stop_name AS origin, d.stop_name AS destination, tt.depart_time, tt.id AS timed,
     (SELECT GROUP_CONCAT(DISTINCT c.class_code ORDER BY c.class_id SEPARATOR ', ') FROM train_seats s JOIN train_class c ON c.class_id = s.class_id WHERE s.train_id = t.id AND s.is_active) AS classes",
    "trains t JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id LEFT JOIN timetable tt ON tt.train_id = t.id
     WHERE (t.train_name LIKE ? OR t.train_num LIKE ?) AND (? = 0 OR ? IN (t.from_stop_id, t.to_stop_id)) $state",
    't.train_num', [$like, $like, $station, $station], (int) asked('page')
);

admin_start($admin, 'Trains', '/admin/trains.php');
message('good', take_flash());
?>
<div class="admin-bar">
  <form class="admin-filters" role="search" data-loading="Searching">
    <div class="field"><label for="q">Name or number</label><input id="q" name="q" type="search" value="<?= e($filters['q']) ?>"></div>
    <div class="field"><label for="station">From or to</label><input id="station" name="station" list="stations" value="<?= e($filters['station']) ?>"></div>
    <?php select_field('status', 'Status', ['' => 'All', 'on' => 'Running', 'off' => 'Switched off', 'untimed' => 'No timetable'], $filters['status']) ?>
    <button class="button">Search</button>
    <datalist id="stations"><?php foreach (array_keys(served_stations()) as $code): ?><option value="<?= e(station_label($code)) ?>"></option><?php endforeach ?></datalist>
  </form>
  <a class="button button-main" href="/admin/train.php">Add a train</a>
</div>
<?php if ($list['rows'] === []): ?>
<div class="empty"><p>No trains match. <a href="/admin/trains.php">Show every train</a></p></div>
<?php else: ?>
<p class="muted"><?= $list['total'] ?> <?= $list['total'] === 1 ? 'train' : 'trains' ?></p>
<div class="table-box" tabindex="0" role="region" aria-label="Trains"><table class="table figures">
  <thead><tr><th>Number</th><th>Name</th><th>Route</th><th class="number">Km</th><th>Departs</th><th>Classes</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $row): ?>
    <tr><td><strong><?= $row['train_num'] ?></strong></td><td><?= e($row['train_name']) ?></td><td><?= e($row['origin']) ?> to <?= e($row['destination']) ?></td>
      <td class="number"><?= round($row['distance']) ?></td><td><?= $row['timed'] === null ? '<span class="muted">Not set</span>' : substr($row['depart_time'], 0, 5) ?></td><td><?= e($row['classes'] ?? 'None') ?></td>
      <td><span class="status <?= !$row['is_active'] ? 'status-bad' : ($row['timed'] === null ? 'status-waiting' : 'status-good') ?>"><?= !$row['is_active'] ? 'Switched off' : ($row['timed'] === null ? 'No timetable' : 'Running') ?></span></td>
      <td><a href="/admin/train.php?id=<?= $row['id'] ?>">Edit<span class="visually-hidden"> <?= e($row['train_name']) ?></span></a> &nbsp; <a href="/admin/timetable.php?train=<?= $row['id'] ?>">Timetable<span class="visually-hidden"> of <?= e($row['train_name']) ?></span></a></td></tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
pager($list, $filters);
admin_end();
