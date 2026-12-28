<?php
declare(strict_types=1);

require __DIR__ . '/../../app/manage.php';
require __DIR__ . '/../../app/layout.php';

$admin = require_admin();
$filters = ['q' => asked('q'), 'division' => asked('division'), 'use' => asked('use')];
$like = text_match($filters['q']);
$used = '(SELECT COUNT(*) FROM trains t WHERE t.from_stop_id = s.stop_id OR t.to_stop_id = s.stop_id) + (SELECT COUNT(*) FROM train_stops ts WHERE ts.stop_id = s.stop_id)';
$list = page_of(
    "s.stop_id, s.stop_code, s.stop_name, v.div_name, $used AS trains",
    "stops s JOIN division v ON v.division_id = s.division_id WHERE (s.stop_name LIKE ? OR s.stop_code LIKE ?) AND (? = 0 OR s.division_id = ?)"
        . (['yes' => " AND $used > 0", 'no' => " AND $used = 0"][$filters['use']] ?? ''),
    's.stop_name', [$like, $like, (int) $filters['division'], (int) $filters['division']], (int) asked('page')
);

admin_start($admin, 'Stations', '/admin/stations.php');
message('good', take_flash());
?>
<div class="admin-bar">
  <form class="admin-filters" role="search" data-loading="Searching">
    <div class="field"><label for="q">Name or code</label><input id="q" name="q" type="search" value="<?= e($filters['q']) ?>"></div>
    <?php select_field('division', 'Division', ['' => 'All'] + divisions(), $filters['division']) ?>
    <?php select_field('use', 'Trains', ['' => 'All', 'yes' => 'With trains', 'no' => 'Without trains'], $filters['use']) ?>
    <button class="button">Search</button>
  </form>
  <a class="button button-main" href="/admin/station.php">Add a station</a>
</div>
<?php if ($list['rows'] === []): ?>
<div class="empty"><p>No stations match. <a href="/admin/stations.php">Show every station</a></p></div>
<?php else: ?>
<p class="muted"><?= $list['total'] ?> <?= $list['total'] === 1 ? 'station' : 'stations' ?></p>
<div class="table-box" tabindex="0" role="region" aria-label="Stations"><table class="table figures">
  <thead><tr><th>Code</th><th>Name</th><th>Division</th><th class="number">Trains</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $row): ?>
    <tr><td><strong><?= e($row['stop_code']) ?></strong></td><td><?= e($row['stop_name']) ?></td><td><?= e($row['div_name']) ?></td><td class="number"><?= $row['trains'] ?></td>
      <td><a href="/admin/station.php?id=<?= $row['stop_id'] ?>">Edit<span class="visually-hidden"> <?= e($row['stop_name']) ?></span></a></td></tr>
  <?php endforeach ?>
  </tbody>
</table></div>
<?php endif;
pager($list, $filters);
admin_end();
