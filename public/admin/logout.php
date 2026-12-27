<?php
declare(strict_types=1);

require __DIR__ . '/../../app/admin.php';

// Uses current_admin(), not require_admin(), so that view-only visitors can log out too.
if (current_admin() !== null && form_submitted()) {
    end_session();
    flash('You are logged out.');
}
redirect('/admin/login.php');
