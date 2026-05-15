<?php

namespace App\Services;

use App\Jobs\SeedTranslationsChunkJob;
use InvalidArgumentException;

class TranslationSeedDispatchService
{
    /**
     * @param  list<string>  $locales
     * @param  list<string>  $tags
     */
    public function dispatch(
        string $prefix,
        int $total,
        int $chunkSize,
        array $locales,
        array $tags,
        string $queue
    ): int {
        $total = max(1, $total);
        $chunkSize = max(100, min(5000, $chunkSize));
        $prefix = trim($prefix) !== '' ? trim($prefix) : 'loadtest';
        $queue = trim($queue) !== '' ? trim($queue) : 'default';
        $normalizedLocales = $this->normalizeValues($locales);
        $normalizedTags = $this->normalizeValues($tags);

        if ($normalizedLocales === []) {
            throw new InvalidArgumentException('At least one locale is required.');
        }

        if ($normalizedTags === []) {
            throw new InvalidArgumentException('At least one tag is required.');
        }

        $jobsDispatched = 0;

        for ($start = 1; $start <= $total; $start += $chunkSize) {
            $count = min($chunkSize, ($total - $start) + 1);

            dispatch(new SeedTranslationsChunkJob($prefix, $start, $count, $normalizedLocales, $normalizedTags))
                ->onQueue($queue);

            $jobsDispatched++;
        }

        return $jobsDispatched;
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
}
