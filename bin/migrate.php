<?php

declare(strict_types=1);

use App\Database;
use App\MigrationRunner;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $runner = new MigrationRunner(Database::connect());
    $applied = $runner->apply(dirname(__DIR__) . '/database/migrations');
    echo $applied === [] ? "No pending migrations.\n" : 'Applied: ' . implode(', ', $applied) . "\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration failed: ' . $exception::class . ' (' . $exception->getCode() . ")\n");
    exit(1);
}
