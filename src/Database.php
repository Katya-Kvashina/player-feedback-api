<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class Database
{
    public static function connect(): PDO
    {
        $host = (string) getenv('DB_HOST');
        $port = filter_var(getenv('DB_PORT'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);
        $name = (string) getenv('DB_NAME');
        $user = getenv('DB_USER');
        $password = getenv('DB_PASSWORD');

        if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9.-]*\z/', $host)
            || !preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_-]{0,62}\z/', $name)
            || $port === false
            || $user === false || $user === ''
            || $password === false || $password === ''
        ) {
            throw new RuntimeException('Invalid database environment configuration.');
        }

        return new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $name),
            $user,
            $password,
            [
                PDO::ATTR_TIMEOUT => 2,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
}
