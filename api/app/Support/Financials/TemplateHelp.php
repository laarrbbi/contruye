<?php

namespace App\Support\Financials;

use Illuminate\Support\Facades\Lang;

/**
 * The «?» beside each value of a template: what the value is, for someone
 * who has never built anything, and Nicolás's own figure for it.
 *
 * The words are ours (lang/<locale>/template_help.php), shown beside the
 * template and never inside it: no label, formula or value of the instructor's
 * changes. The example is the course's: each {B5} in it is that cell of
 * Nicolás's run of the template (config/assistant_examples.php, the figures
 * the lessons quote), written as the course writes it, and the lesson that
 * tells it travels with the text (config/template_help.php).
 *
 * It is course material: served with the template, behind its module's gate.
 */
final class TemplateHelp
{
    private const SOURCE = 'es';

    private ?TemplateCatalog $catalog = null;

    /**
     * The explanations of a calculator's values, in the reader's language
     * (Spanish where a language does not have them all, and it says which).
     * Null for a calculator with none.
     *
     * @return array{idioma: string, celdas: array<string, array{que: string, ejemplo: string|null, leccion: string|null}>}|null
     */
    public function calculator(string $key, string $locale): ?array
    {
        $cells = config("template_help.calculators.{$key}");
        if (! is_array($cells) || $cells === []) {
            return null;
        }

        $language = $this->complete($key, $cells, $locale) ? $locale : self::SOURCE;
        $texts = $this->texts($key, $language);
        $figures = $this->figures($key);

        $help = [];
        foreach ($cells as $cell => $lesson) {
            $example = trim((string) ($texts[$cell]['example'] ?? ''));
            $help[$cell] = [
                'que' => (string) ($texts[$cell]['what'] ?? ''),
                'ejemplo' => $example === '' ? null : $this->resolve($example, $figures),
                'leccion' => $example === '' ? null : (string) $lesson,
            ];
        }

        return ['idioma' => $language, 'celdas' => $help];
    }

    /**
     * The words of a calculator in a language, as written: {B5} still in them.
     *
     * @return array<string, array{what?: string, example?: string}>
     */
    public function texts(string $key, string $locale): array
    {
        $texts = Lang::get("template_help.calculators.{$key}", [], $locale, false);

        return is_array($texts) ? $texts : [];
    }

    /**
     * Nicolás's run of a calculator, cell by cell, as the course writes each
     * figure: what he types («71.392,05», «0,5 %», «NO»; a cell he leaves as
     * the template brings it has the template's value) and what comes out, in
     * the lessons' own words («6.425,28 €»).
     *
     * @return array<string, string>
     */
    public function figures(string $key): array
    {
        $catalog = $this->catalog ??= TemplateCatalog::fromConfig();
        $template = $catalog->calculator($key);
        $example = config("assistant_examples.templates.{$key}");
        if ($template === null || ! is_array($example)) {
            return [];
        }

        $figures = [];
        foreach ($catalog->calculatorDictionary($template)['entradas'] as $input) {
            $value = $example['inputs'][$input['celda']] ?? $input['defecto'] ?? null;
            $figures[$input['celda']] = $this->written($value, (string) $input['tipo'], (string) ($input['unidad'] ?? ''));
        }
        foreach ($example['results'] ?? [] as $cell => $figure) {
            $figures[$cell] = (string) $figure;
        }

        return $figures;
    }

    /** Every {B5} of a text, replaced by that cell of Nicolás's run; one the run does not have stays, for the test to find. */
    public function resolve(string $text, array $figures): string
    {
        return (string) preg_replace_callback(
            '/\{([A-Z]{1,2}\d{1,3})\}/',
            fn (array $match) => $figures[$match[1]] ?? $match[0],
            $text,
        );
    }

    /** Whether a language explains every cell of a calculator, example included. */
    private function complete(string $key, array $cells, string $locale): bool
    {
        if ($locale === self::SOURCE) {
            return true;
        }

        $texts = $this->texts($key, $locale);
        $source = $this->texts($key, self::SOURCE);
        foreach (array_keys($cells) as $cell) {
            if (trim((string) ($texts[$cell]['what'] ?? '')) === '') {
                return false;
            }
            if (trim((string) ($source[$cell]['example'] ?? '')) !== '' && trim((string) ($texts[$cell]['example'] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * A value Nicolás types, as the course writes it: a share as «0,5 %», an
     * amount in euros with its cents («2.606,50») unless it is whole
     * («3.000»), any other number with the decimals it has («1.586,49», «1,5»).
     */
    private function written(mixed $value, string $type, string $unit): string
    {
        if (is_bool($value) || $value === null) {
            return '';
        }
        if (! is_int($value) && ! is_float($value)) {
            return trim((string) $value);
        }
        if (str_contains($type, 'porcentaje')) {
            return rtrim(rtrim(number_format($value * 100, 3, ',', '.'), '0'), ',').' %';
        }
        if (floor($value) == $value) {
            return number_format($value, 0, ',', '.');
        }
        if (str_starts_with($unit, '€')) {
            return number_format($value, 2, ',', '.');
        }

        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
