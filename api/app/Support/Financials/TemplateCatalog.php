<?php

namespace App\Support\Financials;

use App\Support\Course\CourseSource;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

/**
 * The course's calculation templates, as the package describes them:
 * - the professional template (plantilla/, the Financials extra);
 * - the five small ones included in the course (plantillas_pequenas/), each
 *   in its module: Plantilla 1 in module 1, 2 in 2, 3 in 5, 4 in 7, 5 in 8;
 * - the professional's own two in Module 1 (indice.json, plantillas_del_profesional):
 *   the land management database, a download, and the plot's «números gordos»,
 *   a calculator like the small ones but with no legal parameters to apply.
 *
 * Each has a dictionary of input cells (entradas.json): the only cells a user
 * writes, with their type. inputs() holds a user's values to it.
 */
final class TemplateCatalog
{
    private const BASE = '2_plantilla_financiera';

    private const MAX_CELLS = 400;

    /**
     * Excel's dates as the engine reads them (1900 system): from 1 March 1900,
     * before which the 1900 system counts a 29 February that never was and
     * the engine's serial is not Excel's, to 31 December 9999, Excel's last.
     * 0 is the template's own «no date».
     */
    private const FIRST_DATE = 61;

    private const LAST_DATE = 2958465;

    public function __construct(private readonly CourseSource $source) {}

    public static function fromConfig(): self
    {
        return new self(CourseSource::fromConfig());
    }

    /** @return array<string, mixed> */
    public function professionalDictionary(): array
    {
        return $this->source->json(self::BASE.'/plantilla/entradas.json');
    }

    public function professionalWorkbook(): string
    {
        return $this->source->path(self::BASE.'/excel_corregido/PLANTILLA_LIBRE_corregida.xlsx');
    }

    /** @return array<string, mixed> */
    public function professionalExample(): array
    {
        return $this->source->json(self::BASE.'/pruebas/escenario_24_viviendas.json');
    }

    /**
     * The example of the professional's feasibility guide (22 homes), as the
     * package passes it to the template's inputs, without Datos de Partida
     * D133 and D154: in the corrected template they are legal parameters.
     *
     * @return array<string, array<string, int|float|string>>
     */
    public function professionalGuideExample(): array
    {
        $example = $this->source->json(self::BASE.'/pruebas/escenario_guia_profesional.json');
        unset($example['Datos de Partida']['D133'], $example['Datos de Partida']['D154']);

        // A choice from a list as the dictionary spells it: the guide writes
        // «BLOQUE» where the list says «bloque» (D121). Excel and the engine
        // compare texts without case, so no amount changes; only the two cells
        // that repeat the word (3ª Construcción S30 and AI31) read it in lower case.
        foreach ($this->professionalDictionary()['entradas'] as $input) {
            $value = $example[$input['hoja']][$input['celda']] ?? null;
            if (is_string($value) && str_starts_with($input['tipo'], 'lista:')) {
                $options = $input['opciones'] ?? explode('/', trim(substr($input['tipo'], 6)));
                foreach ($options as $option) {
                    if (mb_strtolower($option) === mb_strtolower($value)) {
                        $example[$input['hoja']][$input['celda']] = $option;
                    }
                }
            }
        }

        return $example;
    }

    /** The professional's feasibility guide over the corrected template: the extra's. */
    public function professionalGuideWorkbook(): string
    {
        return $this->source->path(self::BASE.'/excel_corregido/Guia_Analisis_de_Viabilidad_corregida.xlsx');
    }

    /**
     * The professional's templates included in the course, by id: title, the
     * module (by its order) and lesson they go with, their Excel file and,
     * for the one with a calculator, its template and dictionary.
     *
     * @return array<string, array{id: string, title: string, module_order: int, lesson: string, excel: string, template: string|null, inputs: string|null, use: string}>
     */
    public function professionals(): array
    {
        $templates = [];
        foreach ($this->source->json(self::BASE.'/plantillas_pequenas/indice.json')['plantillas_del_profesional'] ?? [] as $entry) {
            preg_match('/Módulo (\d+)/u', $entry['modulo'], $module);
            $templates[$entry['id']] = [
                'id' => $entry['id'],
                'title' => $entry['titulo'],
                'module_order' => (int) $module[1],
                'lesson' => (string) $entry['leccion'],
                'excel' => $entry['excel'],
                'template' => $entry['plantilla'],
                'inputs' => $entry['entradas'],
                'use' => (string) ($entry['uso'] ?? ''),
            ];
        }

        return $templates;
    }

