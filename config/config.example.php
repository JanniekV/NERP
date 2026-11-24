<?php
/**
 * Copy this file to config/config.php and fill in your own values.
 * config/config.php is ignored by Git, so passwords never end up on GitHub.
 */

return [
    // Show PHP errors in the browser. true locally, false on real hosting.
    'debug' => true,

    // Leave empty when the web server's document root is the public/ folder.
    // Use e.g. '/stocklog' if the site lives in a sub folder.
    'base_url' => '',

    'db' => [
        'host'     => 'localhost',
        'port'     => 8889,            // MAMP default MySQL port (use 3306 on most hosting)
        'name'     => 'nerp_stocklog',
        'user'     => 'root',
        'password' => 'root',          // MAMP default; change on real hosting
        'charset'  => 'utf8mb4',
    ],

    // All times are stored in UTC and shown in the viewer's own time zone
    // plus the reference time zone below (Eastern Time, switches EST/EDT automatically).
    'reference_timezone'       => 'America/New_York',
    'reference_timezone_label' => 'ET',

    // Log out after this many minutes without activity.
    'session_timeout_minutes' => 30,
];
