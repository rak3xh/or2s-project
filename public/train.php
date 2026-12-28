<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = current_user();
$id = db_query('SELECT id FROM trains WHERE train_num = ? AND is_active', [(int) asked('number')])->fetch_row()[0] ?? null;
$train = $id === null ? null : train_details($id);
if ($train === null || $train['depart_time'] === null) {
    stop_with(404, t('Train not found'), t('No running train has this number.'));
}
$names = array_intersect_key(train_classes(), array_flip($train['classes']));

page_start("{$train['train_num']} {$train['train_name']}");
user_header($user, '/schedules.php');
?>
<main id="main" class="wrap results-page">
  <h1><?= $train['train_num'] ?> <?= e($train['train_name']) ?></h1>
  <p><?= t('Runs') ?>: <?= e(days_text($train['runs_on'])) ?>. <?= t('Classes') ?>: <?= e(implode(', ', $names)) ?>.</p>
  <?php train_route($train) ?>
  <p class="muted"><?= t('Tickets cover the whole route. All times are fictional.') ?></p>
  <p class="spec-row"><a class="button button-main" href="/search.php?<?= e(http_build_query(['from' => $train['origin'], 'to' => $train['destination'], 'date' => date('Y-m-d', strtotime('tomorrow')), 'quota' => 1])) ?>"><?= t('Find seats') ?></a>
    <a class="button" href="/schedules.php"><?= t('All schedules') ?></a></p>
</main>
<?php
page_end();
