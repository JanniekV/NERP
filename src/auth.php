<?php
/**
 * Session, login and logout.
 */

declare(strict_types=1);

function start_secure_session(): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('stocklog_session');
    session_set_cookie_params([
        'lifetime' => 0,         // until the browser closes
        'path'     => '/',
        'secure'   => $https,    // only over HTTPS when the site uses HTTPS
        'httponly' => true,      // JavaScript cannot read the cookie
        'samesite' => 'Lax',
    ]);
    session_start();

    // Log out after a period without activity.
    $timeout = (int) config('session_timeout_minutes', 30) * 60;
    if (isset($_SESSION['user_id'], $_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $timeout) {
        logout_user();
        flash('info', 'You have been logged out', 'You were inactive for more than ' . intdiv($timeout, 60) . ' minutes.');
    }
    $_SESSION['last_activity'] = time();
}

/**
 * The logged-in user (with rank name and level), or null.
 * Read fresh from the database on every request, so a rank change or
 * deactivation takes effect immediately.
 */
function current_user(): ?array
{
    static $user = false;

    if ($user !== false) {
        return $user;
    }

    $user = null;
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT u.id, u.ingame_name, u.is_active, u.created_at,
                r.id AS rank_id, r.name AS rank_name, r.level AS rank_level
         FROM users u
         JOIN ranks r ON r.id = u.rank_id
         WHERE u.id = ?'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row || !(int) $row['is_active']) {
        logout_user();
        return null;
    }

    $user = $row;
    return $user;
}

/**
 * Check the name and password. Returns true and logs in on success.
 */
function attempt_login(string $ingameName, string $password): bool
{
    $stmt = db()->prepare('SELECT id, password_hash, is_active FROM users WHERE ingame_name = ?');
    $stmt->execute([$ingameName]);
    $row = $stmt->fetch();

    // Check a dummy hash when the name does not exist, so a wrong name
    // takes as long as a wrong password and names cannot be guessed by timing.
    $hash = $row['password_hash'] ?? '$2y$10$kGyy9wD8.fruutKlDjpUVe4QMfWjlAAl1qRj9ShUGr2OHQMxXv7SK';
    $valid = password_verify($password, $hash);

    if (!$row || !$valid || !(int) $row['is_active']) {
        return false;
    }

    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $update = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $update->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }

    // New session id after login, against session fixation.
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf_token']);

    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Send visitors who are not logged in to the login page.
 */
function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        redirect('login.php');
    }

    return $user;
}
