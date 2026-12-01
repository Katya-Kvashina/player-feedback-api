<?php

declare(strict_types=1);

use App\Auth\Authenticator;
use App\Controller\AuthController;
use App\Controller\HealthController;
use App\Controller\SuggestionController;
use App\Database;
use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;
use App\Model\Suggestions;
use App\Model\Users;
use App\Model\Votes;

require dirname(__DIR__) . '/vendor/autoload.php';

$database = new Database();
$users = new Users($database);
$authenticator = new Authenticator($users);
$auth = new AuthController($users, $authenticator);
$suggestions = new SuggestionController(new Suggestions($database), $authenticator, new Votes($database));
$router = new Router([
    '/health' => ['GET' => [new HealthController(), 'show']],
    '/api/v1/auth/register' => ['POST' => [$auth, 'register']],
    '/api/v1/auth/login' => ['POST' => [$auth, 'login']],
    '/api/v1/users/me' => ['GET' => [$auth, 'currentUser']],
    '/api/v1/suggestions' => ['GET' => [$suggestions, 'index'], 'POST' => [$suggestions, 'create']],
    '/api/v1/suggestions/recommendations' => ['GET' => [$suggestions, 'recommendations']],
], [
    '~\A/api/v1/suggestions/([^/]+)\z~' => ['GET' => [$suggestions, 'show']],
    '~\A/api/v1/suggestions/([^/]+)/vote\z~' => [
        'PUT' => [$suggestions, 'changeVote'],
        'DELETE' => [$suggestions, 'changeVote'],
    ],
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
