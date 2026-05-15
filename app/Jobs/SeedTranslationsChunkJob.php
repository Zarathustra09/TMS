<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SeedTranslationsChunkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /**
     * @param  list<string>  $locales
     * @param  list<string>  $tags
     */
    public function __construct(
        private readonly string $prefix,
        private readonly int $startIndex,
        private readonly int $count,
        private readonly array $locales,
        private readonly array $tags
    ) {
    }

    public function handle(): void
    {
        $locales = $this->normalizeValues($this->locales);
        $tags = $this->normalizeValues($this->tags);

        if ($locales === []) {
            return;
        }

        if ($tags === []) {
            $tags = ['web'];
        }

        $timestamp = Carbon::now();
        $keys = [];
        $keyRows = [];

        foreach (range($this->startIndex, ($this->startIndex + $this->count) - 1) as $index) {
            $key = $this->prefix . '.key.' . $index;
            $keys[] = $key;
            $keyRows[] = [
                'key' => $key,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        DB::table('translation_keys')->upsert(
            $keyRows,
            ['key'],
            ['updated_at']
        );

        $tagRows = collect($tags)
            ->map(fn (string $tag): array => [
                'name' => $tag,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->all();

        DB::table('translation_tags')->upsert(
            $tagRows,
            ['name'],
            ['updated_at']
        );

        $keyIdMap = DB::table('translation_keys')
            ->whereIn('key', $keys)
            ->pluck('id', 'key');

        $tagIdMap = DB::table('translation_tags')
            ->whereIn('name', $tags)
            ->pluck('id', 'name');

        $pivotRows = [];
        $textRows = [];

        foreach ($keys as $key) {
            $translationKeyId = $keyIdMap->get($key);

            if (! is_numeric($translationKeyId)) {
                continue;
            }

            foreach ($this->pickTags($key, $tags) as $tagName) {
                $tagId = $tagIdMap->get($tagName);

                if (! is_numeric($tagId)) {
                    continue;
                }

                $pivotRows[] = [
                    'translation_key_id' => (int) $translationKeyId,
                    'translation_tag_id' => (int) $tagId,
                ];
            }

            foreach ($locales as $locale) {
                $textRows[] = [
                    'translation_key_id' => (int) $translationKeyId,
                    'locale' => $locale,
                    'content' => '[' . $locale . '] Generated translation for ' . $key,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        foreach (array_chunk($pivotRows, 5000) as $chunk) {
            DB::table('translation_key_tag')->insertOrIgnore($chunk);
        }

        foreach (array_chunk($textRows, 5000) as $chunk) {
            DB::table('translation_texts')->upsert(
                $chunk,
                ['translation_key_id', 'locale'],
                ['content', 'updated_at']
            );
        }
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function normalizeValues(array $values): array
    {
        return collect($values)
            ->filter(fn ($value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => strtolower(trim($value)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    private function pickTags(string $key, array $tags): array
    {
        $totalTags = count($tags);
        $maxTagsPerKey = min(3, $totalTags);
        $seed = abs(crc32($key));
        $tagCount = max(1, ($seed % $maxTagsPerKey) + 1);
        $start = $seed % $totalTags;
        $selected = [];

        foreach (range(0, $tagCount - 1) as $offset) {
            $selected[] = $tags[($start + $offset) % $totalTags];
        }

        return array_values(array_unique($selected));
    }
}
