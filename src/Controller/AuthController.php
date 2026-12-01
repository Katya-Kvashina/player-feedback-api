<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Model\Users;

final readonly class AuthController
{
    public function __construct(private Users $users)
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
