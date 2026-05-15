<?php

namespace App\Contracts;

use App\Models\TranslationKey;

interface TranslationWriterInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): TranslationKey;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(TranslationKey $translation, array $payload): TranslationKey;
}
