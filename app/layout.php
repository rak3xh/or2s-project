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
