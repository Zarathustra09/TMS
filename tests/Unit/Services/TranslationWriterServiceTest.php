<?php

namespace Tests\Unit\Services;

use App\Services\TranslationWriterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationWriterServiceTest extends TestCase
{
    use RefreshDatabase;

    private TranslationWriterService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(TranslationWriterService::class);
    }

    public function test_create_normalizes_tags_and_locales_and_ignores_non_string_text_values(): void
    {
        $translation = $this->service->create([
            'key' => 'welcome.message',
            'tags' => [' Web ', 'mobile', 'WEB', ''],
            'translations' => [
                'EN_US' => 'Hello',
                'fr' => 'Bonjour',
                'de' => 123,
            ],
        ])->load(['tags', 'texts']);

        $this->assertSame('welcome.message', $translation->key);
        $this->assertSame(
            ['mobile', 'web'],
            $translation->tags->pluck('name')->sort()->values()->all()
        );
        $this->assertSame('Hello', $translation->texts->firstWhere('locale', 'en-us')?->content);
        $this->assertSame('Bonjour', $translation->texts->firstWhere('locale', 'fr')?->content);
        $this->assertNull($translation->texts->firstWhere('locale', 'de'));
    }

    public function test_update_changes_key_syncs_tags_and_upserts_translations(): void
    {
        $translation = $this->service->create([
            'key' => 'dashboard.title',
            'tags' => ['web', 'mobile'],
            'translations' => [
                'en' => 'Dashboard',
                'fr' => 'Tableau',
            ],
        ]);

        $updated = $this->service->update($translation, [
            'key' => 'dashboard.header',
            'tags' => ['desktop'],
            'translations' => [
                'en' => 'Dashboard Updated',
                'es' => 'Tablero',
            ],
        ])->load(['tags', 'texts']);

        $this->assertSame('dashboard.header', $updated->key);
        $this->assertSame(['desktop'], $updated->tags->pluck('name')->values()->all());
        $this->assertSame('Dashboard Updated', $updated->texts->firstWhere('locale', 'en')?->content);
        $this->assertSame('Tableau', $updated->texts->firstWhere('locale', 'fr')?->content);
        $this->assertSame('Tablero', $updated->texts->firstWhere('locale', 'es')?->content);
    }

    public function test_update_clears_tags_when_provided_tag_list_is_empty(): void
    {
        $translation = $this->service->create([
            'key' => 'profile.menu',
            'tags' => ['web', 'mobile'],
            'translations' => [
                'en' => 'Profile',
            ],
        ]);

        $updated = $this->service->update($translation, [
            'tags' => [],
        ])->load('tags');

        $this->assertCount(0, $updated->tags);
    }
}
