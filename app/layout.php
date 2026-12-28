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

/** The original Or2S logo, in white for the maroon bars. */
function logo(): string
{
    return '<img src="' . asset('images/or2s-white.png') . '" width="150" height="31" alt="Or2S">';
}

function page_start(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="<?= language() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | Or2S</title>
<meta name="theme-color" content="#7E2525">
<link rel="icon" href="<?= asset('favicon.png') ?>" type="image/png">
<link rel="preload" href="/assets/fonts/anek-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/or2s.css') ?>">
<script src="<?= asset('js/or2s.js') ?>" defer></script>
</head>
<body<?= language() === 'en' ? '' : ' data-texts="' . e(json_encode(array_intersect_key(dictionary(language()), array_flip(SCRIPT_TEXTS)), JSON_UNESCAPED_UNICODE)) . '"' ?>>
<a class="skip-link" href="#main"><?= t('Skip to content') ?></a>
<p class="demo-notice"><?= e(t(DEMO_NOTICE)) ?></p>
    <?php
}

function page_end(): void
{
    if (user_header_shown()) {
        user_footer();
    }
    echo "</body>\n</html>\n";
}

function user_header_shown(bool $now = false): bool
{
    static $shown = false;
    return $shown = $shown || $now;
}

/** Closes every passenger page: the other pages and the choice of language. */
function user_footer(): void
{
    echo '<footer class="site-foot"><div class="wrap"><nav aria-label="' . t('More pages') . '"><ul>';
    foreach (['/about.php' => t('About this project'), '/contact.php' => t('Contact'), '/schedules.php' => t('Train schedules'), '/admin/login.php' => t('Admin portal')] as $path => $label) {
        echo '<li><a href="' . $path . '">' . $label . '</a></li>';
    }
    echo '</ul></nav><p>' . t('A portfolio project. It is not connected to Indian Railways or any real booking service.') . '</p></div></footer>';
}

function language_choice(): void
{
    $here = $_SERVER['REQUEST_METHOD'] === 'GET' || !str_contains($_SERVER['REQUEST_URI'], '/demo.php') ? $_SERVER['REQUEST_URI'] : '/';
    echo '<nav class="languages" aria-label="' . t('Language') . '">';
    foreach (LANGUAGES as $code => $name) {
        echo '<a lang="' . $code . '" hreflang="' . $code . '" href="/language.php?' . e(http_build_query(['lang' => $code, 'back' => $here])) . '"' . ($code === language() ? ' aria-current="true"' : '') . '>' . $name . '</a>';
    }
    echo '</nav>';
}

