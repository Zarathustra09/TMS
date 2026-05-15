<?php

use App\Services\TranslationSeedDispatchService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command(
    'translations:seed-load
    {--total=100000 : Total translation keys to create}
    {--chunk=1000 : Number of keys to process per queued job}
    {--prefix=loadtest : Prefix used for generated translation keys}
    {--queue=default : Queue name}
    {--locales=en,fr,es : Comma-separated locales}
    {--tags=web,mobile,desktop : Comma-separated tags}',
    function (): int {
        $total = max(1, (int) $this->option('total'));
        $chunkSize = max(100, min(5000, (int) $this->option('chunk')));
        $prefix = trim((string) $this->option('prefix')) ?: 'loadtest';
        $queue = trim((string) $this->option('queue')) ?: 'default';
        $locales = explode(',', (string) $this->option('locales'));
        $tags = explode(',', (string) $this->option('tags'));

        try {
            $jobsDispatched = app(TranslationSeedDispatchService::class)->dispatch(
                prefix: $prefix,
                total: $total,
                chunkSize: $chunkSize,
                locales: $locales,
                tags: $tags,
                queue: $queue,
            );
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        $this->info("Dispatched {$jobsDispatched} jobs to queue [{$queue}] for {$total} translation keys.");
        $this->line("Use: php artisan queue:work --queue={$queue}");

        return self::SUCCESS;
    }
)->purpose('Queue large translation dataset seeding in chunks');
