<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\HttpError;
use App\Http\Request;
use App\Model\Users;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;
use UnexpectedValueException;

final readonly class Authenticator
{
    public const int TOKEN_TTL = 3600;
    private const string ISSUER = 'player-feedback-api';
    private const string ALGORITHM = 'HS256';

    public function __construct(private Users $users)
    {
    }

    public function issue(int $userId): string
    {
        $issuedAt = time();

        return JWT::encode([
            'iss' => self::ISSUER,
            'sub' => (string) $userId,
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::TOKEN_TTL,
        ], $this->secret(), self::ALGORITHM);
    }

    public function requireUser(Request $request): array
    {
        $authorization = $request->authorization;
        if (strlen($authorization) > 4096
            || preg_match('/\ABearer[ \t]+([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)\z/i', $authorization, $matches) !== 1
        ) {
            throw $this->unauthorized();
        }

        $key = new Key($this->secret(), self::ALGORITHM);
        try {
            $claims = JWT::decode($matches[1], $key);
        } catch (UnexpectedValueException | DomainException) {
            throw $this->unauthorized();
        }

        $subject = $claims->sub ?? null;
        $issuedAt = $claims->iat ?? null;
        $expiresAt = $claims->exp ?? null;
        if (($claims->iss ?? null) !== self::ISSUER
            || !is_string($subject)
            || preg_match('/\A[1-9][0-9]{0,9}\z/', $subject) !== 1 || (int) $subject > 2147483647
            || !is_int($issuedAt) || !is_int($expiresAt)
            || $issuedAt < 0 || $issuedAt > time() || $expiresAt !== $issuedAt + self::TOKEN_TTL
        ) {
            throw $this->unauthorized();
        }

        return $this->users->find((int) $subject) ?? throw $this->unauthorized();
    }

    private function secret(): string
    {
        $encoded = (string) getenv('JWT_SECRET');
        if (preg_match('/\A[0-9a-fA-F]{64}\z/', $encoded) !== 1) {
            throw new RuntimeException('JWT_SECRET must encode 32 bytes as hexadecimal.');
        }

        return hex2bin($encoded);
    }

    private function unauthorized(): HttpError
    {
        return new HttpError(401, 'unauthorized', 'A valid access token is required.', ['WWW-Authenticate' => 'Bearer']);
    }
}