/** Passenger header. $current is the path of the page being shown. */
function user_header(?array $user, string $current = ''): void
{
    user_header_shown(true);
    $links = ['/' => t('Book'), '/schedules.php' => t('Trains'), '/tickets.php' => t('My tickets')]
        + ($user === null ? ['/login.php' => t('Log in'), '/register.php' => t('Create account')] : ['/account.php' => $user['name']]);
    echo '<header class="coach"><div class="wrap"><a class="brand" href="/">' . logo() . '</a><nav class="coach-nav" aria-label="' . t('Main') . '"><ul>';
    foreach ($links as $path => $label) {
        echo '<li><a href="' . e($path) . '"' . ($path === $current ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
    }
    echo '</ul></nav>';
    if ($user !== null) {
        echo '<form method="post" action="/logout.php">' . csrf_field()
            . '<button class="button button-light">' . ($user['is_demo'] ? t('End demo') : t('Log out')) . '</button></form>';
    }
    language_choice();
    echo '</div></header>';
    if ($user !== null && $user['is_demo']) {
        echo '<p class="visitor-notice"><strong>' . e(t('You are exploring as %s, a fictional visitor.', $user['name'])) . '</strong> '
            . t('No other visitor can open this account. It is deleted when you end the demo, or on %s.', date_text(new DateTimeImmutable($user['demo_expires_at']), 'j F, H:i')) . '</p>';
    }
}

function admin_start(array $admin, string $title, string $current): void
{
    page_start($title . ' (admin)');
    echo '<div class="admin admin-page"><nav class="admin-nav" aria-label="Admin"><a class="brand" href="/admin/">' . logo() . ' <small>Admin</small></a><ul>';
    foreach (['/admin/' => 'Dashboard', '/admin/bookings.php' => 'Bookings', '/admin/trains.php' => t('Trains'), '/admin/timetable.php' => 'Timetable',
        '/admin/fares.php' => 'Fares', '/admin/stations.php' => 'Stations', '/admin/users.php' => 'Users', '/admin/messages.php' => 'Messages',
        '/admin/activity.php' => 'Activity', '/admin/account.php' => t('Your account')] as $path => $label) {
        echo '<li><a href="' . $path . '"' . ($path === $current ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    }
    echo '</ul></nav><div class="admin-side"><header class="admin-top"><span>' . e($admin['name']) . '</span>'
        . '<form method="post" action="/admin/logout.php">' . csrf_field() . '<button class="button">' . t('Log out') . '</button></form></header>'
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

/** Links to the other pages of a list, keeping its filters. */
function pager(array $list, array $filters): void
{
    if ($list['pages'] < 2) {
        return;
    }
    $link = fn (int $page, string $text) => '<a class="button" href="?' . e(http_build_query(array_filter($filters, fn ($v) => $v !== '') + ['page' => $page])) . '">' . $text . '</a>';
    echo '<nav class="spec-row" aria-label="Pages">' . ($list['page'] > 1 ? $link($list['page'] - 1, 'Previous') : '')
        . '<span>Page ' . $list['page'] . ' of ' . $list['pages'] . '</span>' . ($list['page'] < $list['pages'] ? $link($list['page'] + 1, 'Next') : '') . '</nav>';
}

/** A labelled list of choices. */
function select_field(string $name, string $label, array $options, string|int $value, ?string $error = null): void
{
    echo '<div class="field"><label for="' . $name . '">' . e($label) . '</label><select id="' . $name . '" name="' . $name . '"'
        . ($error !== null ? ' aria-invalid="true" aria-describedby="' . $name . '-note"' : '') . '>';
    foreach ($options as $key => $text) {
        echo '<option value="' . e((string) $key) . '"' . ((string) $key === (string) $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select>' . ($error !== null ? '<span class="field-error" id="' . $name . '-note">' . e($error) . '</span>' : '') . '</div>';
}

function booking_status(string $status, bool $past): void
{
    [$kind, $text] = $status === 'cancelled' ? ['bad', t('Cancelled')] : ($past ? ['waiting', t('Completed')] : ['good', t('Confirmed')]);
    echo '<span class="status status-' . $kind . '">' . $text . '</span>';
}

/** One bar for each day, with a table for people who cannot use the picture. */
function day_chart(array $days): void
{
    $most = max($days);
    $step = max(1, (int) ceil($most / 4));
    $top = $step * (int) ceil($most / $step);
    $width = 720 / count($days);
    $svg = '';
    for ($line = 0; $line <= $top; $line += $step) {
        $y = 170 - 160 * $line / $top;
        $svg .= '<line class="grid" x1="36" x2="756" y1="' . $y . '" y2="' . $y . '"/><text x="28" y="' . ($y + 4) . '" text-anchor="end">' . $line . '</text>';
    }
    $rows = '';
    foreach (array_keys($days) as $i => $day) {
        $x = 36 + $i * $width;
        $date = date('j M', strtotime($day));
        $height = 160 * $days[$day] / $top;
        $r = min(4, $height);
        $wide = $width - 4;
        $svg .= '<g><title>' . $date . ': ' . $days[$day] . '</title><rect class="hit" x="' . $x . '" y="10" width="' . $width . '" height="160"/>'
            . ($height > 0 ? '<path class="bar" d="M' . ($x + 2) . ' 170v-' . ($height - $r) . "q0-$r $r-{$r}h" . ($wide - 2 * $r) . "q$r 0 $r {$r}v" . ($height - $r) . 'z"/>' : '') . '</g>'
            . ($i % 7 === count($days) % 7 - 1 || $i === count($days) - 1 ? '<text x="' . ($x + $width / 2) . '" y="190" text-anchor="middle">' . $date . '</text>' : '');
        $rows .= $days[$day] > 0 ? "<tr><td>$date</td><td>{$days[$day]}</td></tr>" : '';
    }
    echo '<div class="chart-box" tabindex="0" role="region" aria-label="Chart of tickets booked each day"><svg class="chart figures" viewBox="0 0 764 198" role="img" aria-label="Tickets booked on each of the last ' . count($days) . ' days, ' . array_sum($days) . ' in total">' . $svg . '</svg></div>'
        . '<details><summary>Show as a table</summary><table class="table figures"><thead><tr><th>Day</th><th>Tickets</th></tr></thead><tbody>' . $rows . '</tbody></table></details>';
}

/** Labelled horizontal bars. Every value is also written out. */
function bar_list(array $rows, ?float $full = null): void
{
    $full ??= max(array_column($rows, 'value'));
    echo '<ul class="bar-list figures">';
    foreach ($rows as $row) {
        echo '<li><span>' . e($row['label']) . '</span><span>' . e($row['text']) . '</span><svg width="100%" height="8" aria-hidden="true"><rect class="rail" width="100%" height="8" rx="4"/><rect class="bar" width="'
            . round(max(1, 100 * $row['value'] / $full), 1) . '%" height="8" rx="4"/></svg></li>';
    }
    echo '</ul>';
}

/** "Every day", or the days in a train's runs_on list. */
function days_text(string $days): string
{
    return substr_count($days, ',') === 6 ? t('Every day') : implode(', ', array_map(fn ($day) => t($day), explode(',', $days)));
}

/** Every station a train calls at, in order. Needs the result of train_details(). */
function train_route(array $train): void
{
    $start = strtotime('2000-01-01 ' . $train['depart_time']);
    $end = strtotime('2000-01-01 ' . $train['arrive_time']) + 86400 * $train['arrive_day'];
    $rows = [[$train['origin_name'], $train['origin'], null, $start, 0]];
    foreach ($train['stops'] as $stop) {
        $at = $start + 60 * $stop['arrives_after'];
        $rows[] = [$stop['name'], $stop['code'], $at, $at + 60 * $stop['halt_minutes'], $stop['distance_km']];
    }
    $rows[] = [$train['destination_name'], $train['destination'], $end, null, round($train['distance'])];
    echo '<div class="table-box" tabindex="0" role="region" aria-label="' . t('Route') . '"><table class="table figures"><thead><tr><th>' . t('Station') . '</th><th>' . t('Arrives') . '</th><th>' . t('Departs') . '</th><th class="number">' . t('Km') . '</th></tr></thead><tbody>';
    foreach ($rows as [$name, $code, $in, $out, $km]) {
        echo '<tr><td><strong>' . e($name) . '</strong> <span class="muted">' . e($code) . '</span></td><td>' . ($in === null ? '' : date('H:i', $in)) . '</td><td>' . ($out === null ? '' : date('H:i', $out)) . '</td><td class="number">' . $km . '</td></tr>';
    }
    echo '</tbody></table></div>';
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
        echo '<li class="journey"><div><h3>' . e($train['name']) . '</h3><a class="muted figures" href="/train.php?number=' . $train['number'] . '">' . $train['number'] . ', ' . t('route') . '</a></div>';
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
        . ($days > 0 ? '<span class="next-day">' . date_text($arrives, 'D j M') . '</span>' : '')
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
            . ($full ? t('Sold out') : t($class['free'] === 1 ? '%d seat left' : '%d seats left', $class['free'])) . '</span>';
        $link = '/book.php?' . http_build_query(['train' => $train['id'], 'date' => $train['date'], 'class' => $class['code'], 'quota' => $quota]);
        echo '<li>' . ($quota === null || $full
            ? '<span class="class-option' . ($full ? ' is-full' : '') . '">' . $text . '</span>'
            : '<a class="class-option" href="' . e($link) . '"><span class="visually-hidden">' . e(t('Book %s', $train['name'])) . '</span>' . $text . '</a>') . '</li>';
    }
    echo '</ul>';
}

/** The five booking steps, with the current one marked. */
function booking_steps(int $current): void
{
    echo '<ol class="steps" aria-label="' . t('Booking steps') . '">';
    foreach ([t('Train'), t('Passengers'), t('Seats'), t('Payment'), t('Ticket')] as $i => $step) {
        echo '<li' . ($i < $current ? ' class="is-done"' : ($i === $current ? ' aria-current="step"' : '')) . '>' . $step . '</li>';
    }
    echo '</ol>';
}

/** What is being booked, kept in view during every step. */
function trip_summary(array $train, array $class, string $quota, int $passengers, array $seats = []): void
{
    echo '<aside class="trip" aria-label="' . t('Your journey') . '"><h2>' . e(t('%1$s to %2$s', $train['origin_name'], $train['destination_name'])) . '</h2>'
        . '<p>' . date_text($train['departs'], 'l j F Y') . '</p>';
    journey_times($train['departs'], $train['arrives']);
    echo '<dl class="trip-facts figures"><div><dt>' . t('Train') . '</dt><dd>' . $train['number'] . ' ' . e($train['name']) . '</dd></div>'
        . '<div><dt>' . t('Class') . '</dt><dd>' . e(class_title($class['code'])) . '</dd></div><div><dt>' . t('Quota') . '</dt><dd>' . e($quota) . '</dd></div>';
    if ($seats !== []) {
        echo '<div><dt>' . t('Seats') . '</dt><dd>' . e(implode(', ', $seats)) . '</dd></div>';
    }
    echo '<div><dt>' . t('Fare each') . '</dt><dd>' . rupees($class['fare']) . '</dd></div>'
        . '<div class="trip-total"><dt>' . t('Total for %d', $passengers) . '</dt><dd>' . rupees($class['fare'] * $passengers) . '</dd></div></dl>'
        . '<p class="muted">' . t('%1$d km at ₹%2$s a km.', $train['distance'], number_format($class['per_km'], 2))
        . ($class['fare'] === $class['minimum'] ? ' ' . t('The minimum fare is %s.', rupees($class['minimum'])) : '') . ' ' . t('Demonstration fare.') . '</p></aside>';
}

/** Journey search, used on the home page and above results. */
function search_form(array $values, array $problems = []): void
{
    $today = new DateTimeImmutable('today');
    $note = fn (string $name) => isset($problems[$name]) ? '<span class="field-error" id="' . $name . '-note">' . e($problems[$name]) . '</span>' : '';
    $wrong = fn (string $name) => isset($problems[$name]) ? ' aria-invalid="true" aria-describedby="' . $name . '-note"' : '';
    ?>
    <form class="journey-search" action="/search.php" data-loading="<?= t('Searching') ?>">
      <div class="field"><label for="from"><?= t('From') ?></label><input id="from" name="from" list="stations" required autocomplete="off" placeholder="<?= t('Station name or code') ?>" value="<?= e($values['from']) ?>"<?= $wrong('from') ?>><?= $note('from') ?></div>
      <button class="button button-square" type="button" data-swap hidden aria-label="<?= t('Swap stations') ?>"><?= icon('swap') ?></button>
      <div class="field"><label for="to"><?= t('To') ?></label><input id="to" name="to" list="stations" required autocomplete="off" placeholder="<?= t('Station name or code') ?>" value="<?= e($values['to']) ?>"<?= $wrong('to') ?>><?= $note('to') ?></div>
      <div class="field"><label for="date"><?= t('Date') ?></label><input id="date" name="date" type="date" required min="<?= $today->format('Y-m-d') ?>" max="<?= $today->modify('+' . BOOKING_DAYS_AHEAD . ' days')->format('Y-m-d') ?>" value="<?= e($values['date']) ?>"<?= $wrong('date') ?>><?= $note('date') ?></div>
      <div class="field"><label for="class"><?= t('Class') ?></label><select id="class" name="class"><option value=""><?= t('Any class') ?></option>
        <?php foreach (train_classes() as $code => $name): ?><option value="<?= e($code) ?>"<?= $code === $values['class'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
      </select></div>
      <div class="field"><label for="quota"><?= t('Quota') ?></label><select id="quota" name="quota"<?= $wrong('quota') ?>>
        <?php foreach (quotas() as $id => $name): ?><option value="<?= $id ?>"<?= $id === $values['quota'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
      </select><?= $note('quota') ?></div>
      <button class="button button-main"><?= t('Find trains') ?></button>
      <div class="voice" data-voice hidden><button class="button" type="button"><?= icon('mic') ?><?= t('Speak your journey') ?></button>
        <output class="muted"><?= t('Say station names in English. Some browsers send speech to their own service.') ?></output></div>
      <datalist id="stations"><?php foreach (array_keys(served_stations()) as $code): ?><option value="<?= e(station_label($code)) ?>"></option><?php endforeach ?></datalist>
    </form>
    <?php
}
