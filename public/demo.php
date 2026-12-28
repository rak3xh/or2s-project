<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';

$user = current_user();
if (!form_submitted()) {
    redirect('/');
}
if ($user !== null) {
    redirect('/account.php');
}
if (too_many_attempts('demo-address', visitor_address(), 10, 60)) {
    stop_with(429, t('Too many demos'), t('Several demos were started from your connection. Try again in an hour, or create an account.'));
}
$visitor = create_demo_visitor()
    ?? stop_with(503, t('The demo is full'), t('All visitor accounts are in use. Try again later, or create an account.'));
sign_in_user($visitor);
redirect(landing_page());
