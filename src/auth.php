<?php
/**
 * Session, login and logout.
 *
 * You stay logged in until you log out yourself or your account is deactivated:
 * - the session has no inactivity timeout;
 * - on login the browser also gets a long-lived "remember" cookie (see user_login_tokens).
 *   When the session is gone (browser closed, server cleaned it up), that cookie logs you
 *   back in without a password, as long as the account is still active.
 */

declare(strict_types=1);

const REMEMBER_COOKIE = 'stocklog_remember';
const REMEMBER_DAYS   = 365;   // the cookie is renewed every time it is used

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
    ini_set('session.gc_maxlifetime', (string) (7 * 24 * 3600)); // keep session files a week where the host allows it
    session_start();

    if (!isset($_SESSION['user_id'])) {
        login_from_remember_cookie();
    }
}

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function set_remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Give this browser a remember token (after a successful login).
 */
function issue_remember_token(int $userId): void
{
    $selector = bin2hex(random_bytes(12));   // 24 characters, used to find the row
    $validator = bin2hex(random_bytes(32));  // the secret part, only its hash is stored

    db()->prepare('INSERT INTO user_login_tokens (user_id, selector, token_hash) VALUES (?, ?, ?)')
        ->execute([$userId, $selector, hash('sha256', $validator)]);

    set_remember_cookie($selector . ':' . $validator, time() + REMEMBER_DAYS * 86400);
    $_SESSION['remember_selector'] = $selector;
}

/**
 * Log in with the remember cookie, when there is a valid one for an active account.
 */
function login_from_remember_cookie(): void
{
    $cookie = (string) ($_COOKIE[REMEMBER_COOKIE] ?? '');
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        return;
    }
    [, $selector, $validator] = $m;

    $stmt = db()->prepare(
        'SELECT t.id, t.user_id, t.token_hash, u.is_active
         FROM user_login_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.selector = ?'
    );
    $stmt->execute([$selector]);
    $row = $stmt->fetch();

    if (!$row || !hash_equals($row['token_hash'], hash('sha256', $validator)) || !(int) $row['is_active']) {
        if ($row && !(int) $row['is_active']) {
            db()->prepare('DELETE FROM user_login_tokens WHERE user_id = ?')->execute([$row['user_id']]);
        }
        set_remember_cookie('', time() - 3600);
        return;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['user_id'];
    $_SESSION['remember_selector'] = $selector;
    db()->prepare('UPDATE user_login_tokens SET last_used_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$row['id']]);
    set_remember_cookie($cookie, time() + REMEMBER_DAYS * 86400);
}

/**
 * Remove every remember token of a user (deactivation), so no browser can log back in.
 */
function forget_all_logins(int $userId): void
{
    db()->prepare('DELETE FROM user_login_tokens WHERE user_id = ?')->execute([$userId]);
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
        if ($row) {
            forget_all_logins((int) $row['id']);
        }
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
    unset($_SESSION['csrf_token']);
    issue_remember_token((int) $row['id']);

    return true;
}

/**
 * Log out this browser: remove its remember token and cookie, and empty the session.
 * Other browsers where the same person is logged in stay logged in.
 */
function logout_user(): void
{
    if (!empty($_SESSION['remember_selector'])) {
        db()->prepare('DELETE FROM user_login_tokens WHERE selector = ?')->execute([$_SESSION['remember_selector']]);
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        set_remember_cookie('', time() - 3600);
    }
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
