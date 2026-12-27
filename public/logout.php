<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';

$user = current_user();
if (form_submitted() && $user !== null) {
    if ($user['is_demo']) {
        db_query('DELETE FROM users WHERE id = ? AND is_demo = TRUE', [$user['id']]);
    }
    end_session();
    flash($user['is_demo'] ? 'Demo ended. The visitor account was deleted.' : 'You are logged out.');
}
redirect('/');