    /**
     * A template with a calculator, by its key: a small one by its number
     * ('1' to '5'), or one of the professional's by its id. Null for a key
     * the package does not have, or for a template that is a download only.
     *
     * @return array{key: string, number: int|null, title: string, module_order: int, excel: string, template: string, inputs: string}|null
     */
    public function calculator(string $key): ?array
    {
        if (ctype_digit($key)) {
            $small = $this->small()[(int) $key] ?? null;

            return $small === null ? null : [
                'key' => $key,
                'number' => $small['number'],
                'title' => $small['title'],
                'module_order' => $small['module_order'],
                'excel' => $small['excel'],
                'template' => $small['template'],
                'inputs' => $small['inputs'],
            ];
        }

        $professional = $this->professionals()[$key] ?? null;

        return $professional === null || $professional['template'] === null ? null : [
            'key' => $key,
            'number' => null,
            'title' => $professional['title'],
            'module_order' => $professional['module_order'],
            'excel' => $professional['excel'],
            'template' => $professional['template'],
            'inputs' => (string) $professional['inputs'],
        ];
    }

    /**
     * @param  array{inputs: string}  $calculator
     * @return array<string, mixed>
     */
    public function calculatorDictionary(array $calculator): array
    {
        return $this->source->json(self::BASE.'/plantillas_pequenas/'.$calculator['inputs']);
    }

    /**
     * A calculator's template as the package delivers it: its sheets, cells and formulas.
     *
     * @param  array{template: string}  $calculator
     * @return array<string, mixed>
     */
    public function calculatorTemplate(array $calculator): array
    {
        return $this->source->json(self::BASE.'/plantillas_pequenas/'.$calculator['template']);
    }

    /** @param  array{excel: string}  $calculator */
    public function calculatorWorkbook(array $calculator): string
    {
        return $this->source->path(self::BASE.'/plantillas_pequenas/'.$calculator['excel']);
    }

    /**
     * Whether a calculator's template carries the «Parámetros legales» sheet
     * (the five small ones do; the professional's «números gordos» has no taxes).
     *
     * @param  array{template: string}  $calculator
     */
    public function calculatorHasLegalSheet(array $calculator): bool
    {
        $sheet = $this->source->json(self::BASE.'/plantilla/parametros_legales.json')['hoja'];

        return collect($this->source->json(self::BASE.'/plantillas_pequenas/'.$calculator['template'])['hojas'])
            ->contains(fn (array $h) => $h['nombre'] === $sheet);
    }

    /**
     * The five small templates, by number: title, the module (by its order) it belongs to, its files.
     *
     * @return array<int, array{number: int, title: string, module_order: int, module_label: string, excel: string, template: string, inputs: string}>
     */
    public function small(): array
    {
        $templates = [];
        foreach ($this->source->json(self::BASE.'/plantillas_pequenas/indice.json')['plantillas'] as $entry) {
            preg_match('/Módulo (\d+)/u', $entry['modulo'], $module);
            $templates[(int) $entry['numero']] = [
                'number' => (int) $entry['numero'],
                'title' => $entry['titulo'],
                'module_order' => (int) $module[1],
                'module_label' => $entry['modulo'],
                'excel' => $entry['excel'],
                'template' => $entry['plantilla'],
                'inputs' => $entry['entradas'],
            ];
        }

        return $templates;
    }

    /** @return array<string, mixed> */
    public function smallDictionary(int $number): array
    {
        return $this->source->json(self::BASE.'/plantillas_pequenas/'.$this->small()[$number]['inputs']);
    }

    /** @return array<string, mixed> the template as the package delivers it: its sheets, cells and formulas */
    public function smallTemplate(int $number): array
    {
        return $this->source->json(self::BASE.'/plantillas_pequenas/'.$this->small()[$number]['template']);
    }

    public function smallWorkbook(int $number): string
    {
        return $this->source->path(self::BASE.'/plantillas_pequenas/'.$this->small()[$number]['excel']);
    }

    /**
     * The cells of the «Parámetros legales» sheet, as the package maps them:
     * parameter code => cell, and community => [itp cell, ajd cell].
     *
     * @return array{parameters: array<string, string>, regions: array<string, array{itp: string, ajd: string}>, sheet: string}
     */
    public function legalCells(): array
    {
        $legal = $this->source->json(self::BASE.'/plantilla/parametros_legales.json');

        return [
            'sheet' => $legal['hoja'],
            'parameters' => array_column($legal['parametros'], 'celda', 'codigo'),
            'regions' => array_combine(
                array_column($legal['comunidades'], 'nombre'),
                array_map(fn (array $c) => ['itp' => $c['celda_itp'], 'ajd' => $c['celda_ajd']], $legal['comunidades']),
            ),
        ];
    }

