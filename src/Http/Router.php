<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Router
{
    /**
     * @param array<string, array<string, callable>> $routes Exact paths
     * @param array<string, array<string, callable>> $parameterizedRoutes Regex patterns with positional captures
     */
    public function __construct(private array $routes, private array $parameterizedRoutes = [])
    {
    }

    public function dispatch(Request $request): JsonResponse
    {
        $arguments = [];
        $handlers = $this->routes[$request->path] ?? null;
        if ($handlers === null) {
            foreach ($this->parameterizedRoutes as $pattern => $candidate) {
                if (preg_match($pattern, $request->path, $matches) === 1) {
                    $handlers = $candidate;
                    $arguments = array_map(rawurldecode(...), array_slice($matches, 1));
                    break;
                }
            }
        }

        if ($handlers === null) {
            return JsonResponse::error(404, 'route_not_found', 'Route not found.');
        }

        $handler = $handlers[$request->method] ?? null;
        if ($handler === null) {
            return JsonResponse::error(
                405,
                'method_not_allowed',
                'Method not allowed.',
                ['Allow' => implode(', ', array_keys($handlers))]
            );
        }

        return $handler($request, ...$arguments);
    }
}
