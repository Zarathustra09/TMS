<?php

namespace Database\Factories;

use App\Models\TranslationKey;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TranslationKey>
 */
class TranslationKeyFactory extends Factory
{
    protected $model = TranslationKey::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $parts = collect(fake()->words(3))
            ->map(fn (string $part): string => Str::snake($part))
            ->all();

        return [
            'key' => implode('.', $parts) . '.' . fake()->unique()->numberBetween(1, 999999),
        ];
    }
}
