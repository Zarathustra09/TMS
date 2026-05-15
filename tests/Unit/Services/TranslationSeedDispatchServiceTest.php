<?php

namespace Tests\Unit\Services;

use App\Jobs\SeedTranslationsChunkJob;
use App\Services\TranslationSeedDispatchService;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use ReflectionClass;
use Tests\TestCase;

class TranslationSeedDispatchServiceTest extends TestCase
{
    public function test_it_dispatches_chunked_jobs_with_normalized_values(): void
    {
        Queue::fake();

        $jobsDispatched = (new TranslationSeedDispatchService())->dispatch(
            prefix: '  load-prefix  ',
            total: 2500,
            chunkSize: 1000,
            locales: ['EN', ' fr ', '', 'en'],
            tags: ['WEB', 'mobile', ''],
            queue: '  bulk  '
        );

        $this->assertSame(3, $jobsDispatched);
        Queue::assertPushed(SeedTranslationsChunkJob::class, 3);
        Queue::assertPushedOn('bulk', SeedTranslationsChunkJob::class);
        Queue::assertPushed(SeedTranslationsChunkJob::class, function (SeedTranslationsChunkJob $job): bool {
            return $this->readPrivateProperty($job, 'prefix') === 'load-prefix'
                && $this->readPrivateProperty($job, 'startIndex') === 1
                && $this->readPrivateProperty($job, 'count') === 1000
                && $this->readPrivateProperty($job, 'locales') === ['en', 'fr']
                && $this->readPrivateProperty($job, 'tags') === ['web', 'mobile'];
        });
        Queue::assertPushed(SeedTranslationsChunkJob::class, function (SeedTranslationsChunkJob $job): bool {
            return $this->readPrivateProperty($job, 'startIndex') === 2001
                && $this->readPrivateProperty($job, 'count') === 500;
        });
    }

    public function test_it_clamps_chunk_size_boundaries(): void
    {
        Queue::fake();

        $jobsWithTooSmallChunk = (new TranslationSeedDispatchService())->dispatch(
            prefix: 'small',
            total: 1200,
            chunkSize: 1,
            locales: ['en'],
            tags: ['web'],
            queue: 'default'
        );

        $this->assertSame(12, $jobsWithTooSmallChunk);

        Queue::fake();

        $jobsWithTooLargeChunk = (new TranslationSeedDispatchService())->dispatch(
            prefix: 'large',
            total: 12000,
            chunkSize: 999999,
            locales: ['en'],
            tags: ['web'],
            queue: 'default'
        );

        $this->assertSame(3, $jobsWithTooLargeChunk);
    }

    public function test_it_rejects_missing_locales(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one locale is required.');

        (new TranslationSeedDispatchService())->dispatch(
            prefix: 'x',
            total: 10,
            chunkSize: 100,
            locales: [' ', ''],
            tags: ['web'],
            queue: 'default'
        );
    }

    public function test_it_rejects_missing_tags(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one tag is required.');

        (new TranslationSeedDispatchService())->dispatch(
            prefix: 'x',
            total: 10,
            chunkSize: 100,
            locales: ['en'],
            tags: [' ', ''],
            queue: 'default'
        );
    }

    public function test_it_dispatches_large_bulk_workloads_within_expected_time(): void
    {
        Queue::fake();

        $startedAt = microtime(true);

        $jobsDispatched = (new TranslationSeedDispatchService())->dispatch(
            prefix: 'perf',
            total: 200000,
            chunkSize: 1000,
            locales: ['en', 'fr', 'es'],
            tags: ['web', 'mobile', 'desktop'],
            queue: 'default'
        );

        $elapsedSeconds = microtime(true) - $startedAt;

        $this->assertSame(200, $jobsDispatched);
        $this->assertLessThan(
            3.0,
            $elapsedSeconds,
            'Bulk job dispatching took longer than expected.'
        );
    }

    private function readPrivateProperty(object $target, string $name): mixed
    {
        $reflection = new ReflectionClass($target);
        $property = $reflection->getProperty($name);
        $property->setAccessible(true);

        return $property->getValue($target);
    }
}
