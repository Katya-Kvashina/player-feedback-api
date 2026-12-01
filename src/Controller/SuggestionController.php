<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\Authenticator;
use App\Http\HttpError;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Model\Suggestions;
use App\Model\Votes;
use DateTimeImmutable;

final readonly class SuggestionController
{
    private const string TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    public function __construct(
        private Suggestions $suggestions,
        private Authenticator $authenticator,
        private Votes $votes
    ) {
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

    public function index(Request $request): JsonResponse
    {
        $query = $request->query(['page', 'limit', 'sort']);
        [$page, $limit] = $this->pagination($query);
        $sort = $query['sort'] ?? 'newest';
        if (!in_array($sort, ['newest', 'popular'], true)) {
            throw HttpError::invalidInput();
        }

        return new JsonResponse(200, $this->suggestions->page($page, $limit, $sort));
    }

    public function recommendations(Request $request): JsonResponse
    {
        $query = $request->query(['page', 'limit', 'as_of']);
        [$page, $limit] = $this->pagination($query);
        $asOf = $query['as_of'] ?? $request->startedAt->format(self::TIMESTAMP_FORMAT);
        if (str_contains($asOf, "\0") || str_starts_with($asOf, '0000-')) {
            throw HttpError::invalidInput();
        }

        $reference = DateTimeImmutable::createFromFormat(
            '!' . self::TIMESTAMP_FORMAT,
            $asOf,
            $request->startedAt->getTimezone()
        );
        if ($reference === false || $reference->format(self::TIMESTAMP_FORMAT) !== $asOf
            || $reference > $request->startedAt
        ) {
            throw HttpError::invalidInput();
        }

        return new JsonResponse(200, $this->suggestions->recommendations($page, $limit, $asOf));
    }

    public function changeVote(Request $request, string $id): JsonResponse
    {
        $user = $this->authenticator->requireUser($request);
        $suggestionId = $this->positiveInt($id, 2147483647);
        $exists = $request->method === 'PUT'
            ? $this->votes->add($suggestionId, $user['id'])
            : $this->votes->remove($suggestionId, $user['id']);
        if (!$exists) {
            throw new HttpError(404, 'suggestion_not_found', 'Suggestion not found.');
        }

        return new JsonResponse(204, null);
    }

    private function pagination(array $query): array
    {
        return [
            $this->positiveInt($query['page'] ?? '1', 100000),
            $this->positiveInt($query['limit'] ?? '20', 100),
        ];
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
