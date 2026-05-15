<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTranslationRequest extends FormRequest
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
        $normalizedTranslations = null;

        if (is_array($translations)) {
            $normalizedTranslations = [];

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

        $merge = [];

        if ($normalizedTranslations !== null) {
            $merge['translations'] = $normalizedTranslations;
        }

        if ($normalizedTags !== null) {
            $merge['tags'] = $normalizedTags;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<\Illuminate\Contracts\Validation\ValidationRule|string>>
     */
    public function rules(): array
    {
        $routeTranslation = $this->route('translation');
        $translationId = is_object($routeTranslation) && method_exists($routeTranslation, 'getKey')
            ? $routeTranslation->getKey()
            : $routeTranslation;

        return [
            'key' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('translation_keys', 'key')->ignore($translationId)],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:100'],
            'translations' => ['sometimes', 'array', 'min:1'],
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
                if (! $this->has('key') && ! $this->has('tags') && ! $this->has('translations')) {
                    $validator->errors()->add('request', 'At least one of key, tags, or translations must be provided.');
                }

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
