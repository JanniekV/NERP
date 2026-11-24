<?php
/**
 * CSRF protection: every form that changes something sends a secret token
 * that only our own pages know.
 *
 * In a form:      <?= csrf_field() ?>
 * When handling:  verify_csrf();
 */

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        exit('This form has expired. Go back, reload the page and try again.');
    }
}
