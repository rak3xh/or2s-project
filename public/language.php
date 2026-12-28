<?php
declare(strict_types=1);

require __DIR__ . '/../app/session.php';

if (isset(LANGUAGES[asked('lang')])) {
    setcookie('or2s_language', asked('lang'), ['expires' => time() + 31536000, 'path' => '/', 'secure' => is_production(), 'httponly' => true, 'samesite' => 'Lax']);
}
// Only an address on this site: one slash, then a page name.
$back = asked('back');
redirect(preg_match('~^/([a-z-]+\.php)?(\?[\w=&.%+-]*)?$~', $back) === 1 && !str_starts_with($back, '/language.php') ? $back : '/');
