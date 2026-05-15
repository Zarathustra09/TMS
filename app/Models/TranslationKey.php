<?php

namespace App\Models;

use Database\Factories\TranslationKeyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TranslationKey extends Model
{
    /** @use HasFactory<TranslationKeyFactory> */
    use HasFactory;

    protected $fillable = [
        'key',
    ];

    /**
     * @return BelongsToMany<TranslationTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(TranslationTag::class, 'translation_key_tag');
    }

    /**
     * @return HasMany<TranslationText, $this>
     */
    public function texts(): HasMany
    {
        return $this->hasMany(TranslationText::class);
    }
}
