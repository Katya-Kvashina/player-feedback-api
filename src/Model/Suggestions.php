<?php

declare(strict_types=1);

namespace App\Model;

use App\Database;
use Throwable;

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

    public function page(int $page, int $limit, string $sort): array
    {
        $order = match ($sort) {
            'newest' => 's.created_at DESC, s.id DESC',
            'popular' => 'votes_count DESC, s.created_at DESC, s.id DESC',
        };

        return $this->paginate(self::SELECT_SUGGESTIONS . ' ORDER BY ' . $order, $page, $limit);
    }

    public function recommendations(int $page, int $limit, string $asOf): array
    {
        $source = self::SELECT_SUGGESTIONS;
        $query = <<<SQL
            SELECT candidate.*,
                   round(
                       (candidate.votes_count::numeric + 1) /
                       (1 + GREATEST(0, EXTRACT(EPOCH FROM (CAST(:as_of AS timestamptz) - candidate.created_at))) / 604800),
                       6
                   ) AS score
            FROM ($source) candidate
            ORDER BY score DESC, candidate.created_at DESC, candidate.id DESC
            SQL;
        $result = $this->paginate($query, $page, $limit, ['as_of' => $asOf]);
        $result['meta']['as_of'] = $asOf;

        return $result;
    }

    private function paginate(string $query, int $page, int $limit, array $parameters = []): array
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $total = $pdo->query('SELECT COUNT(*) FROM suggestions')->fetchColumn();
            $statement = $pdo->prepare($query . ' LIMIT :limit OFFSET :offset');
            $statement->execute($parameters + ['limit' => $limit, 'offset' => ($page - 1) * $limit]);
            $items = array_map(self::present(...), $statement->fetchAll());
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return ['items' => $items, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => $total]];
    }

    private static function present(array $row): array
    {
        $suggestion = [
            'id' => $row['id'],
            'author' => ['id' => $row['author_id'], 'login' => $row['author_login']],
            'title' => $row['title'],
            'description' => $row['description'],
            'created_at' => $row['created_at_utc'],
            'votes_count' => $row['votes_count'],
        ];
        if (isset($row['score'])) {
            $suggestion['score'] = (float) $row['score'];
        }

        return $suggestion;
    }
}
