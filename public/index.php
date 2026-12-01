<?php

declare(strict_types=1);

use App\Controller\HealthController;
use App\Http\JsonResponse;
use App\Http\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router([
    '/health' => ['GET' => [new HealthController(), 'show']],
]);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];

try {
    $router->dispatch($method, $path)->send();
} catch (Throwable $exception) {
    error_log('Unhandled application error: ' . $exception::class);
    JsonResponse::error(500, 'internal_error', 'An internal error occurred.')->send();
}
