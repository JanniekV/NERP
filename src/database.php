<?php
/**
 * One shared PDO connection.
 */

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            config('db.host'),
            (int) config('db.port', 3306),
            config('db.name'),
            config('db.charset', 'utf8mb4')
        );

        $pdo = new PDO($dsn, (string) config('db.user'), (string) config('db.password'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // errors throw exceptions
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
        ]);

        // Store and read every DATETIME as UTC.
        $pdo->exec("SET time_zone = '+00:00'");
    }

    return $pdo;
}
