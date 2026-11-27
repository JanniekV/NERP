<?php
/**
 * Small helper functions used everywhere.
 */

declare(strict_types=1);

/**
 * A problem the user can fix (wrong input, not allowed, not enough stock).
 * Pages catch it and show the message; other errors stay hidden.
 */
class ValidationError extends RuntimeException
{
}

/**
 * Read a value from config/config.php. Use dots for nested keys: config('db.host').
 */
function config(string $key, mixed $default = null): mixed
{
    static $config = null;

    if ($config === null) {
        $file = ROOT_PATH . '/config/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing config/config.php. Copy config/config.example.php and fill in your settings.');
        }
        $config = require $file;
    }

    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }

    return $value;
}

/**
 * Escape text for safe output in HTML. Use this for EVERY value you echo.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build a link to a file in public/, e.g. url('login.php') or url('css/tokens.css').
 */
function url(string $path = ''): string
{
    return rtrim((string) config('base_url', ''), '/') . '/' . ltrim($path, '/');
}

/**
 * URL of a CSS/JS file with its last change time attached (?v=...),
 * so browsers load the new version right after an update instead of an old cached one.
 */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/' . ltrim($path, '/');
    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Flash messages: shown once on the next page, then removed.
 * $type is one of: success, warning, danger, info.
 */
function flash(string $type, string $title, string $body = ''): void
{
    $_SESSION['flash'][] = ['type' => $type, 'title' => $title, 'body' => $body];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * Money as $1,284.50
 */
function money(float|string|null $amount): string
{
    return '$' . number_format((float) $amount, 2, '.', ',');
}

/**
 * A <time> tag for a UTC datetime from the database.
 * Without JavaScript it shows Eastern Time; js/time.js rewrites it to
 * "the viewer's local time · Eastern Time".
 */
function time_tag(?string $utcDatetime): string
{
    if ($utcDatetime === null || $utcDatetime === '') {
        return '';
    }

    $utc = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
    $reference = $utc->setTimezone(new DateTimeZone((string) config('reference_timezone', 'America/New_York')));
    $label = (string) config('reference_timezone_label', 'ET');

    return '<time class="js-time" datetime="' . e($utc->format('Y-m-d\TH:i:s\Z')) . '">'
        . e($reference->format('j M Y · H:i') . ' ' . $label)
        . '</time>';
}

/**
 * Render a view from src/views/ with the given variables.
 */
function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require ROOT_PATH . '/src/views/' . $name . '.php';
}
