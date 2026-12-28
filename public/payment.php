<?php
declare(strict_types=1);

require __DIR__ . '/../app/bookings.php';
require __DIR__ . '/../app/layout.php';

$user = require_user();
$payment = payment_of($user['id'], asked('ref')) ?? stop_with(404, t('Payment not found'), t('None of your payments has this reference.'));
$problem = null;

if (form_submitted()) {
    try {
        if (posted('action') === 'pay' || posted('action') === 'decline') {
            $payment = finish_payment($user['id'], $payment['reference'], posted('method'), posted('action') === 'pay');
            redirect($payment['status'] === 'succeeded' ? '/ticket.php?ref=' . $payment['booking_reference'] : '/payment.php?ref=' . $payment['reference']);
        }
        if ($payment['status'] === 'failed' && $payment['order'] !== null) {
            if (posted('action') === 'retry') {
                redirect('/payment.php?ref=' . start_payment($user['id'], $payment['order']));
            }
            if (posted('action') === 'seats') {
                $draftId = bin2hex(random_bytes(8));
                $_SESSION['drafts'] = array_slice([$draftId => ['seats' => []] + $payment['order']] + ($_SESSION['drafts'] ?? []), 0, 5, true);
                redirect('/seats.php?draft=' . $draftId);
            }
        }
        redirect('/payment.php?ref=' . $payment['reference']);
    } catch (OrderProblem $error) {
        http_response_code(422);
        $problem = $error->getMessage();
    }
}
if (in_array($payment['status'], ['succeeded', 'refunded'], true)) {
    redirect('/ticket.php?ref=' . $payment['booking_reference']);
}

$order = $payment['order'];
$train = $class = null;
$seatNames = [];
if ($order !== null && ($date = read_date($order['date'])) !== null) {
    $train = trains_on([$order['train']], $date)[$order['train']] ?? null;
    $class = $train['classes'][$order['class']] ?? null;
    foreach ($class === null ? [] : seats_on($train['id'], $class['code'], $train['date']) as $seat) {
        if (in_array($seat['id'], $order['seats'], true)) {
            $seatNames[] = $seat['coach'] . '-' . $seat['number'];
        }
    }
}
$failed = $payment['status'] === 'failed' ? $payment['failure'] : ($payment['too_old'] || $class === null ? 'expired' : null);

page_start(t('Payment'));
user_header($user);
?>
<main id="main" class="wrap booking-page">
  <?php booking_steps(3) ?>
  <div class="booking-main">
  <?php if ($failed === null): ?>
    <h1><?= t('Pay %s', rupees((int) $payment['amount'])) ?></h1>
    <?php message('info', t('This payment is simulated. No money is taken and no card or bank details are asked for.')); message('bad', $problem) ?>
    <form method="post" class="stack" data-loading="<?= t('Processing') ?>">
      <?= csrf_field() ?>
      <fieldset class="methods"><legend><?= t('Pretend to pay with') ?></legend>
      <?php foreach (PAYMENT_METHODS as $value => $label): ?>
        <label class="method"><input type="radio" name="method" value="<?= $value ?>"<?= $value === 'simulated_upi' ? ' checked' : '' ?>><span><?= t($label) ?></span></label>
      <?php endforeach ?>
      </fieldset>
      <p><?= t('Choose how the payment should end. Your seats are booked only when it succeeds.') ?></p>
      <div class="spec-row">
        <button class="button button-main" name="action" value="pay"><?= t('Simulate a successful payment') ?></button>
        <button class="button" name="action" value="decline"><?= t('Simulate a failed payment') ?></button>
      </div>
    </form>
  <?php else: ?>
    <h1><?= t('Payment failed') ?></h1>
    <?php message('bad', $problem ?? [
        'declined' => t('The simulated payment was declined.'),
        'seat_taken' => t('Someone else booked one of these seats while you were paying.'),
        'changed' => t('The train, fare or seats changed while you were paying.'),
        'expired' => t('This payment took too long and has closed.'),
    ][$failed]) ?>
    <p><strong><?= t('Nothing was booked and no money was taken.') ?></strong></p>
    <form method="post" class="spec-row" data-loading="<?= t('One moment') ?>">
      <?= csrf_field() ?>
      <?php if ($failed === 'declined' && $class !== null): ?><button class="button button-main" name="action" value="retry"><?= t('Try the payment again') ?></button><?php endif ?>
      <?php if ($payment['status'] === 'failed' && $class !== null): ?><button class="button<?= $failed === 'declined' ? '' : ' button-main' ?>" name="action" value="seats"><?= t('Choose other seats') ?></button><?php endif ?>
      <a class="button" href="/"><?= t('New search') ?></a>
    </form>
  <?php endif ?>
    <dl class="facts payment-facts figures">
      <div><dt><?= t('Payment status') ?></dt><dd><span class="status <?= $failed === null ? 'status-waiting' : 'status-bad' ?>"><?= $failed === null ? t('Waiting for you') : t('Failed') ?></span></dd></div>
      <div><dt><?= t('Payment reference') ?></dt><dd><?= e(strtoupper($payment['reference'])) ?></dd></div>
    </dl>
  </div>
  <?php if ($class !== null): trip_summary($train, $class, quotas()[$order['quota']], count($order['passengers']), $seatNames); endif ?>
</main>
<?php
page_end();
