<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authenticator;
use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Model\Suggestions;

final readonly class SuggestionController
{
    public function __construct(private Suggestions $suggestions, private Authenticator $authenticator)
    {
    }

    public function create(Request $request): JsonResponse
    {
        $author = $this->authenticator->requireUser($request);
        ['title' => $title, 'description' => $description] = $request->json(['title', 'description']);
        $suggestion = $this->suggestions->create($author, $this->text($title, 120), $this->text($description, 2000));

        return new JsonResponse(201, $suggestion, ['Location' => '/api/v1/suggestions/' . $suggestion['id']]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $suggestion = $this->suggestions->find($this->positiveInt($id, 2147483647));
        if ($suggestion === null) {
            throw new HttpError(404, 'suggestion_not_found', 'Suggestion not found.');
        }

        return new JsonResponse(200, $suggestion);
    }

    private function text(mixed $value, int $maximum): string
    {
        if (!is_string($value) || str_contains($value, "\0")) {
            throw HttpError::invalidInput();
        }

        $trimmed = preg_replace('/(*UCP)\A\s+|\s+\z/u', '', $value);
        if ($trimmed === null || $trimmed === '' || preg_match_all('/./us', $trimmed) > $maximum) {
            throw HttpError::invalidInput();
        }

        return $trimmed;
    }

    private function positiveInt(string $value, int $maximum): int
    {
        if (preg_match('/\A[1-9][0-9]{0,9}\z/', $value) !== 1 || (int) $value > $maximum) {
            throw HttpError::invalidInput();
        }

        return (int) $value;
    }
}
