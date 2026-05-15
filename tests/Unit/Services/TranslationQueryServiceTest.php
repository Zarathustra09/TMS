<?php

namespace Tests\Unit\Services;

use App\Models\TranslationKey;
use App\Services\TranslationQueryService;
use App\Services\TranslationWriterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    private TranslationQueryService $queryService;

    private TranslationWriterService $writerService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->queryService = app(TranslationQueryService::class);
        $this->writerService = app(TranslationWriterService::class);
    }

    public function test_search_applies_tag_key_content_and_locale_filters(): void
    {
        $this->seedDataset();

        $paginator = $this->queryService->search([
            'tags' => ['mobile'],
            'key' => 'profile',
            'content' => 'Profil',
            'locale' => 'FR',
            'page' => 1,
            'page_size' => 50,
            'sort_by' => 'key',
            'sort_direction' => 'asc',
        ]);

        $this->assertSame(1, $paginator->total());

        /** @var TranslationKey $result */
        $result = $paginator->getCollection()->first();

        $this->assertSame('profile.menu', $result->key);
        $this->assertCount(1, $result->texts);
        $this->assertSame('fr', $result->texts->first()?->locale);
        $this->assertSame('Profil', $result->texts->first()?->content);
    }

    public function test_export_with_locale_returns_flat_map_with_meta(): void
    {
        $this->seedDataset();

        $payload = $this->queryService->export([
            'locale' => 'en',
            'page' => 1,
            'page_size' => 50,
        ]);

        $this->assertSame('en', $payload['locale']);
        $this->assertArrayHasKey('translations', $payload);
        $this->assertSame('Welcome', $payload['translations']['welcome.message']);
        $this->assertSame('Dashboard', $payload['translations']['dashboard.title']);
        $this->assertSame('Profile', $payload['translations']['profile.menu']);
        $this->assertSame(1, $payload['meta']['page']);
        $this->assertSame(3, $payload['meta']['total']);
    }

    public function test_export_without_locale_returns_grouped_translations(): void
    {
        $this->seedDataset();

        $payload = $this->queryService->export([
            'page' => 1,
            'page_size' => 50,
        ]);

        $this->assertSame('Welcome', $payload['translations']['en']['welcome.message']);
        $this->assertSame('Tableau', $payload['translations']['fr']['dashboard.title']);
        $this->assertSame('Profil', $payload['translations']['fr']['profile.menu']);
        $this->assertSame(3, $payload['meta']['total']);
    }

    private function seedDataset(): void
    {
        $this->writerService->create([
            'key' => 'welcome.message',
            'tags' => ['web'],
            'translations' => [
                'en' => 'Welcome',
                'fr' => 'Bienvenue',
            ],
        ]);

        $this->writerService->create([
            'key' => 'dashboard.title',
            'tags' => ['desktop'],
            'translations' => [
                'en' => 'Dashboard',
                'fr' => 'Tableau',
            ],
        ]);

        $this->writerService->create([
            'key' => 'profile.menu',
            'tags' => ['mobile'],
            'translations' => [
                'en' => 'Profile',
                'fr' => 'Profil',
            ],
        ]);
    }
}
