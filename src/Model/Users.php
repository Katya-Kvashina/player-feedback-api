<?php

declare(strict_types=1);

namespace App\Model;

use App\Database;

final readonly class Users
{
    public function __construct(private Database $database)
    {
    }

    public function create(string $login, #[\SensitiveParameter] string $passwordHash): ?array
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO users (login, password_hash) VALUES (:login, :password_hash)
             ON CONFLICT (login) DO NOTHING
             RETURNING id, login'
        );
        $statement->execute(['login' => $login, 'password_hash' => $passwordHash]);

        $user = $statement->fetch();
        return $user === false ? null : $user;
    }
}
