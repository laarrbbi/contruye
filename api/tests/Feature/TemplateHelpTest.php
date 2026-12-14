<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\User;
use App\Support\Course\CourseSource;
use App\Support\Course\CourseTranslation;
use App\Support\Financials\TemplateCatalog;
use App\Support\Financials\TemplateHelp;
use Illuminate\Support\Facades\Lang;

/*
 * The «?» beside each value of a template (TemplateHelp): what the value is,
 * for someone who has never built anything, and Nicolás's own figure for it.
 * Every input and every result has one; the words are ours and carry no rate
 * or amount of their own; the example quotes only figures its lesson gives;
 * and it travels with the template, behind its module's gate, in the reader's
 * language: every language says the same, with the same figures.
 */

/** The calculators of the package, by key: '1' to '5' and the professional's «números gordos». */
function helpCalculators(): array
{
    $catalog = TemplateCatalog::fromConfig();

    return [
        ...array_map('strval', array_keys($catalog->small())),
        ...array_keys(array_filter($catalog->professionals(), fn (array $template) => $template['template'] !== null)),
    ];
}

/** The text of each lesson of the package, by its number («1.4»). */
function helpLessons(): array
{
    $lessons = [];
    foreach (CourseSource::fromConfig()->modules() as $module) {
        foreach ($module['lessons'] as $lesson) {
            if (preg_match('/^Lección (\d+\.\d+)/u', $lesson['title'], $m) === 1) {
                $lessons[$m[1]] = str_replace("\u{A0}", ' ', $lesson['content']);
            }
        }
    }

    return $lessons;
}

/** The figures a text quotes, as written: «71.392,05», «9», «2.606,50». */
function helpFigures(string $text): array
{
    preg_match_all('/\d[\d.]*(?:,\d+)?/u', $text, $matches);
    $figures = array_map(fn (string $figure) => rtrim($figure, '.'), $matches[0]);
    sort($figures);

    return $figures;
}

/** A student who owns one module of a course with the modules the templates belong to. */
function helpStudent(int $order): array
{
    $course = Course::factory()->create(['status' => 'published', 'slug' => 'promocion-inmobiliaria-espana', 'price_eur' => 490]);
    $modules = collect(range(1, 8))->mapWithKeys(fn (int $n) => [$n => Module::factory()->create(['course_id' => $course->id, 'order' => $n, 'price_eur' => 49])]);
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $modules[$order]->id]);

    return [$course, $student];
}

it('explains every value of every calculator: each input and each result, or the column it stands in', function () {
    $catalog = TemplateCatalog::fromConfig();
    expect(array_map('strval', array_keys(config('template_help.calculators'))))->toEqualCanonicalizing(helpCalculators());

    foreach (helpCalculators() as $key) {
        $calculator = $catalog->calculator($key);
        $cells = $catalog->calculatorTemplate($calculator)['hojas'][0]['celdas'];
        $inputs = array_column($catalog->calculatorDictionary($calculator)['entradas'], 'celda');
        $results = array_keys(array_filter($cells, fn (array $cell) => isset($cell['f'])));
        $explained = config("template_help.calculators.{$key}");

        // The heading of a table's column: the first text above a value that is neither typed nor calculated.
        $heading = function (string $address) use ($cells, $inputs): ?string {
            preg_match('/^([A-Z]+)(\d+)$/', $address, $m);
            for ($row = (int) $m[2] - 1; $row >= 1; $row--) {
                $above = $cells[$m[1].$row] ?? null;
                if ($above !== null && ! isset($above['f']) && is_string($above['v'] ?? null) && ! in_array($m[1].$row, $inputs, true)) {
                    return $m[1].$row;
                }
            }

            return null;
        };

        foreach ([...$inputs, ...$results] as $address) {
            $own = array_key_exists($address, $explained) ? $address : $heading($address);
            expect($own !== null && array_key_exists($own, $explained))
                ->toBeTrue("Plantilla {$key}: {$address} has no «?», nor has the heading of its column");
        }

        // And nothing is explained that the template does not have.
        foreach (array_keys($explained) as $address) {
            expect($cells)->toHaveKey($address);
        }
    }
});

