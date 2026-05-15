<?php

namespace App\Http\Controllers\Api;

use App\Contracts\TranslationQueryInterface;
use App\Contracts\TranslationWriterInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTranslationRequest;
use App\Http\Requests\UpdateTranslationRequest;
use App\Models\TranslationKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TranslationController extends Controller
{
    public function __construct(
        private readonly TranslationQueryInterface $translationQuery,
        private readonly TranslationWriterInterface $translationWriter
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filtersFromRequest($request);
        $paginator = $this->translationQuery->search($filters);

        return $this->paginatedResponse($request, $paginator);
    }

    public function store(StoreTranslationRequest $request): JsonResponse
    {
        $translation = $this->translationWriter->create($request->validated());
        $loaded = $this->translationQuery->load($translation);

        return response()->json([
            'data' => $this->translationQuery->format($loaded),
        ], 201);
    }

    public function show(TranslationKey $translation): JsonResponse
    {
        $loaded = $this->translationQuery->load($translation);

        return response()->json([
            'data' => $this->translationQuery->format($loaded),
        ]);
    }

    public function update(UpdateTranslationRequest $request, TranslationKey $translation): JsonResponse
    {
        $updated = $this->translationWriter->update($translation, $request->validated());
        $loaded = $this->translationQuery->load($updated);

        return response()->json([
            'data' => $this->translationQuery->format($loaded),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        return $this->index($request);
    }

    public function exportJson(Request $request): JsonResponse
    {
        $filters = $this->filtersFromRequest($request);

        return response()
            ->json($this->translationQuery->export($filters))
            ->withHeaders($this->noCacheHeaders());
    }

    /**
     * @return array<string, mixed>
     */
    private function filtersFromRequest(Request $request): array
    {
        return [
            'locale' => $this->normalizeLocale($request->input('locale')),
            'key' => $this->normalizeString($request->input('key')),
            'content' => $this->normalizeString($request->input('content')),
            'q' => $this->normalizeString($request->input('q')),
            'tags' => $this->normalizeTags($request->input('tags', $request->input('tag'))),
            'page' => $this->normalizeInt($request->input('page'), 1, 1, 1_000_000),
            'page_size' => $this->normalizeInt($request->input('page_size'), 50, 1, 250),
            'sort_by' => $this->normalizeSortBy($request->input('sort_by')),
            'sort_direction' => $this->normalizeSortDirection($request->input('sort_direction')),
        ];
    }

    /**
     * @return list<string>
     */
    private function normalizeTags(mixed $rawTags): array
    {
        $tags = $rawTags;

        if (is_string($tags)) {
            $tags = explode(',', $tags);
        }

        if (! is_array($tags)) {
            return [];
        }

        return collect($tags)
            ->filter(fn ($tag): bool => is_string($tag) && trim($tag) !== '')
            ->map(fn (string $tag): string => strtolower(trim($tag)))
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeLocale(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $locale = trim($value);

        if ($locale === '') {
            return null;
        }

        return str_replace('_', '-', strtolower($locale));
    }

    private function normalizeString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return $normalized === '' ? null : $normalized;
    }

    private function normalizeInt(mixed $value, int $default, int $min, int $max): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    private function normalizeSortBy(mixed $value): string
    {
        if (! is_string($value)) {
            return 'key';
        }

        $normalized = trim($value);
        $allowed = ['key', 'created_at', 'updated_at'];

        return in_array($normalized, $allowed, true) ? $normalized : 'key';
    }

    private function normalizeSortDirection(mixed $value): string
    {
        if (! is_string($value)) {
            return 'asc';
        }

        return strtolower(trim($value)) === 'desc' ? 'desc' : 'asc';
    }

    private function paginatedResponse(Request $request, LengthAwarePaginator $paginator): JsonResponse
    {
        $paginator->appends($request->query());

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn (TranslationKey $translation): array => $this->translationQuery->format($translation))
                ->all(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'has_next_page' => $paginator->hasMorePages(),
                'has_previous_page' => $paginator->currentPage() > 1,
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function noCacheHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }
}
