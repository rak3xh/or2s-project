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
    $links = $user === null
        ? ['/' => 'Home', '/login.php' => 'Log in', '/register.php' => 'Create account']
        : ['/' => 'Home', '/account.php' => $user['name']];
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

/** Rows for the result of direct_trains(). */
function journey_list(array $trains): void
{
    ?>
  <ul class="journeys">
  <?php foreach ($trains as $train): ?>
    <li class="journey">
      <div><h4><?= e($train['name']) ?></h4><span class="muted figures"><?= $train['number'] ?></span></div>
      <div class="journey-times figures">
        <time datetime="<?= $train['departs']->format('Y-m-d\TH:i') ?>"><?= $train['departs']->format('H:i') ?></time>
        <span class="track"><?= duration_text($train['minutes']) ?></span>
        <time datetime="<?= $train['arrives']->format('Y-m-d\TH:i') ?>"><?= $train['arrives']->format('H:i') ?></time>
      </div>
      <ul class="classes figures">
      <?php foreach ($train['classes'] as $class): ?>
        <li class="class-option<?= $class['free'] === 0 ? ' is-full' : '' ?>">
          <strong><abbr title="<?= e($class['name']) ?>"><?= e($class['code']) ?></abbr> <span>₹<?= number_format($class['fare']) ?></span></strong>
          <span><?= $class['free'] === 0 ? 'Sold out' : $class['free'] . ' seats left' ?></span>
        </li>
      <?php endforeach ?>
      </ul>
    </li>
  <?php endforeach ?>
  </ul>
    <?php
}
