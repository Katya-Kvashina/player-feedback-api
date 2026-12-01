<?php

declare(strict_types=1);

namespace App\Model;

use App\Database;

final readonly class Votes
{
    public function __construct(private Database $database)
    {
    }

    public function add(int $suggestionId, int $userId): bool
    {
        return $this->change($suggestionId, $userId, <<<'SQL'
            INSERT INTO votes (suggestion_id, user_id)
            SELECT target.id, :user_id FROM target
            ON CONFLICT (suggestion_id, user_id) DO NOTHING
            SQL);
    }

    public function remove(int $suggestionId, int $userId): bool
    {
        return $this->change($suggestionId, $userId, <<<'SQL'
            DELETE FROM votes v USING target
            WHERE v.suggestion_id = target.id AND v.user_id = :user_id
            SQL);
    }

    private function change(int $suggestionId, int $userId, string $modification): bool
    {
        $statement = $this->database->connection()->prepare(<<<SQL
            WITH target AS (
                SELECT id FROM suggestions WHERE id = :suggestion_id FOR KEY SHARE
            ), vote_change AS (
                $modification
            )
            SELECT EXISTS (SELECT 1 FROM target)
            SQL);
        $statement->execute(['suggestion_id' => $suggestionId, 'user_id' => $userId]);

        return $statement->fetchColumn() === true;
    }
}
