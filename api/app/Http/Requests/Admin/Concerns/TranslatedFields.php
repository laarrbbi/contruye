<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Support\Course\CourseTranslation;

/**
 * A text the admin writes in every supported language: the authored one
 * (Spanish) with its own rules, the others optional, and the localized*
 * accessors fall back to Spanish where one is empty.
 *
 * A text of the instructor's package in a language its translation files hold
 * (traducciones/) is theirs: CourseTranslationSeeder loads them at every
 * deploy, so a translation written here would be lost at the next. The admin
 * reads it (the resources' `locales_from_files`) and corrects the file.
 */
trait TranslatedFields
{
    /**
     * @param  list<mixed>  $authored  the Spanish text's rules
     * @param  list<mixed>  $translation  every other language's
     * @return array<string, list<mixed>>
     */
    protected function translated(string $field, array $authored, array $translation, bool $fromPackage = false): array
    {
        $files = $fromPackage ? CourseTranslation::available() : [];
        $rules = [];
        foreach (config('locales.supported') as $locale) {
            $rules["{$field}_{$locale}"] = match (true) {
                $locale === config('locales.default') => $authored,
                // Refused with a text; left out when empty, so that a form
                // sending the field blank never clears the file's text.
                in_array($locale, $files, true) => ['prohibited', 'exclude'],
                default => $translation,
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.prohibited' => __('This translation of the instructor\'s course comes from its translation files, loaded at every deploy: a correction goes in the file.'),
        ];
    }
}
