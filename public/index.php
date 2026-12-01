<?php

declare(strict_types=1);

use App\Controller\HealthController;
use App\Database;
use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router([
    '/health' => ['GET' => [new HealthController(), 'show']],
]);

try {
    $router->dispatch(Request::fromGlobals())->send();
} catch (HttpError $error) {
    JsonResponse::error($error->status, $error->errorCode, $error->getMessage(), $error->headers)->send();
} catch (Throwable $exception) {
    error_log('Unhandled application error: ' . $exception::class);
    $response = $exception instanceof PDOException && Database::isUnavailable($exception)
        ? JsonResponse::error(503, 'service_unavailable', 'Application is temporarily unavailable.')
        : JsonResponse::error(500, 'internal_error', 'An internal error occurred.');
    $response->send();
}
