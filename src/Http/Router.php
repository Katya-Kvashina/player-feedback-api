<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Router
{
    /** @param array<string, array<string, callable(): JsonResponse>> $routes */
    public function __construct(private array $routes)
    {
    }

    public function dispatch(string $method, string $path): JsonResponse
    {
        $handlers = $this->routes[$path] ?? null;
        if ($handlers === null) {
            return JsonResponse::error(404, 'route_not_found', 'Route not found.');
        }

        $handler = $handlers[$method] ?? null;
        if ($handler === null) {
            return JsonResponse::error(
                405,
                'method_not_allowed',
                'Method not allowed.',
                ['Allow' => implode(', ', array_keys($handlers))]
            );
        }

        return $handler();
    }
}
