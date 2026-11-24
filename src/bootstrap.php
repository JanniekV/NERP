<?php
/**
 * Loaded at the top of every page in public/.
 * Sets up configuration, error handling, the session and all helper functions.
 */

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('PUBLIC_PATH', ROOT_PATH . '/public');

require ROOT_PATH . '/src/helpers.php';
require ROOT_PATH . '/src/database.php';
require ROOT_PATH . '/src/csrf.php';
require ROOT_PATH . '/src/permissions.php';
require ROOT_PATH . '/src/auth.php';
require ROOT_PATH . '/src/navigation.php';
require ROOT_PATH . '/src/users.php';
require ROOT_PATH . '/src/stock.php';
require ROOT_PATH . '/src/sales.php';
require ROOT_PATH . '/src/cash.php';
require ROOT_PATH . '/src/crafting.php';
require ROOT_PATH . '/src/stocktakes.php';
require ROOT_PATH . '/src/log.php';

// Every date and time in PHP and in the database is UTC.
date_default_timezone_set('UTC');

$debug = (bool) config('debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');

set_exception_handler(function (Throwable $e) use ($debug): void {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if ($debug) {
        echo '<pre>' . e((string) $e) . '</pre>';
    } else {
        echo 'Something went wrong. Please try again later.';
    }
});

start_secure_session();
