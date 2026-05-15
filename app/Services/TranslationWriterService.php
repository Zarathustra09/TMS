<?php

namespace App\Services;

use App\Contracts\TranslationWriterInterface;
use App\Models\TranslationKey;
use App\Models\TranslationTag;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class TranslationWriterService implements TranslationWriterInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): TranslationKey
    {
        try {
            return DB::transaction(function () use ($payload): TranslationKey {
                $translation = TranslationKey::query()->create([
                    'key' => $payload['key'],
                ]);

                $this->syncTags($translation, $payload['tags'] ?? []);
                $this->upsertTexts($translation, $payload['translations']);

                return $translation->refresh();
            });
        } catch (Throwable $exception) {
            throw new RuntimeException('Failed to create translation.', 0, $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(TranslationKey $translation, array $payload): TranslationKey
    {
        try {
            return DB::transaction(function () use ($payload, $translation): TranslationKey {
                if (array_key_exists('key', $payload)) {
                    $translation->update(['key' => $payload['key']]);
                }

                if (array_key_exists('tags', $payload)) {
                    $this->syncTags($translation, $payload['tags']);
                }

                if (array_key_exists('translations', $payload)) {
                    $this->upsertTexts($translation, $payload['translations']);
                }

                return $translation->refresh();
            });
        } catch (Throwable $exception) {
            $translationId = $translation->getKey();

            throw new RuntimeException(
                "Failed to update translation [{$translationId}].",
                0,
                $exception
            );
        }
    }

    /**
     * @param  mixed  $rawTags
     */
    private function syncTags(TranslationKey $translation, mixed $rawTags): void
    {
        if (! is_array($rawTags)) {
            $translation->tags()->sync([]);

            return;
        }

        $tags = collect($rawTags)
            ->filter(fn ($tag): bool => is_string($tag) && trim($tag) !== '')
            ->map(fn (string $tag): string => strtolower(trim($tag)))
            ->unique()
            ->values();

        if ($tags->isEmpty()) {
            $translation->tags()->sync([]);

            return;
        }

        $timestamp = Carbon::now();
        $names = $tags->all();

        TranslationTag::query()->upsert(
            collect($names)
                ->map(fn (string $name): array => [
                    'name' => $name,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])
                ->all(),
            ['name'],
            ['updated_at']
        );

        $tagIds = TranslationTag::query()
            ->whereIn('name', $names)
            ->pluck('id')
            ->all();

        $translation->tags()->sync($tagIds);
    }

    /**
     * @param  mixed  $rawTranslations
     */
    private function upsertTexts(TranslationKey $translation, mixed $rawTranslations): void
    {
        if (! is_array($rawTranslations) || $rawTranslations === []) {
            return;
        }

        $timestamp = Carbon::now();
        $rows = [];

        foreach ($rawTranslations as $locale => $content) {
            if (! is_string($content)) {
                continue;
            }

            $rows[] = [
                'translation_key_id' => $translation->id,
                'locale' => str_replace('_', '-', strtolower(trim((string) $locale))),
                'content' => $content,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($rows === []) {
            return;
        }

        $translation->texts()->getModel()->newQuery()->upsert(
            $rows,
            ['translation_key_id', 'locale'],
            ['content', 'updated_at']
        );
    }
}
