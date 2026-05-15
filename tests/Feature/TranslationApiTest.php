<?php

namespace Tests\Feature;

use App\Models\TranslationKey;
use App\Models\TranslationTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TranslationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_can_create_and_view_translation(): void
    {
        $createResponse = $this->postJson('/api/translations', [
            'key' => 'home.title',
            'tags' => ['web', 'mobile'],
            'translations' => [
                'en' => 'Home',
                'fr' => 'Accueil',
            ],
        ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.key', 'home.title')
            ->assertJsonPath('data.translations.en', 'Home')
            ->assertJsonPath('data.translations.fr', 'Accueil');

        $translationId = $createResponse->json('data.id');

        $this->assertDatabaseHas('translation_keys', ['key' => 'home.title']);
        $this->assertDatabaseHas('translation_tags', ['name' => 'web']);
        $this->assertDatabaseCount('translation_key_tag', 2);
        $this->assertDatabaseHas('translation_texts', ['locale' => 'fr', 'content' => 'Accueil']);

        $showResponse = $this->getJson("/api/translations/{$translationId}")
            ->assertOk()
            ->assertJsonPath('data.key', 'home.title');

        $this->assertContains('web', $showResponse->json('data.tags'));
    }

    public function test_can_update_and_search_translations(): void
    {
        $translation = TranslationKey::query()->create(['key' => 'dashboard.title']);
        $webTag = TranslationTag::query()->create(['name' => 'web']);
        $desktopTag = TranslationTag::query()->create(['name' => 'desktop']);
        $translation->tags()->sync([$webTag->id, $desktopTag->id]);

        $translation->texts()->createMany([
            ['locale' => 'en', 'content' => 'Dashboard'],
            ['locale' => 'es', 'content' => 'Tablero'],
        ]);

        $updateResponse = $this->putJson("/api/translations/{$translation->id}", [
            'tags' => ['mobile'],
            'translations' => [
                'en' => 'Dashboard Updated',
                'fr' => 'Tableau de bord',
            ],
        ])->assertOk()
            ->assertJsonPath('data.translations.fr', 'Tableau de bord');

        $this->assertContains('mobile', $updateResponse->json('data.tags'));

        $this->getJson('/api/translations/search?tag=mobile')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'dashboard.title');

        $this->getJson('/api/translations/search?key=dashboard')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'dashboard.title');

        $this->getJson('/api/translations/search?content=Tableau')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'dashboard.title');
    }

    public function test_export_json_always_returns_latest_translations(): void
    {
        $createResponse = $this->postJson('/api/translations', [
            'key' => 'welcome.message',
            'tags' => ['web'],
            'translations' => [
                'en' => 'Welcome',
                'fr' => 'Bienvenue',
            ],
        ])->assertCreated();

        $translationId = $createResponse->json('data.id');

        $exportResponse = $this->getJson('/api/translations/export/json?locale=en')
            ->assertOk()
            ->assertJsonPath('locale', 'en')
            ->assertJsonFragment(['welcome.message' => 'Welcome']);

        // Laravel/Symfony normalizes and merges Cache-Control directives (including
        // adding 'private' from session middleware), so check for presence of the
        // key no-cache directives rather than an exact header string match.
        $cacheControl = $exportResponse->headers->get('cache-control') ?? '';
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);

        $this->putJson("/api/translations/{$translationId}", [
            'translations' => [
                'en' => 'Welcome Back',
            ],
        ])->assertOk();

        $this->getJson('/api/translations/export/json?locale=en')
            ->assertOk()
            ->assertJsonFragment(['welcome.message' => 'Welcome Back']);
    }

    public function test_store_validates_locale_and_update_requires_payload(): void
    {
        $this->postJson('/api/translations', [
            'key' => 'invalid.locale.key',
            'translations' => [
                'english-us' => 'Hello',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['translations']);

        $translation = TranslationKey::query()->create(['key' => 'empty.update']);

        $this->putJson("/api/translations/{$translation->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request']);
    }

    public function test_index_applies_filter_normalization_and_pagination_metadata(): void
    {
        $this->postJson('/api/translations', [
            'key' => 'alpha.title',
            'tags' => ['mobile'],
            'translations' => [
                'en' => 'Alpha',
            ],
        ])->assertCreated();

        $this->postJson('/api/translations', [
            'key' => 'zeta.title',
            'tags' => ['MOBILE', 'web'],
            'translations' => [
                'en' => 'Zeta',
            ],
        ])->assertCreated();

        $response = $this->getJson('/api/translations?tag=MOBILE&page_size=1&page=2&sort_by=key&sort_direction=desc')
            ->assertOk()
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.page_size', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.has_previous_page', true)
            ->assertJsonPath('meta.has_next_page', false)
            ->assertJsonPath('data.0.key', 'alpha.title');

        $this->assertStringContainsString('page=2', (string) $response->json('links.last'));
    }

}
