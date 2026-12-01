<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database;
use App\Http\JsonResponse;
use PDOException;

final class HealthController
{
    public function show(): JsonResponse
    {
        try {
            Database::connect()->query('SELECT 1');
        } catch (PDOException) {
            error_log('Database health check failed.');

            return JsonResponse::error(503, 'database_unavailable', 'Database is unavailable.');
        }

        return new JsonResponse(200, ['status' => 'ok']);
    }
}