it('says what each value is in words of ours, with no rate or amount of its own', function () {
    $help = new TemplateHelp;

    foreach (helpCalculators() as $key) {
        $texts = $help->texts($key, 'es');
        expect(array_keys($texts))->toEqualCanonicalizing(array_keys(config("template_help.calculators.{$key}")));

        foreach ($texts as $cell => $text) {
            expect(trim($text['what'] ?? ''))->not->toBe('', "Plantilla {$key} {$cell}: no explanation")
                ->and(trim($text['example'] ?? ''))->not->toBe('', "Plantilla {$key} {$cell}: no example")
                // A legal figure is the template's or the lesson's, never ours.
                ->and(preg_match('/\d[\d.,]*\s*(%|€)/u', $text['what']))->toBe(0, "Plantilla {$key} {$cell}: a figure in the explanation")
                ->and($text['what'])->not->toContain('{');
        }
    }
});

it('quotes in each example only what its lesson tells of Nicolás', function () {
    $help = new TemplateHelp;
    $lessons = helpLessons();

    foreach (helpCalculators() as $key) {
        $data = $help->calculator($key, 'es');
        expect($data['idioma'])->toBe('es');

        foreach ($data['celdas'] as $cell => $text) {
            expect($lessons)->toHaveKey($text['leccion'])
                // Every {B5} is a cell of his run of the template.
                ->and($text['ejemplo'])->not->toContain('{');

            foreach (helpFigures($text['ejemplo']) as $figure) {
                $found = preg_match('/(?<![\d.,])'.preg_quote($figure, '/').'(?!\d|[.,]\d)/u', $lessons[$text['leccion']]) === 1;
                expect($found)->toBeTrue("Plantilla {$key} {$cell}: {$figure} is not in Lección {$text['leccion']}");
            }
        }
    }

    // As the course writes them: euros with their cents, a share as a percentage, a choice as it is.
    expect($help->figures('1'))->toMatchArray(['B5' => '71.392,05', 'B6' => 'NO', 'B8' => '0,5 %', 'B10' => '3.000', 'B15' => '6.425,28 €'])
        ->and($help->figures('2')['B8'])->toBe('2.606,50')
        // A cell Nicolás leaves as the template brings it has the template's value.
        ->and($help->figures('numeros_gordos_solar'))->toMatchArray(['C5' => '344', 'C6' => '1.586,49', 'C17' => '1.400', 'C18' => '40 %'])
        ->and($help->figures('3')['B12'])->toBe('1,5');
});

it('gives the template\'s owner the «?» of each value, and nobody else', function () {
    [$course, $student] = helpStudent(1);

    // In Spanish, as it is written (a request that names no language is read as English by the test client).
    $this->withHeader('Accept-Language', 'es');

    $help = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/1")->assertOk()->json('data.ayuda');
    expect($help['idioma'])->toBe('es')
        ->and($help['celdas']['B5'])->toBe([
            'que' => 'Lo que acuerdas pagar al vendedor por el terreno, sin impuestos ni gastos. Sobre este precio se calculan después el impuesto de la compra y la notaría.',
            'ejemplo' => 'Nicolás paga 71.392,05 € por su solar.',
            'leccion' => '1.4',
        ])
        ->and($help['celdas']['B15']['ejemplo'])->toBe('Nicolás paga el ITP de la Comunitat Valenciana, el 9 %: 6.425,28 € sobre los 71.392,05 € del solar.')
        // The floor area of his plot is told in Lesson 1.1.
        ->and($help['celdas']['B7']['leccion'])->toBe('1.1');

    // The professional's calculator of the same module has its own.
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/numeros_gordos_solar")->assertOk()
        ->assertJsonPath('data.ayuda.celdas.C17.ejemplo', 'Nicolás pone 1.400 €/m², el precio de hoy para sus calidades medias-altas.');

    // Another module's template, and its example, stay with that module's owners.
    $refused = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/2")->assertForbidden();
    expect($refused->getContent())->not->toContain('Nicolás');

    // The public sample of Plantilla 1 explains nothing with the lessons' figures.
    $public = $this->getJson('/api/public/solar-calculator')->assertOk();
    expect($public->json('data'))->not->toHaveKey('ayuda')
        ->and($public->getContent())->not->toContain('Nicolás')->not->toContain('71.392');
});

