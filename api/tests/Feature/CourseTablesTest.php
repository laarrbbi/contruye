<?php

use App\Models\Course;
use App\Models\Module;
use App\Support\Course\CourseTables;
use Database\Seeders\CourseTranslationSeeder;
use Database\Seeders\CurriculumV2Seeder;

/*
 * The course's own tables, read back from the stored course text: «Las 12
 * fases» of the introduction and a module's «Dónde ir», cell for cell as the
 * package writes them.
 */

function courseFile(string $pattern): string
{
    $files = glob(rtrim((string) config('curso.path'), '/').'/1_contenido/modulos/'.$pattern);

    return $files === [] ? '' : (string) file_get_contents($files[0]);
}

it('reads «Las 12 fases» as the introduction writes them', function () {
    $this->seed([CurriculumV2Seeder::class, CourseTranslationSeeder::class]);
    $course = Course::query()->firstOrFail();
    $introduction = courseFile('00_*.md');

    $phases = CourseTables::phases($course);
    expect(array_keys($phases))->toBe(range(1, 12))
        ->and($phases[1]['name'])->toBe('Solar')
        ->and($phases[12]['name'])->toBe('Postventa y cierre');
    foreach ($phases as $number => $phase) {
        expect($introduction)->toContain("| {$number} | {$phase['name']} | {$phase['outcome']} |");
    }

    // Every translated introduction gives the same twelve, in its language
    // (Cyrillic and Arabic letters carry the byte a non-Unicode \R splits on).
    foreach (['en', 'fr', 'ar', 'ru', 'uk'] as $locale) {
        $translated = CourseTables::phases($course, $locale);
        expect(array_keys($translated))->toBe(range(1, 12), "«Las 12 fases» in {$locale}")
            ->and($translated[1]['name'])->not->toBe('Solar', "«Las 12 fases» in {$locale} is the translation");
    }
});

it('reads a module\'s «Dónde ir» rows, numbered as they stand', function () {
    $this->seed(CurriculumV2Seeder::class);
    $one = Module::query()->where('order', 1)->firstOrFail();
    $text = courseFile('01_*.md');

    $rows = CourseTables::whereToGo($one);
    expect($rows)->not->toBeEmpty()->and(array_key_first($rows))->toBe(1);
    foreach ($rows as $row) {
        expect($text)->toContain("| {$row['institution']} | {$row['ask']} | {$row['get']} | {$row['plazo']} |");
    }
    expect($rows[1]['ask'])->toBe('Nota simple de la finca')
        ->and($rows[1]['labels'])->toBe(['ask' => 'Qué pides', 'get' => 'Qué te dan', 'plazo' => 'Plazo / coste orientativo']);
});

it('reads every module\'s «Dónde ir» whole, each cell under its own column', function () {
    $this->seed(CurriculumV2Seeder::class);

    // The tables do not all have the same columns: Module 6 says what you ask for and when.
    $six = CourseTables::whereToGo(Module::query()->where('order', 6)->firstOrFail());
    expect($six)->toHaveCount(6)
        ->and($six[3])->toBe([
            'institution' => '**Servicio de Industria de la CCAA**',
            'ask' => 'Registro de las instalaciones (electricidad, térmicas, PCI, ascensores)',
            'get' => null,
            'plazo' => 'Al terminar cada instalación',
            'labels' => ['ask' => 'Qué pides', 'get' => null, 'plazo' => 'Cuándo'],
        ]);

    // No row and no cell of any module's table is lost.
    foreach (range(1, 12) as $order) {
        $text = courseFile(sprintf('%02d', $order).'_*.md');
        preg_match('/^## Dónde ir\R(.*?)(?=^## |\z)/msu', $text, $section);
        $lines = array_values(array_filter(preg_split('/\R/u', $section[1] ?? ''), fn (string $line) => str_starts_with($line, '|')));
        $header = array_map('trim', explode('|', trim($lines[0] ?? '', "| \t")));
        expect(count($header))->toBeGreaterThanOrEqual(2, "Módulo {$order} has a «Dónde ir» table");

        $rows = CourseTables::whereToGo(Module::query()->where('order', $order)->firstOrFail());
        expect($rows)->toHaveCount(count($lines) - 2, "Módulo {$order}: every row of «Dónde ir»");
        foreach ($rows as $row) {
            $cells = array_filter([$row['institution'], $row['ask'], $row['get'], $row['plazo']], fn (?string $cell) => $cell !== null);
            expect($cells)->toHaveCount(count($header), "Módulo {$order}: a column of «Dónde ir» is not read")
                ->and($text)->toContain('| '.implode(' | ', $cells).' |');
            // Each cell under the heading its column has in the table.
            expect(array_values(array_filter($row['labels'])))->toBe(array_slice($header, 1));
        }
    }
});
