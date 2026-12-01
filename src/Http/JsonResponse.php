<?php

declare(strict_types=1);

namespace App\Http;

final readonly class JsonResponse
{
    public function __construct(
        private int $status,
        private ?array $body,
        private array $headers = []
    ) {
    }

    public static function error(int $status, string $code, string $message, array $headers = []): self
    {
        return new self($status, ['error' => ['code' => $code, 'message' => $message]], $headers);
    }

    public function send(): void
    {
        $json = $this->body === null
            ? ''
            : json_encode($this->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        http_response_code($this->status);
        if ($this->body !== null) {
            header('Content-Type: application/json');
        }
        header('Cache-Control: no-store');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $json;
    }
}
