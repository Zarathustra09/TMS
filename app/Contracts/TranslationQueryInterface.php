<?php

namespace App\Contracts;

use App\Models\TranslationKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface TranslationQueryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function search(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function export(array $filters): array;

    /**
     * @return array<string, mixed>
     */
    public function format(TranslationKey $translation): array;

    /**
     * @param  string|null  $locale
     */
    public function load(TranslationKey $translation, ?string $locale = null): TranslationKey;
}
