<?php

namespace Tests\Unit\Jobs;

use App\Jobs\SeedTranslationsChunkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeedTranslationsChunkJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_persists_translation_keys_tags_pivots_and_texts(): void
    {
        (new SeedTranslationsChunkJob(
            prefix: 'seed',
            startIndex: 1,
            count: 3,
            locales: ['EN', 'fr'],
            tags: ['web', 'mobile']
        ))->handle();

        $this->assertDatabaseCount('translation_keys', 3);
        $this->assertDatabaseCount('translation_tags', 2);
        $this->assertDatabaseCount('translation_texts', 6);
        $this->assertDatabaseHas('translation_keys', ['key' => 'seed.key.1']);
        $this->assertDatabaseHas('translation_texts', [
            'locale' => 'en',
            'content' => '[en] Generated translation for seed.key.1',
        ]);

        $pivotTagCountsByKey = DB::table('translation_key_tag')
            ->selectRaw('translation_key_id, COUNT(*) as total')
            ->groupBy('translation_key_id')
            ->pluck('total');

        $this->assertCount(3, $pivotTagCountsByKey);
        $this->assertTrue($pivotTagCountsByKey->every(fn (int $total): bool => $total >= 1 && $total <= 2));
    }

    public function test_handle_returns_early_when_no_valid_locale_exists(): void
    {
        (new SeedTranslationsChunkJob(
            prefix: 'seed',
            startIndex: 1,
            count: 10,
            locales: [' ', ''],
            tags: ['web']
        ))->handle();

        $this->assertDatabaseCount('translation_keys', 0);
        $this->assertDatabaseCount('translation_tags', 0);
        $this->assertDatabaseCount('translation_texts', 0);
    }

    public function test_handle_uses_default_web_tag_when_all_tags_are_invalid(): void
    {
        (new SeedTranslationsChunkJob(
            prefix: 'seed',
            startIndex: 1,
            count: 2,
            locales: ['en'],
            tags: [' ', '']
        ))->handle();

        $this->assertDatabaseCount('translation_keys', 2);
        $this->assertDatabaseCount('translation_texts', 2);
        $this->assertDatabaseHas('translation_tags', ['name' => 'web']);
        $this->assertGreaterThan(0, DB::table('translation_key_tag')->count());
    }
}
