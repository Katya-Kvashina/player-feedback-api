<?php

declare(strict_types=1);

namespace App\Model;

use App\Database;

final readonly class Suggestions
{
    private const string SELECT_SUGGESTIONS = <<<'SQL'
        SELECT s.id, s.title, s.description, s.created_at,
               to_char(s.created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.MS"Z"') AS created_at_utc,
               u.id AS author_id, u.login AS author_login,
               (SELECT COUNT(*) FROM votes v WHERE v.suggestion_id = s.id) AS votes_count
        FROM suggestions s
        JOIN users u ON u.id = s.author_id
        SQL;

    public function __construct(private Database $database)
    {
    }

    public function create(array $author, string $title, string $description): array
    {
        $statement = $this->database->connection()->prepare(<<<'SQL'
            INSERT INTO suggestions (author_id, title, description)
            VALUES (:author_id, :title, :description)
            RETURNING id, title, description,
                      to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.MS"Z"') AS created_at_utc
            SQL);
        $statement->execute(['author_id' => $author['id'], 'title' => $title, 'description' => $description]);
        $row = $statement->fetch();
        $row['author_id'] = $author['id'];
        $row['author_login'] = $author['login'];
        $row['votes_count'] = 0;

        return self::present($row);
    }

    public function find(int $id): ?array
    {
        $statement = $this->database->connection()->prepare(self::SELECT_SUGGESTIONS . ' WHERE s.id = :id');
        $statement->execute(['id' => $id]);

        $row = $statement->fetch();
        return $row === false ? null : self::present($row);
    }

    private static function present(array $row): array
    {
        return [
            'id' => $row['id'],
            'author' => ['id' => $row['author_id'], 'login' => $row['author_login']],
            'title' => $row['title'],
            'description' => $row['description'],
            'created_at' => $row['created_at_utc'],
            'votes_count' => $row['votes_count'],
        ];
    }
}