it('explains every value in every language, with the figures, the acronyms and the sheet\'s own words of the Spanish', function () {
    $help = new TemplateHelp;
    $placeholders = function (string $text): array {
        preg_match_all('/\{[A-Z]{1,2}\d{1,3}\}/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    };

    foreach (array_diff(config('locales.supported'), ['es']) as $locale) {
        foreach (helpCalculators() as $key) {
            $spanish = $help->texts($key, 'es');
            $texts = $help->texts($key, $locale);
            expect(array_keys($texts))->toEqualCanonicalizing(array_keys($spanish), "{$locale} · template {$key}");

            foreach ($spanish as $cell => $parts) {
                foreach ($parts as $part => $original) {
                    $text = $texts[$cell][$part] ?? '';
                    $label = "{$locale} · template {$key} {$cell} {$part}";

                    expect(trim($text))->not->toBe('', $label)
                        // The same cells of Nicolás's run, and the same figures written the same way.
                        ->and($placeholders($text))->toBe($placeholders($original), $label)
                        ->and(helpFigures($text))->toBe(helpFigures($original), $label)
                        // As a course text: no figure and no acronym (ITP, AJD, IVA, ICIO) lost.
                        ->and(CourseTranslation::differences($original, $text, $label))->toBe([]);

                    // What the Spanish sheet shows stays as the sheet writes it: its options and the labels quoted.
                    preg_match_all('/«([^»]+)»|(?<![\p{L}])(SI|NO|SÍ)(?![\p{L}])/u', $original, $kept);
                    foreach (array_filter([...$kept[1], ...$kept[2]]) as $words) {
                        expect(str_contains($text, $words))->toBeTrue("{$label}: «{$words}» is not kept");
                    }
                }

                expect(preg_match('/\d[\d.,]*\s*(%|€)/u', $texts[$cell]['what']))->toBe(0, "{$locale} · template {$key} {$cell}: a figure in the explanation");
            }

            // Complete, so it is served in that language, every example with its figures in place.
            $served = $help->calculator($key, $locale);
            expect($served['idioma'])->toBe($locale)
                ->and(preg_match('/\{[A-Z]{1,2}\d{1,3}\}/', (string) json_encode($served, JSON_UNESCAPED_UNICODE)))->toBe(0, "{$locale} · template {$key}: a figure left unresolved");
        }
    }
});

it('explains in the language the reader chose', function () {
    [$course, $student] = helpStudent(1);

    $help = $this->actingAs($student)->withHeader('Accept-Language', 'en')
        ->getJson("/api/courses/{$course->slug}/templates/1")->assertOk()->json('data.ayuda');

    expect($help['idioma'])->toBe('en')
        ->and($help['celdas']['B5']['que'])->toBe(trans('template_help.calculators.1.B5.what', [], 'en'))
        ->and($help['celdas']['B5']['que'])->not->toBe(trans('template_help.calculators.1.B5.what', [], 'es'))
        // Nicolás's figure is the lesson's, written as the course writes it in every language.
        ->and($help['celdas']['B5']['ejemplo'])->toContain('71.392,05 €')
        ->and($help['celdas']['B5']['leccion'])->toBe('1.4');
});

it('falls back to Spanish, and says so, where a language does not explain every value', function () {
    $help = new TemplateHelp;
    Lang::addLines(['template_help.calculators.1.B5.what' => ''], 'en');

    expect($help->calculator('1', 'en'))->toBe($help->calculator('1', 'es'))
        ->and($help->calculator('1', 'en')['idioma'])->toBe('es')
        ->and($help->calculator('99', 'es'))->toBeNull();
});
