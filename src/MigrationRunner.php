<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final readonly class MigrationRunner
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<string> */
    public function apply(string $directory): array
    {
        $files = glob($directory . '/*.sql');
        if (!$files) {
            throw new RuntimeException('No migration files found.');
        }
        sort($files, SORT_STRING);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->query('SELECT pg_advisory_xact_lock(184643263, 1)');
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (
                    version text PRIMARY KEY,
                    applied_at timestamptz(3) NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $versions = $this->pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
            $record = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
            $applied = [];
            foreach ($files as $path) {
                $version = basename($path);
                if (in_array($version, $versions, true)) {
                    continue;
                }

                $sql = file_get_contents($path);
                if ($sql === false || trim($sql) === '') {
                    throw new RuntimeException('A migration file could not be read or is empty.');
                }
                $this->pdo->exec($sql);
                $record->execute(['version' => $version]);
                $applied[] = $version;
            }

            $this->pdo->commit();
            return $applied;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
