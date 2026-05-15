<?php

namespace Database\Seeders;

use App\Services\TranslationSeedDispatchService;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class TranslationBulkSeeder extends Seeder
{
    public function run(TranslationSeedDispatchService $dispatcher): void
    {
        $total = max(1, (int) env('TRANSLATION_SEED_TOTAL', 150000));
        $chunkSize = max(100, min(5000, (int) env('TRANSLATION_SEED_CHUNK', 1000)));
        $prefix = trim((string) env('TRANSLATION_SEED_PREFIX', 'loadtest')) ?: 'loadtest';
        $queue = trim((string) env('TRANSLATION_SEED_QUEUE', 'default')) ?: 'default';
        $locales = explode(',', (string) env('TRANSLATION_SEED_LOCALES', 'en,fr,es'));
        $tags = explode(',', (string) env('TRANSLATION_SEED_TAGS', 'web,mobile,desktop'));

        try {
            $jobsDispatched = $dispatcher->dispatch(
                prefix: $prefix,
                total: $total,
                chunkSize: $chunkSize,
                locales: $locales,
                tags: $tags,
                queue: $queue
            );
        } catch (InvalidArgumentException $exception) {
            $this->command?->error($exception->getMessage());

            return;
        }

        $this->command?->info("Dispatched {$jobsDispatched} translation seed jobs to queue [{$queue}] for {$total} keys.");
        $this->command?->line("Run: php artisan queue:work --queue={$queue}");
    }
}
