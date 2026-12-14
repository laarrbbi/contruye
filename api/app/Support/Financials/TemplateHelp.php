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
 * The professional template (Financials, the extra) has no Nicolás: an input's
 * example is the value the package's 24-home example gives it (the one the
 * page loads), and the rows of its cost summary are read with the
 * professional's real example of Lesson F.3. The notes the professional left
 * on the cells of his guide that say how he sets a date or a term go with the
 * «?», word for word and in his Spanish.
 *
 * It is course material: served with the template, behind its module's gate.
 */
final class TemplateHelp
{
    private const SOURCE = 'es';

    /** What stands in a text for the value the 24-home example gives a cell. */
    private const VALUE = '{valor}';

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
     * The «?» of the professional template, in the reader's language (Spanish
     * where a language does not have it all, and it says which).
     *
     * `celdas`, by «sheet!cell»: the texts that explain the input (keys of
     * `textos`, read in order), what the 24-home example gives it, the lesson
     * that explains its block and, where there is one, the professional's own
     * note. `resumen`, by the row's name: what the row adds up and, from
     * Lesson F.3, the professional's real example.
     *
     * @param  list<array<string, mixed>>  $inputs  the dictionary's inputs, each default as the student sees it
     * @param  array<string, array<string, mixed>>  $example  the 24-home example: sheet → cell → value
     * @return array{idioma: string, textos: array<string, string>, celdas: array<string, array{que: list<string>, ejemplo: string, leccion: string, nota?: string}>, resumen: array<string, array{que: string, ejemplo: string|null, leccion: string}>}
     */
    public function professional(array $inputs, array $example, string $locale): array
    {
        $language = $this->professionalComplete($locale) ? $locale : self::SOURCE;
        $texts = $this->professionalTexts($language);
        $explained = (array) config('template_help.professional.inputs');
        $notes = (array) config('template_help.professional.notes');
        $rightToLeft = in_array($language, (array) config('locales.rtl'), true);

        $used = [];
        $cells = [];
        foreach ($inputs as $input) {
            $entry = $explained[$input['hoja']][$input['celda']] ?? null;
            if (! is_array($entry)) {
                continue;
            }

            $keys = array_slice($entry, 1);
            $used += array_fill_keys($keys, true);
            $note = $notes[$input['hoja']][$input['celda']] ?? null;
            $cells[$input['hoja'].'!'.$input['celda']] = [
                'que' => $keys,
                'ejemplo' => $this->exampleLine($input, $example, (array) ($texts['example'] ?? []), $rightToLeft),
                'leccion' => (string) $entry[0],
                ...($note === null ? [] : ['nota' => (string) $note]),
            ];
        }

        $rows = [];
        $closing = trim((string) ($texts['results']['note'] ?? ''));
        foreach ((array) config('template_help.professional.results') as $row => [$lesson, $slug]) {
            $own = trim((string) ($texts['results'][$slug]['example'] ?? ''));
            $rows[$row] = [
                'que' => (string) ($texts['results'][$slug]['what'] ?? ''),
                'ejemplo' => $own === '' ? null : trim($own.' '.$closing),
                'leccion' => (string) $lesson,
            ];
        }

        return [
            'idioma' => $language,
            'textos' => array_map('strval', array_intersect_key((array) ($texts['inputs'] ?? []), $used)),
            'celdas' => $cells,
            'resumen' => $rows,
        ];
    }

    /**
     * The words of the professional template in a language, as written.
     *
     * @return array{example?: array<string, string>, inputs?: array<string, string>, results?: array<string, mixed>}
     */
    public function professionalTexts(string $locale): array
    {
        $texts = Lang::get('template_help.professional', [], $locale, false);

        return is_array($texts) ? $texts : [];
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

    /** Whether a language has every text of the professional template: each explanation, the example's wordings, each row of the summary. */
    private function professionalComplete(string $locale): bool
    {
        if ($locale === self::SOURCE) {
            return true;
        }

        $texts = $this->professionalTexts($locale);
        $source = $this->professionalTexts(self::SOURCE);
        $missing = fn (mixed $text): bool => trim((string) $text) === '';

        foreach (array_keys((array) ($source['inputs'] ?? [])) as $key) {
            if ($missing($texts['inputs'][$key] ?? '')) {
                return false;
            }
        }
        foreach (array_keys((array) ($source['example'] ?? [])) as $key) {
            if ($missing($texts['example'][$key] ?? '')) {
                return false;
            }
        }
        foreach ((array) ($source['results'] ?? []) as $slug => $parts) {
            if (! is_array($parts)) {
                // The line that closes every example of the summary.
                if ($missing($texts['results'][$slug] ?? '')) {
                    return false;
                }

                continue;
            }
            if ($missing($texts['results'][$slug]['what'] ?? '')) {
                return false;
            }
            if (! $missing($parts['example'] ?? '') && $missing($texts['results'][$slug]['example'] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the 24-home example does with an input: the value it types; or,
     * where it leaves the cell alone, the template's own value, its formula,
     * or nothing.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, array<string, mixed>>  $example
     * @param  array<string, string>  $wordings
     */
    private function exampleLine(array $input, array $example, array $wordings, bool $rightToLeft = false): string
    {
        $typed = $example[$input['hoja']] ?? [];
        if (array_key_exists($input['celda'], $typed)) {
            return str_replace(self::VALUE, $this->shown($typed[$input['celda']], $input, $rightToLeft), (string) ($wordings['set'] ?? ''));
        }
        if (($input['defecto_es_formula'] ?? false) === true) {
            return (string) ($wordings['formula'] ?? '');
        }

        $default = $input['defecto'] ?? null;
        if ($default === null || $default === '' || $default === 0 || $default === 0.0) {
            return (string) ($wordings['empty'] ?? '');
        }

        return str_replace(self::VALUE, $this->shown($default, $input, $rightToLeft), (string) ($wordings['default'] ?? ''));
    }

    /**
     * A value of the professional template as its form shows it: a date
     * dd/mm/aaaa; a percentage as the fraction that is typed, with what it
     * means («0,04 (4 %)»); an amount or an area with its unit («1.300.000 €»,
     * «100 m²»); a count as it is; a choice or a text between «».
     *
     * In a sentence written right to left the text goes between the marks
     * that keep it in its own order (U+2066 … U+2069): without them the dot
     * that ends «Cooperativa, s. Coop.» is drawn before its first letter. A
     * figure needs none: it reads with the sentence, as in the course's text.
     *
     * @param  array<string, mixed>  $input
     */
    private function shown(mixed $value, array $input, bool $rightToLeft = false): string
    {
        $type = (string) ($input['tipo'] ?? '');
        if (! is_int($value) && ! is_float($value)) {
            $text = trim((string) $value);

            return '«'.($rightToLeft ? "\u{2066}{$text}\u{2069}" : $text).'»';
        }
        if ($type === 'fecha') {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('d/m/Y');
        }

        $number = fn (float|int $n): string => str_contains($plain = number_format($n, 6, ',', '.'), ',') ? rtrim(rtrim($plain, '0'), ',') : $plain;
        if ($type === 'porcentaje') {
            return $value == 0 ? '0' : $number($value).' ('.$number($value * 100).' %)';
        }

        $unit = trim((string) ($input['unidad'] ?? ''));
        $symbol = match (true) {
            str_starts_with($unit, '€/m²') => ' €/m²',
            str_starts_with($unit, '€') => ' €',
            $unit === 'm²' => ' m²',
            default => '',
        };

        return $number($value).$symbol;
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
