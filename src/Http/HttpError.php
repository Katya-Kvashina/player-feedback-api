<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class HttpError extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $headers = []
    ) {
        parent::__construct($message);
    }

    public static function invalidInput(): self
    {
        return new self(422, 'validation_error', 'Invalid input.');
    }
}
