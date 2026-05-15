<?php

namespace App\Services;

use App\Contracts\TranslationQueryInterface;
use App\Models\TranslationKey;
use App\Models\TranslationText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class TranslationQueryService implements TranslationQueryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function search(array $filters): LengthAwarePaginator
    {
        try {
            return DB::transaction(function () use ($filters): LengthAwarePaginator {
                $locale = $this->localeFromFilters($filters);
                $page = $this->pageFromFilters($filters);
                $pageSize = $this->pageSizeFromFilters($filters);
                $sortBy = $this->sortByFromFilters($filters);
                $sortDirection = $this->sortDirectionFromFilters($filters);

                return $this->baseQuery($filters)
                    ->with([
                        'tags' => fn ($builder) => $builder->orderBy('name'),
                        'texts' => fn ($builder) => $builder
                            ->when($locale !== null, fn ($localeBuilder) => $localeBuilder->where('locale', $locale))
                            ->orderBy('locale'),
                    ])
                    ->orderBy($sortBy, $sortDirection)
                    ->paginate($pageSize, ['translation_keys.*'], 'page', $page);
            });
        } catch (Throwable $exception) {
            throw new RuntimeException('Failed to search translations.', 0, $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function export(array $filters): array
    {
        try {
            return DB::transaction(function () use ($filters): array {
                $locale = $this->localeFromFilters($filters);
                $page = $this->pageFromFilters($filters);
                $pageSize = min(1000, $this->pageSizeFromFilters($filters));

                $keysPaginator = $this->baseQuery($filters)
                    ->select(['translation_keys.id', 'translation_keys.key'])
                    ->orderBy('translation_keys.key')
                    ->paginate($pageSize, ['translation_keys.id', 'translation_keys.key'], 'page', $page);

                /** @var Collection<int, TranslationKey> $keyRows */
                $keyRows = $keysPaginator->getCollection();
                $keyIds = $keyRows->pluck('id')->all();

                if ($keyIds === []) {
                    return [
                        'translations' => [],
                        'meta' => $this->paginationMeta($keysPaginator),
                    ];
                }

                if ($locale !== null) {
                    $rows = TranslationText::query()
                        ->select(['translation_key_id', 'content'])
                        ->whereIn('translation_key_id', $keyIds)
                        ->where('locale', $locale)
                        ->get()
                        ->keyBy('translation_key_id');

                    $translations = [];

                    foreach ($keyRows as $keyRow) {
                        $text = $rows->get($keyRow->id);
                        $translations[$keyRow->key] = $text?->content ?? '';
                    }

                    return [
                        'locale' => $locale,
                        'translations' => $translations,
                        'meta' => $this->paginationMeta($keysPaginator),
                    ];
                }

                $rows = TranslationText::query()
                    ->select([
                        'translation_texts.locale',
                        'translation_keys.key',
                        'translation_texts.content',
                    ])
                    ->join('translation_keys', 'translation_keys.id', '=', 'translation_texts.translation_key_id')
                    ->whereIn('translation_texts.translation_key_id', $keyIds)
                    ->orderBy('translation_texts.locale')
                    ->orderBy('translation_keys.key')
                    ->get();

                $grouped = [];

                foreach ($rows as $row) {
                    $grouped[$row->locale][$row->key] = $row->content;
                }

                return [
                    'translations' => $grouped,
                    'meta' => $this->paginationMeta($keysPaginator),
                ];
            });
        } catch (Throwable $exception) {
            throw new RuntimeException('Failed to export translations.', 0, $exception);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function format(TranslationKey $translation): array
    {
        return [
            'id' => $translation->id,
            'key' => $translation->key,
            'tags' => $translation->tags->pluck('name')->values()->all(),
            'translations' => $translation->texts
                ->mapWithKeys(fn (TranslationText $text): array => [$text->locale => $text->content])
                ->all(),
            'created_at' => $translation->created_at?->toISOString(),
            'updated_at' => $translation->updated_at?->toISOString(),
        ];
    }

    public function load(TranslationKey $translation, ?string $locale = null): TranslationKey
    {
        try {
            return DB::transaction(function () use ($translation, $locale): TranslationKey {
                $translation->load([
                    'tags' => fn ($builder) => $builder->orderBy('name'),
                    'texts' => fn ($builder) => $builder
                        ->when($locale !== null, fn ($localeBuilder) => $localeBuilder->where('locale', $locale))
                        ->orderBy('locale'),
                ]);

                return $translation;
            });
        } catch (Throwable $exception) {
            $translationId = $translation->getKey();

            throw new RuntimeException(
                "Failed to load translation [{$translationId}].",
                0,
                $exception
            );
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $locale = $this->localeFromFilters($filters);
        $keyTerm = $this->stringFilter($filters, 'key');
        $contentTerm = $this->stringFilter($filters, 'content');
        $fullTerm = $this->stringFilter($filters, 'q');
        $tags = $this->arrayFilter($filters, 'tags');

        $query = TranslationKey::query();

        if ($tags !== []) {
            $query->whereHas('tags', fn (Builder $builder) => $builder->whereIn('name', $tags));
        }

        if ($keyTerm !== null) {
            $query->where('key', 'like', $this->likePattern($keyTerm));
        }

        if ($locale !== null && $contentTerm === null) {
            $query->whereHas('texts', fn (Builder $builder) => $builder->where('locale', $locale));
        }

        if ($contentTerm !== null) {
            $query->whereHas('texts', function (Builder $builder) use ($contentTerm, $locale): void {
                $builder->where('content', 'like', $this->likePattern($contentTerm));

                if ($locale !== null) {
                    $builder->where('locale', $locale);
                }
            });
        }

        if ($fullTerm !== null) {
            $query->where(function (Builder $builder) use ($fullTerm): void {
                $pattern = $this->likePattern($fullTerm);

                $builder
                    ->where('key', 'like', $pattern)
                    ->orWhereHas('tags', fn (Builder $tagBuilder) => $tagBuilder->where('name', 'like', $pattern))
                    ->orWhereHas('texts', fn (Builder $textBuilder) => $textBuilder->where('content', 'like', $pattern));
            });
        }

        return $query;
    }

    private function likePattern(string $value): string
    {
        return '%' . addcslashes($value, '\%_') . '%';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function arrayFilter(array $filters, string $key): array
    {
        $value = $filters[$key] ?? [];

        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->filter(fn ($item): bool => is_string($item) && trim($item) !== '')
            ->map(fn (string $item): string => strtolower(trim($item)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function stringFilter(array $filters, string $key): ?string
    {
        $value = $filters[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function localeFromFilters(array $filters): ?string
    {
        $locale = $this->stringFilter($filters, 'locale');

        if ($locale === null) {
            return null;
        }

        return str_replace('_', '-', strtolower($locale));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function pageFromFilters(array $filters): int
    {
        $page = Arr::get($filters, 'page', 1);

        if (! is_numeric($page)) {
            return 1;
        }

        return max(1, (int) $page);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function pageSizeFromFilters(array $filters): int
    {
        $pageSize = Arr::get($filters, 'page_size', 50);

        if (! is_numeric($pageSize)) {
            return 50;
        }

        return max(1, min(250, (int) $pageSize));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function sortByFromFilters(array $filters): string
    {
        $sortBy = Arr::get($filters, 'sort_by', 'key');

        if (! is_string($sortBy)) {
            return 'key';
        }

        $allowed = ['key', 'created_at', 'updated_at'];

        return in_array($sortBy, $allowed, true) ? $sortBy : 'key';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function sortDirectionFromFilters(array $filters): string
    {
        $sortDirection = Arr::get($filters, 'sort_direction', 'asc');

        if (! is_string($sortDirection)) {
            return 'asc';
        }

        return strtolower($sortDirection) === 'desc' ? 'desc' : 'asc';
    }

    /**
     * @return array<string, int|bool>
     */
    public function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'page_size' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'has_next_page' => $paginator->hasMorePages(),
            'has_previous_page' => $paginator->currentPage() > 1,
        ];
    }
}
