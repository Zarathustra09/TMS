<?php

namespace Tests\Feature;

use App\Jobs\SeedTranslationsChunkJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TranslationPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_search_endpoint_handles_bulk_dataset_within_threshold(): void
    {
        $this->seedLargeDataset();

        $startedAt = microtime(true);

        $this->getJson('/api/translations/search?tag=web&locale=en&page_size=250')
            ->assertOk()
            ->assertJsonPath('meta.page_size', 250);

        $elapsedSeconds = microtime(true) - $startedAt;

        $this->assertLessThan(
            5.0,
            $elapsedSeconds,
            'Search endpoint exceeded the expected response time for a bulk dataset.'
        );
    }

    public function test_export_endpoint_handles_bulk_dataset_within_threshold(): void
    {
        $this->seedLargeDataset();

        $startedAt = microtime(true);

        $this->getJson('/api/translations/export/json?locale=en&page_size=250')
            ->assertOk()
            ->assertJsonPath('locale', 'en');

        $elapsedSeconds = microtime(true) - $startedAt;

        $this->assertLessThan(
            5.0,
            $elapsedSeconds,
            'Export endpoint exceeded the expected response time for a bulk dataset.'
        );
    }

    private function seedLargeDataset(): void
    {
        (new SeedTranslationsChunkJob(
            prefix: 'performance',
            startIndex: 1,
            count: 800,
            locales: ['en', 'fr', 'es'],
            tags: ['web', 'mobile', 'desktop']
        ))->handle();
    }
}
