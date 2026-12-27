<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

const DEMO_NOTICE = 'Fictional demonstration data. No real trains, tickets or payments.';

/** Address of a file in public/assets, with a version that changes when the file does. */
function asset(string $path): string
{
    $file = __DIR__ . '/../public/assets/' . $path;
    return '/assets/' . $path . '?v=' . substr(hash_file('sha256', $file), 0, 10);
}

function icon(string $name): string
{
    return '<svg class="icon" aria-hidden="true"><use href="' . asset('icons.svg') . '#' . e($name) . '"></use></svg>';
}

function page_start(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Or2S</title>
<meta name="theme-color" content="#7E2525">
<link rel="icon" href="<?= asset('favicon.svg') ?>" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/anek-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/or2s.css') ?>">
<script src="<?= asset('js/or2s.js') ?>" defer></script>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<p class="demo-notice"><?= e(DEMO_NOTICE) ?></p>
    <?php
}

function page_end(): void
{
    echo "</body>\n</html>\n";
}

/** Passenger header. $current is the path of the page being shown. */
function user_header(?array $user, string $current = ''): void
{
    $links = ['/' => 'Book', '/schedules.php' => 'Trains', '/tickets.php' => 'My tickets']
        + ($user === null ? ['/login.php' => 'Log in', '/register.php' => 'Create account'] : ['/account.php' => $user['name']]);
    echo '<header class="coach"><div class="wrap"><a class="brand" href="/">Or2S</a><nav class="coach-nav" aria-label="Main"><ul>';
    foreach ($links as $path => $label) {
        echo '<li><a href="' . e($path) . '"' . ($path === $current ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
    }
    echo '</ul></nav>';
    if ($user !== null) {
        echo '<form method="post" action="/logout.php">' . csrf_field()
            . '<button class="button button-light">' . ($user['is_demo'] ? 'End demo' : 'Log out') . '</button></form>';
    }
    echo '</div></header>';
    if ($user !== null && $user['is_demo']) {
        echo '<p class="visitor-notice"><strong>You are exploring as ' . e($user['name']) . ', a fictional visitor.</strong> '
            . 'No other visitor can open this account. It is deleted when you end the demo, or on '
            . (new DateTimeImmutable($user['demo_expires_at']))->format('j F \a\t H:i') . '.</p>';
    }
}

function admin_start(array $admin, string $title, string $current): void
{
    page_start($title . ' (admin)');
    echo '<div class="admin admin-page"><nav class="admin-nav" aria-label="Admin"><a class="brand" href="/admin/">Or2S <small>Admin</small></a><ul>';
    foreach (['/admin/' => 'Dashboard', '/admin/users.php' => 'Users', '/admin/account.php' => 'Your account'] as $path => $label) {
        echo '<li><a href="' . $path . '"' . ($path === $current ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    }
    echo '</ul></nav><div class="admin-side"><header class="admin-top"><span>' . e($admin['name']) . '</span>'
        . '<form method="post" action="/admin/logout.php">' . csrf_field() . '<button class="button">Log out</button></form></header>'
        . '<main id="main" class="admin-main"><h1>' . e($title) . '</h1>';
    if ($admin['role'] !== 'full') {
        message('info', 'View-only demonstration. You can look at everything, but changes are switched off and real people\'s details are hidden.');
    }
}

function admin_end(): void
{
    echo '</main></div></div>';
    page_end();
}

/** Shows one message. $kind is good, bad or info. */
function message(string $kind, ?string $text): void
{
    if ($text !== null && $text !== '') {
        $icon = ['good' => 'check', 'bad' => 'alert', 'info' => 'info'][$kind];
        echo '<p class="message message-' . $kind . '" role="' . ($kind === 'bad' ? 'alert' : 'status') . '">' . icon($icon) . '<span>' . e($text) . '</span></p>';
    }
}

/** A labelled input with its hint or error. $attributes are fixed names chosen by the page. */
function field(string $name, string $label, array $attributes = [], ?string $error = null, ?string $hint = null): void
{
    $note = $error ?? $hint;
    $html = '<div class="field"><label for="' . $name . '">' . e($label) . '</label><input id="' . $name . '" name="' . $name . '" required';
    foreach ($attributes as $key => $value) {
        $html .= ' ' . $key . '="' . e($value) . '"';
    }
    $html .= ($error !== null ? ' aria-invalid="true"' : '') . ($note !== null ? ' aria-describedby="' . $name . '-note"' : '') . '>';
    if ($note !== null) {
        $html .= '<span class="' . ($error !== null ? 'field-error' : 'field-hint') . '" id="' . $name . '-note">' . e($note) . '</span>';
    }
    echo $html . '</div>';
}

/** Station nameboard shown beside forms on wide screens. */
function form_aside(string $station, string $detail): void
{
    echo '<div class="form-aside" aria-hidden="true"><div class="nameboard"><span class="nameboard-name">' . e($station)
        . '</span><span class="nameboard-code">' . e($detail) . '</span></div></div>';
}

/**
 * Rows for the result of direct_trains(). With a quota, each class links to booking.
 */
function journey_list(array $trains, ?int $quota = null): void
{
    echo '<ul class="journeys">';
    foreach ($trains as $train) {
        echo '<li class="journey"><div><h3>' . e($train['name']) . '</h3><span class="muted figures">' . $train['number'] . '</span></div>';
        journey_times($train['departs'], $train['arrives']);
        class_options($train, $quota);
        echo '</li>';
    }
    echo '</ul>';
}

function journey_times(DateTimeImmutable $departs, DateTimeImmutable $arrives, string $from = '', string $to = ''): void
{
    $days = (int) $departs->setTime(0, 0)->diff($arrives->setTime(0, 0))->format('%a');
    echo '<div class="journey-times figures"><div><time datetime="' . $departs->format('Y-m-d\TH:i') . '">' . $departs->format('H:i') . '</time>'
        . ($from !== '' ? '<span class="place">' . e($from) . '</span>' : '') . '</div>'
        . '<span class="track">' . duration_text(minutes_between($departs, $arrives)) . '</span>'
        . '<div><time datetime="' . $arrives->format('Y-m-d\TH:i') . '">' . $arrives->format('H:i') . '</time>'
        . ($days > 0 ? '<span class="next-day">' . $arrives->format('D j M') . '</span>' : '')
        . ($to !== '' ? '<span class="place">' . e($to) . '</span>' : '') . '</div></div>';
}

/** Fare and free seats for each class of one train. */
function class_options(array $train, ?int $quota): void
{
    echo '<ul class="classes figures">';
    foreach ($train['classes'] as $class) {
        $full = $class['free'] === 0;
        $text = '<strong><span>' . e($class['code']) . '</span> <span>' . rupees($class['fare']) . '</span></strong><span class="class-name">'
            . e(class_title($class['code'])) . '</span><span class="class-free">'
            . ($full ? 'Sold out' : $class['free'] . ($class['free'] === 1 ? ' seat left' : ' seats left')) . '</span>';
        $link = '/book.php?' . http_build_query(['train' => $train['id'], 'date' => $train['date'], 'class' => $class['code'], 'quota' => $quota]);
        echo '<li>' . ($quota === null || $full
            ? '<span class="class-option' . ($full ? ' is-full' : '') . '">' . $text . '</span>'
            : '<a class="class-option" href="' . e($link) . '"><span class="visually-hidden">Book ' . e($train['name']) . '</span>' . $text . '</a>') . '</li>';
    }
    echo '</ul>';
}

/** The five booking steps, with the current one marked. */
function booking_steps(int $current): void
{
    echo '<ol class="steps" aria-label="Booking steps">';
    foreach (['Train', 'Passengers', 'Seats', 'Payment', 'Ticket'] as $i => $step) {
        echo '<li' . ($i < $current ? ' class="is-done"' : ($i === $current ? ' aria-current="step"' : '')) . '>' . $step . '</li>';
    }
    echo '</ol>';
}

/** What is being booked, kept in view during every step. */
function trip_summary(array $train, array $class, string $quota, int $passengers, array $seats = []): void
{
    echo '<aside class="trip" aria-label="Your journey"><h2>' . e($train['origin_name']) . ' to ' . e($train['destination_name']) . '</h2>'
        . '<p>' . $train['departs']->format('l j F Y') . '</p>';
    journey_times($train['departs'], $train['arrives']);
    echo '<dl class="trip-facts figures"><div><dt>Train</dt><dd>' . $train['number'] . ' ' . e($train['name']) . '</dd></div>'
        . '<div><dt>Class</dt><dd>' . e(class_title($class['code'])) . '</dd></div><div><dt>Quota</dt><dd>' . e($quota) . '</dd></div>';
    if ($seats !== []) {
        echo '<div><dt>Seats</dt><dd>' . e(implode(', ', $seats)) . '</dd></div>';
    }
    echo '<div><dt>Fare each</dt><dd>' . rupees($class['fare']) . '</dd></div>'
        . '<div class="trip-total"><dt>Total for ' . $passengers . '</dt><dd>' . rupees($class['fare'] * $passengers) . '</dd></div></dl>'
        . '<p class="muted">' . $train['distance'] . ' km at ₹' . number_format($class['per_km'], 2) . ' a km'
        . ($class['fare'] === $class['minimum'] ? ', with a minimum of ' . rupees($class['minimum']) : '') . '. Demonstration fare.</p></aside>';
}

/** Journey search, used on the home page and above results. */
function search_form(array $values, array $problems = []): void
{
    $today = new DateTimeImmutable('today');
    $note = fn (string $name) => isset($problems[$name]) ? '<span class="field-error" id="' . $name . '-note">' . e($problems[$name]) . '</span>' : '';
    $wrong = fn (string $name) => isset($problems[$name]) ? ' aria-invalid="true" aria-describedby="' . $name . '-note"' : '';
    ?>
    <form class="journey-search" action="/search.php" data-loading="Searching">
      <div class="field"><label for="from">From</label><input id="from" name="from" list="stations" required autocomplete="off" placeholder="Station name or code" value="<?= e($values['from']) ?>"<?= $wrong('from') ?>><?= $note('from') ?></div>
      <button class="button button-square" type="button" data-swap hidden aria-label="Swap stations"><?= icon('swap') ?></button>
      <div class="field"><label for="to">To</label><input id="to" name="to" list="stations" required autocomplete="off" placeholder="Station name or code" value="<?= e($values['to']) ?>"<?= $wrong('to') ?>><?= $note('to') ?></div>
      <div class="field"><label for="date">Date</label><input id="date" name="date" type="date" required min="<?= $today->format('Y-m-d') ?>" max="<?= $today->modify('+' . BOOKING_DAYS_AHEAD . ' days')->format('Y-m-d') ?>" value="<?= e($values['date']) ?>"<?= $wrong('date') ?>><?= $note('date') ?></div>
      <div class="field"><label for="class">Class</label><select id="class" name="class"><option value="">Any class</option>
        <?php foreach (train_classes() as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $values['class'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
      </select></div>
      <div class="field"><label for="quota">Quota</label><select id="quota" name="quota"<?= $wrong('quota') ?>>
        <?php foreach (quotas() as $id => $name): ?><option value="<?= $id ?>"<?= $id === $values['quota'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
      </select><?= $note('quota') ?></div>
      <button class="button button-main">Find trains</button>
      <datalist id="stations"><?php foreach (array_keys(served_stations()) as $code): ?><option value="<?= e(station_label($code)) ?>"></option><?php endforeach ?></datalist>
    </form>
    <?php
}
