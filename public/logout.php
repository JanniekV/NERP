<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// Only log out through the form (POST + CSRF token), never through a plain link.
if (!is_post()) {
    redirect('dashboard.php');
}

verify_csrf();
logout_user();
flash('info', 'You have been logged out');
redirect('login.php');
