<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$station = isset(served_stations()[asked('station')]) ? asked('station') : '';
$trains = db_query(
    "SELECT t.train_num, t.train_name, f.stop_code AS origin, f.stop_name AS origin_name, d.stop_code AS destination, d.stop_name AS destination_name,
            tt.depart_time, tt.arrive_time, tt.arrive_day, tt.runs_on
       FROM trains t JOIN timetable tt ON tt.train_id = t.id
       JOIN stops f ON f.stop_id = t.from_stop_id JOIN stops d ON d.stop_id = t.to_stop_id
      WHERE t.is_active AND (? = '' OR f.stop_code = ? OR d.stop_code = ?)
      ORDER BY f.stop_name, tt.depart_time",
    [$station, $station, $station]
)->fetch_all(MYSQLI_ASSOC);
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');

page_start('Train schedules');
user_header($user, '/schedules.php');
?>
<main id="main" class="wrap results-page">
  <div class="day-bar">
    <h1>Train schedules</h1>
    <form class="admin-search"><div class="field"><label for="station">Trains from or to</label><select id="station" name="station"><option value="">Every station</option>
      <?php foreach (served_stations() as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $station ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></div><button class="button">Show</button></form>
  </div>
  <p class="muted"><?= count($trains) ?> trains. All times are fictional.</p>
  <div class="table-box" tabindex="0" role="region" aria-label="Train schedules"><table class="table figures">
    <thead><tr><th>Departs</th><th>From</th><th>Arrives</th><th>To</th><th>Train</th><th>Runs on</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($trains as $train): ?>
      <tr><td><strong><?= substr($train['depart_time'], 0, 5) ?></strong></td><td><?= e($train['origin_name']) ?></td>
        <td><strong><?= substr($train['arrive_time'], 0, 5) ?></strong><?= $train['arrive_day'] > 0 ? ' <span class="muted">next day</span>' : '' ?></td><td><?= e($train['destination_name']) ?></td>
        <td><?= $train['train_num'] ?> <?= e($train['train_name']) ?></td>
        <td><?= substr_count($train['runs_on'], ',') === 6 ? 'Every day' : e(str_replace(',', ', ', $train['runs_on'])) ?></td>
        <td><a href="/search.php?<?= e(http_build_query(['from' => $train['origin'], 'to' => $train['destination'], 'date' => $tomorrow, 'quota' => 1])) ?>">Find seats<span class="visually-hidden"> on <?= e($train['train_name']) ?></span></a></td></tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
</main>
<?php
page_end();
