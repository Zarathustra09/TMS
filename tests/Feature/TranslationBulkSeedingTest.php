<?php

namespace Tests\Feature;

use App\Jobs\SeedTranslationsChunkJob;
use Database\Seeders\TranslationBulkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use ReflectionClass;
use Tests\TestCase;

class TranslationBulkSeedingTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_seeder_dispatches_chunk_jobs_for_large_seed_payloads(): void
    {
        Queue::fake();

        $this->withTemporaryEnvironment([
            'TRANSLATION_SEED_TOTAL' => '2500',
            'TRANSLATION_SEED_CHUNK' => '1000',
            'TRANSLATION_SEED_PREFIX' => 'perf-seed',
            'TRANSLATION_SEED_QUEUE' => 'bulk',
            'TRANSLATION_SEED_LOCALES' => 'EN,fr',
            'TRANSLATION_SEED_TAGS' => 'web,mobile',
        ], function (): void {
            $this->artisan('db:seed', ['--class' => TranslationBulkSeeder::class])
                ->assertExitCode(0);
        });

        Queue::assertPushed(SeedTranslationsChunkJob::class, 3);
        Queue::assertPushedOn('bulk', SeedTranslationsChunkJob::class);
        Queue::assertPushed(SeedTranslationsChunkJob::class, function (SeedTranslationsChunkJob $job): bool {
            return $this->readPrivateProperty($job, 'prefix') === 'perf-seed'
                && $this->readPrivateProperty($job, 'count') === 1000
                && $this->readPrivateProperty($job, 'locales') === ['en', 'fr']
                && $this->readPrivateProperty($job, 'tags') === ['web', 'mobile'];
        });
        Queue::assertPushed(SeedTranslationsChunkJob::class, function (SeedTranslationsChunkJob $job): bool {
            return $this->readPrivateProperty($job, 'startIndex') === 2001
                && $this->readPrivateProperty($job, 'count') === 500;
        });
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function withTemporaryEnvironment(array $variables, callable $callback): void
    {
        $original = [];

        foreach ($variables as $key => $value) {
            $current = getenv($key);
            $original[$key] = $current === false ? null : $current;
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        try {
            $callback();
        } finally {
            foreach ($original as $key => $value) {
                if ($value === null) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);

                    continue;
                }

                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }

    private function readPrivateProperty(object $target, string $name): mixed
    {
        $reflection = new ReflectionClass($target);
        $property = $reflection->getProperty($name);
        $property->setAccessible(true);

        return $property->getValue($target);
    }
}
