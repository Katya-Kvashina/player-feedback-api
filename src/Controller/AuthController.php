<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authenticator;
use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Model\Users;

final readonly class AuthController
{
    // Fixed bcrypt value for a comparable password verification when a login is absent.
    private const string DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    public function __construct(private Users $users, private Authenticator $authenticator)
    {
    }

    public function register(Request $request): JsonResponse
    {
        [$login, $password] = $this->credentials($request);
        $user = $this->users->create($login, password_hash($password, PASSWORD_BCRYPT));
        if ($user === null) {
            throw new HttpError(409, 'login_taken', 'Login is already in use.');
        }

        return new JsonResponse(201, $user);
    }

    public function login(Request $request): JsonResponse
    {
        [$login, $password] = $this->credentials($request);
        $user = $this->users->findWithPassword($login);
        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH);
        if (!$valid || $user === null) {
            throw new HttpError(401, 'invalid_credentials', 'Invalid login or password.');
        }

        return new JsonResponse(200, [
            'access_token' => $this->authenticator->issue($user['id']),
            'token_type' => 'Bearer',
            'expires_in' => Authenticator::TOKEN_TTL,
        ]);
    }

    public function currentUser(Request $request): JsonResponse
    {
        return new JsonResponse(200, $this->authenticator->requireUser($request));
    }

    private function credentials(Request $request): array
    {
        ['login' => $login, 'password' => $password] = $request->json(['login', 'password']);
        if (!is_string($login) || preg_match('/\A[a-zA-Z0-9_]{3,32}\z/', $login) !== 1
            || !is_string($password) || strlen($password) < 12 || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            throw HttpError::invalidInput();
        }

        return [strtolower($login), $password];
    }
}