    /**
     * A user's values held to a template's dictionary: only its input cells,
     * each of its type. An empty figure, date or choice is dropped (the cell
     * keeps the template's default, or the admin's reference value); a text
     * sent empty empties its cell, as clearing it in Excel does: a chapter's
     * name the student removed once came back in their Excel as the example's.
     * A cell that is not sent keeps the template's, whatever its type. Dates
     * stay as written; toWorkbook() turns them into Excel serials.
     *
     * @param  array<string, mixed>  $dictionary
     * @return array<string, array<string, int|float|string>>
     */
    public function inputs(array $dictionary, mixed $values, string $field): array
    {
        $fail = fn () => throw ValidationException::withMessages([$field => [__('The inputs do not match the financial template.')]]);

        if (! is_array($values)) {
            $fail();
        }

        $inputs = [];
        foreach ($dictionary['entradas'] as $input) {
            $inputs[$input['hoja']][$input['celda']] = $input;
        }

        $clean = [];
        $count = 0;
        foreach ($values as $sheet => $cells) {
            if (! is_string($sheet) || ! isset($inputs[$sheet]) || ! is_array($cells)) {
                $fail();
            }

            foreach ($cells as $cell => $value) {
                $input = is_string($cell) ? ($inputs[$sheet][$cell] ?? null) : null;
                if ($input === null || ++$count > self::MAX_CELLS) {
                    $fail();
                }
                if ($value === null || $value === '') {
                    // The request arrives with '' already turned into null.
                    if ($input['tipo'] === 'texto') {
                        $clean[$sheet][$cell] = '';
                    }

                    continue;
                }
                if (! $this->fits($input, $value)) {
                    throw ValidationException::withMessages([$field => [__('The value of :cell is not valid.', ['cell' => "{$sheet}!{$cell}"])]]);
                }
                $clean[$sheet][$cell] = $value;
            }
        }

        return $clean;
    }

    /**
     * Inputs as the workbook stores them: dates as Excel serial numbers.
     *
     * @param  array<string, mixed>  $dictionary
     * @param  array<string, array<string, int|float|string>>  $values
     * @return array<string, array<string, int|float|string>>
     */
    public function toWorkbook(array $dictionary, array $values): array
    {
        $dates = [];
        foreach ($dictionary['entradas'] as $input) {
            if ($input['tipo'] === 'fecha') {
                $dates[$input['hoja']][$input['celda']] = true;
            }
        }

        foreach ($values as $sheet => $cells) {
            foreach ($cells as $cell => $value) {
                if (isset($dates[$sheet][$cell]) && is_string($value)) {
                    $values[$sheet][$cell] = self::serial($value);
                }
            }
        }

        return $values;
    }

    /** @param  array<string, mixed>  $input */
    private function fits(array $input, mixed $value): bool
    {
        $type = $input['tipo'];

        return match (true) {
            $type === 'numero', $type === 'porcentaje' => is_int($value) || (is_float($value) && is_finite($value)),
            $type === 'fecha' => $value === 0 || self::inExcel(is_string($value) ? self::serial($value) : $value),
            $type === 'SI/NO' => $value === 'SI' || $value === 'NO',
            str_starts_with($type, 'lista:') => is_string($value) && in_array($value, $input['opciones'] ?? explode('/', trim(substr($type, 6))), true),
            // A text the Excel file can hold: a control character once made its download fail.
            default => is_string($value) && mb_strlen($value) <= 120 && preg_match(XlsxFiller::NOT_IN_A_WORKBOOK, $value) === 0,
        };
    }

    /** A serial within Excel's dates, as the engine reads them. */
    private static function inExcel(mixed $serial): bool
    {
        return is_int($serial) && $serial >= self::FIRST_DATE && $serial <= self::LAST_DATE;
    }

    /** 'YYYY-MM-DD' or 'dd/mm/yyyy' as an Excel serial (1900 system, as the engine reads it). */
    public static function serial(string $date): ?int
    {
        foreach (['!Y-m-d', '!d/m/Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $date, new DateTimeZone('UTC'));
            if ($parsed !== false && $parsed->format(str_replace('!', '', $format)) === $date) {
                $epoch = new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC'));

                // Signed: a date before the epoch is a negative serial, as the engine reads it.
                return intdiv($parsed->getTimestamp() - $epoch->getTimestamp(), 86400);
            }
        }

        return null;
    }
}
