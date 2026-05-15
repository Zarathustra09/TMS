<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTranslationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $translations = $this->input('translations');
        $normalizedTranslations = [];

        if (is_array($translations)) {
            foreach ($translations as $locale => $content) {
                $normalizedLocale = str_replace('_', '-', strtolower(trim((string) $locale)));
                $normalizedTranslations[$normalizedLocale] = $content;
            }
        }

        $tags = $this->input('tags');
        $normalizedTags = null;

        if (is_array($tags)) {
            $normalizedTags = collect($tags)
                ->filter(fn ($tag): bool => is_string($tag) && trim($tag) !== '')
                ->map(fn (string $tag): string => strtolower(trim($tag)))
                ->unique()
                ->values()
                ->all();
        }

        $this->merge([
            'translations' => $normalizedTranslations ?: $translations,
            'tags' => $normalizedTags ?? $tags,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:255', 'unique:translation_keys,key'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:100'],
            'translations' => ['required', 'array', 'min:1'],
            'translations.*' => ['required', 'string'],
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $translations = $this->input('translations', []);

                if (! is_array($translations)) {
                    return;
                }

                foreach (array_keys($translations) as $locale) {
                    if (! preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $locale)) {
                        $validator->errors()->add('translations', "Invalid locale format [{$locale}].");
                    }
                }
            },
        ];
    }
}
