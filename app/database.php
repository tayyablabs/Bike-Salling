<?php

declare(strict_types=1);

/**
 * Return the shared PDO connection.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $database = config('db', []);

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $database['host'] ?? '127.0.0.1',
        (int) ($database['port'] ?? 3306),
        $database['name'] ?? 'bike_bazaar',
        $database['charset'] ?? 'utf8mb4'
    );

    try {
        $pdo = new PDO(
            $dsn,
            (string) ($database['user'] ?? ''),
            (string) ($database['pass'] ?? ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]
        );
    } catch (PDOException $exception) {
        error_log('Database connection failed: ' . $exception->getMessage());

        http_response_code(500);

        if (config('app.debug')) {
            exit('Database connection failed: ' . e($exception->getMessage()));
        }

        exit('Database connection failed. Please try again later.');
    }

    // Keep MySQL NOW()/CURRENT_TIMESTAMP aligned with the application timezone
    // so OTP expiry, cooldowns, and rate-limit windows compare consistent times.
    try {
        $timezone = new DateTimeZone((string) config('app.timezone', 'Asia/Karachi'));
        $offset = (new DateTimeImmutable('now', $timezone))->format('P');
        $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
    } catch (Throwable $exception) {
        error_log('Database timezone setup failed: ' . $exception->getMessage());
    }

    return $pdo;
}
