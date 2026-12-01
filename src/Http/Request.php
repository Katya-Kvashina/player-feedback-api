<?php

declare(strict_types=1);

namespace App\Http;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use RuntimeException;
use stdClass;

final readonly class Request
{
    private const int MAX_BODY = 16 * 1024;

    public function __construct(
        public string $method,
        public string $path,
        private string $contentType,
        public string $authorization,
        private string $queryString,
        public DateTimeImmutable $startedAt
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0],
            $_SERVER['CONTENT_TYPE'] ?? '',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '',
            $_SERVER['QUERY_STRING'] ?? '',
            new DateTimeImmutable('now', new DateTimeZone('UTC'))
        );
    }

    public function json(array $expectedFields): array
    {
        $mediaType = strtolower(trim(explode(';', $this->contentType, 2)[0]));
        if ($mediaType !== 'application/json') {
            throw new HttpError(415, 'unsupported_media_type', 'Content-Type must be application/json.');
        }

        $raw = file_get_contents('php://input', length: self::MAX_BODY + 1);
        if ($raw === false) {
            throw new RuntimeException('Unable to read request body.');
        }
        if (strlen($raw) > self::MAX_BODY) {
            throw new HttpError(413, 'body_too_large', 'Request body exceeds 16 KiB.');
        }

        try {
            $object = json_decode($raw, depth: 64, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpError(400, 'invalid_json', 'Invalid JSON.');
        }

        if (!$object instanceof stdClass) {
            throw HttpError::invalidInput();
        }

        $fields = get_object_vars($object);
        if (count($fields) !== count($expectedFields) || array_diff($expectedFields, array_keys($fields)) !== []) {
            throw HttpError::invalidInput();
        }

        return $fields;
    }

    public function query(array $allowedFields): array
    {
        $fields = [];
        if ($this->queryString === '') {
            return $fields;
        }

        foreach (explode('&', $this->queryString) as $pair) {
            [$encodedName, $encodedValue] = array_pad(explode('=', $pair, 2), 2, '');
            $name = urldecode($encodedName);
            if (!in_array($name, $allowedFields, true) || array_key_exists($name, $fields)) {
                throw HttpError::invalidInput();
            }
            $fields[$name] = urldecode($encodedValue);
        }

        return $fields;
    }
}
