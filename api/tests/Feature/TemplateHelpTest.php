<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\User;
use App\Services\ReferenceValues;
use App\Support\Course\CourseSource;
use App\Support\Course\CourseTranslation;
use App\Support\Financials\TemplateCatalog;
use App\Support\Financials\TemplateHelp;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

/*
 * The «?» beside each value of a template (TemplateHelp): what the value is,
 * for someone who has never built anything, and Nicolás's own figure for it.
 * Every input and every result has one; the words are ours and carry no rate
 * or amount of their own; the example quotes only figures its lesson gives;
 * and it travels with the template, behind its module's gate, in the reader's
 * language: every language says the same, with the same figures.
 *
 * The professional template (Financials, the extra) has no Nicolás: an input's
 * example is what the package's 24-home example gives it, the one the page
 * loads, and a row of the cost summary is read with the professional's real
 * example, as Lesson F.3 tells it. Its tests close the file.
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

/** The text of each lesson of the package, by its number («1.4», «F.3»). */
function helpLessons(): array
{
    $lessons = [];
    foreach (CourseSource::fromConfig()->modules() as $module) {
        foreach ($module['lessons'] as $lesson) {
            if (preg_match('/^Lección ((?:\d+|F)\.\d+)/u', $lesson['title'], $m) === 1) {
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
    $modules = collect(range(1, 8))->mapWithKeys(fn (int $n) => [$n => Module::factory()->create(['course_id' => $course->id, 'order' => $n, 'number' => $n, 'price_eur' => 49])]);
    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $modules[$order]->id]);

    return [$course, $student];
}

/** The «?» of the professional template in a language, over the template's values as delivered. */
function helpProfessional(string $locale = 'es'): array
{
    $catalog = TemplateCatalog::fromConfig();

    return (new TemplateHelp)->professional($catalog->professionalDictionary()['entradas'], $catalog->professionalExample(), $locale);
}

/** The rows of the cost summary, as the package's engine names them (resumenCoste). */
function helpSummaryRows(): array
{
    $engine = (string) file_get_contents(CourseSource::fromConfig()->path('2_plantilla_financiera/motor/plantillaEngine.js'));
    preg_match('/resumenCoste\(\) \{(.+?)\n  \}/su', $engine, $body);
    preg_match_all("/(?:fila\\('|concepto: ')([^']+)'/u", $body[1] ?? '', $rows);

    return $rows[1];
}

/** A course with Financials, a buyer of the extra, and two students without it: one module, the whole course. */
function helpBuyer(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    $phase = Module::factory()->create(['course_id' => $course->id, 'order' => 1, 'number' => 1]);
    $financials = Module::factory()->create(['course_id' => $course->id, 'order' => 2, 'number' => Module::FINANCIALS_NUMBER, 'kind' => 'financials']);
    $enrolled = function (?Module $module) use ($course): User {
        $user = User::factory()->create();
        Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module?->id]);

        return $user;
    };

    return [$course, $enrolled($financials), [$enrolled($phase), $enrolled(null)]];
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

it('explains every input of the professional template and every row of its cost summary', function () {
    $inputs = TemplateCatalog::fromConfig()->professionalDictionary()['entradas'];
    $addresses = array_map(fn (array $input) => $input['hoja'].'!'.$input['celda'], $inputs);
    $help = helpProfessional();
    $lessons = helpLessons();

    expect($help['idioma'])->toBe('es')
        ->and(array_keys($help['celdas']))->toEqualCanonicalizing($addresses);

    foreach ($help['celdas'] as $address => $cell) {
        expect($cell['que'])->not->toBeEmpty("{$address}: no explanation")
            ->and(trim($cell['ejemplo']))->not->toBe('', "{$address}: no example")
            ->and($cell['ejemplo'])->not->toContain('{')
            // The lesson that explains its block of the sheet.
            ->and($lessons)->toHaveKey($cell['leccion']);

        foreach ($cell['que'] as $key) {
            expect(trim($help['textos'][$key] ?? ''))->not->toBe('', "{$address}: «{$key}» is not written");
        }
    }

    // Nothing is explained that the template does not have, and nothing is written that no value uses.
    $configured = [];
    foreach (config('template_help.professional.inputs') as $sheet => $cells) {
        foreach (array_keys($cells) as $cell) {
            $configured[] = "{$sheet}!{$cell}";
        }
    }
    expect($configured)->toEqualCanonicalizing($addresses)
        ->and(array_keys((new TemplateHelp)->professionalTexts('es')['inputs']))->toEqualCanonicalizing(array_keys($help['textos']));

    // The rows of the summary by the names the calculation gives them: the page finds each «?» by its row's name.
    expect(helpSummaryRows())->toHaveCount(12)
        ->and(array_keys($help['resumen']))->toBe(helpSummaryRows());
    foreach ($help['resumen'] as $row => $text) {
        expect(trim($text['que']))->not->toBe('', "{$row}: no explanation")
            ->and($lessons)->toHaveKey($text['leccion']);
    }
});

it('says what each value of the professional template is with no rate or amount of its own', function () {
    $texts = (new TemplateHelp)->professionalTexts('es');
    $explanations = $texts['inputs'];
    foreach (array_filter($texts['results'], 'is_array') as $slug => $row) {
        $explanations["results.{$slug}"] = $row['what'];
    }

    expect($explanations)->toHaveCount(count($texts['inputs']) + count(config('template_help.professional.results')));
    foreach ($explanations as $key => $text) {
        // A legal figure is the template's or the lesson's, never ours.
        expect(preg_match('/\d[\d.,]*\s*(%|€)/u', $text))->toBe(0, "{$key}: a figure in the explanation")
            ->and($text)->not->toContain('{');
    }

    // The example's wordings carry no figure either: the value is the example's own, put where {valor} stands.
    expect(array_keys($texts['example']))->toBe(['set', 'default', 'formula', 'empty'])
        ->and($texts['example']['set'])->toContain('{valor}')
        ->and($texts['example']['default'])->toContain('{valor}')
        ->and(helpFigures(implode(' ', $texts['example'])))->toBe([]);
});

it('tells what the 24-home example gives each input, written as the form shows it', function () {
    $help = helpProfessional();
    $example = fn (string $cell): string => $help['celdas']["Datos de Partida!{$cell}"]['ejemplo'];

    // An amount or an area with its unit, a percentage as the fraction that is typed, a date, a choice.
    expect($example('D82'))->toBe('El ejemplo pone aquí 1.300.000 €.')
        ->and($example('E9'))->toBe('El ejemplo pone aquí 1.050 €/m².')
        ->and($example('D9'))->toBe('El ejemplo pone aquí 100 m².')
        ->and($example('D81'))->toBe('El ejemplo pone aquí 0,04 (4 %).')
        ->and($example('D79'))->toBe('El ejemplo pone aquí 01/01/2027.')
        ->and($example('E86'))->toBe('El ejemplo pone aquí «NO».')
        // What it leaves alone: the template's value, its formula, or nothing.
        ->and($example('D93'))->toBe('El ejemplo no la toca: se queda con el valor de la plantilla, «Comunitat Valenciana».')
        ->and($example('D102'))->toBe('El ejemplo no la toca: se queda con el valor de la plantilla, 0,015 (1,5 %).')
        ->and($example('D135'))->toBe('El ejemplo la deja vacía: la calcula la plantilla con su fórmula.')
        ->and($example('C11'))->toBe('El ejemplo no la usa: la deja vacía.');

    // Every cell the example fills is an input of the template: each of its values is told.
    foreach (TemplateCatalog::fromConfig()->professionalExample() as $sheet => $cells) {
        foreach (array_keys($cells) as $cell) {
            expect($help['celdas']["{$sheet}!{$cell}"]['ejemplo'] ?? '')->toStartWith('El ejemplo pone aquí ', "{$sheet}!{$cell}");
        }
    }
});

it('reads the cost summary with the professional\'s real example, each figure as its lesson gives it', function () {
    $lessons = helpLessons();
    $help = helpProfessional();
    $closing = (new TemplateHelp)->professionalTexts('es')['results']['note'];

    foreach ($help['resumen'] as $row => $text) {
        if ($text['ejemplo'] === null) {
            continue;
        }

        // Every example says whose it is and of which year its taxes are.
        expect($text['ejemplo'])->toEndWith($closing);
        foreach (helpFigures($text['ejemplo']) as $figure) {
            $found = preg_match('/(?<![\d.,])'.preg_quote($figure, '/').'(?!\d|[.,]\d)/u', $lessons[$text['leccion']]) === 1;
            expect($found)->toBeTrue("{$row}: {$figure} is not in Lección {$text['leccion']}");
        }
    }

    expect($help['resumen']['Terreno'])->toBe([
        'que' => 'Todo lo que cuesta hacerte con el suelo: el precio, la notaría y el registro, el impuesto de la compra, los intereses, avales y timbres de los pagos aplazados, y el API.',
        'ejemplo' => '53.100 € = 50.000 € de suelo + 50 € de notaría + 50 € de registro + 500 € de AJD (1 %) + 2.500 € de API y varios (5 %). Es el ejemplo real del profesional, 1 vivienda de 200 m², con los impuestos de 2002: tus cifras salen con los vigentes.',
        'leccion' => 'F.3',
    ])
        // The lesson's example has no credit line: that row is explained and left without an example.
        ->and($help['resumen']['Gastos financiación externa'])->toMatchArray(['ejemplo' => null, 'leccion' => 'F.4'])
        ->and(array_keys(array_filter($help['resumen'], fn (array $text) => $text['ejemplo'] === null)))->toBe(['Gastos financiación externa']);
});

it('carries the professional\'s own notes word for word, on the cells he wrote them on', function () {
    $written = workbookComments(TemplateCatalog::fromConfig()->professionalGuideWorkbook(), 'Datos de Partida');
    $notes = config('template_help.professional.notes');
    $help = helpProfessional();

    expect(array_keys($notes))->toBe(['Datos de Partida'])
        ->and($notes['Datos de Partida'])->not->toBeEmpty();
    foreach ($notes['Datos de Partida'] as $cell => $note) {
        expect($written[$cell] ?? null)->toBe('Nota del profesional: '.$note)
            ->and($help['celdas']["Datos de Partida!{$cell}"]['nota'] ?? null)->toBe($note);
    }

    // And no other value carries one.
    expect(array_keys(array_filter($help['celdas'], fn (array $cell) => isset($cell['nota']))))
        ->toEqualCanonicalizing(array_map(fn (string $cell) => "Datos de Partida!{$cell}", array_keys($notes['Datos de Partida'])));
});

it('gives the «?» of the professional template to the buyers of the extra, and to nobody else', function () {
    [$course, $buyer, $others] = helpBuyer();
    // The admin keeps the quality control's share up to date: the «?» tells the value the student's form shows.
    app(ReferenceValues::class)->save(User::factory()->create(['role' => 'admin']), ['profesional|Datos de Partida|D102' => 0.02]);

    // In Spanish, as it is written (a request that names no language is read as English by the test client).
    $this->withHeader('Accept-Language', 'es');

    $help = $this->actingAs($buyer)->getJson("/api/courses/{$course->slug}/financials/inputs")->assertOk()->json('data.ayuda');
    expect($help['idioma'])->toBe('es')
        ->and($help['celdas'])->toHaveCount(275)
        ->and($help['celdas']['Datos de Partida!D82'])->toBe(['que' => ['land_price'], 'ejemplo' => 'El ejemplo pone aquí 1.300.000 €.', 'leccion' => 'F.2'])
        ->and($help['textos']['land_price'])->toBe('Lo que acuerdas pagar al vendedor por el suelo, sin impuestos ni gastos. Sobre este precio la plantilla calcula la notaría, el registro, el impuesto de la compra y el API.')
        ->and($help['celdas']['Datos de Partida!D102']['ejemplo'])->toBe('El ejemplo no la toca: se queda con el valor de la plantilla, 0,02 (2 %).')
        ->and($help['celdas']['Datos de Partida!D150']['nota'])->toBe('Fecha de la escritura del suelo.')
        ->and($help['resumen']['Coeficiente de paso']['leccion'])->toBe('F.3');

    // Not even the whole course opens it: the professional template, and what explains it, are the extra's.
    foreach ($others as $other) {
        $refused = $this->actingAs($other)->getJson("/api/courses/{$course->slug}/financials/inputs")->assertForbidden();
        expect($refused->json('data'))->toBeNull()
            ->and($refused->getContent())->not->toContain('El ejemplo pone')->not->toContain('1.300.000')->not->toContain('53.100');
    }
});

it('explains the professional template in the language the reader chose, the professional\'s notes as he wrote them', function () {
    [$course, $buyer] = helpBuyer();

    $help = $this->actingAs($buyer)->withHeader('Accept-Language', 'en')
        ->getJson("/api/courses/{$course->slug}/financials/inputs")->assertOk()->json('data.ayuda');

    expect($help['idioma'])->toBe('en')
        ->and($help['textos']['land_price'])->toBe(trans('template_help.professional.inputs.land_price', [], 'en'))
        ->and($help['textos']['land_price'])->not->toBe(trans('template_help.professional.inputs.land_price', [], 'es'))
        // The example's value is written as the Spanish sheet shows it, in every language.
        ->and($help['celdas']['Datos de Partida!D82']['ejemplo'])->toContain('1.300.000 €')
        ->and($help['celdas']['Datos de Partida!D82']['ejemplo'])->not->toBe('El ejemplo pone aquí 1.300.000 €.')
        ->and($help['celdas']['Datos de Partida!D150']['nota'])->toBe('Fecha de la escritura del suelo.')
        ->and($help['resumen']['Terreno']['ejemplo'])->toContain('53.100 € = 50.000 €');
});

it('explains the professional template in every language, with the figures, the acronyms and the sheet\'s own words of the Spanish', function () {
    $help = new TemplateHelp;
    // «inputs.land_price», «example.set», «results.note», «results.land.what»…
    $spanish = Arr::dot($help->professionalTexts('es'));

    foreach (array_diff(config('locales.supported'), ['es']) as $locale) {
        $texts = Arr::dot($help->professionalTexts($locale));
        expect(array_keys($texts))->toEqualCanonicalizing(array_keys($spanish), $locale);

        foreach ($spanish as $key => $original) {
            $text = $texts[$key] ?? '';
            $label = "{$locale} · professional {$key}";

            // A row the lesson's example does not have is left without one in every language.
            if ($original === '') {
                expect($text)->toBe('', $label);

                continue;
            }

            expect(trim($text))->not->toBe('', $label)
                // The example's value in the same places, and the same figures written the same way.
                ->and(substr_count($text, '{valor}'))->toBe(substr_count($original, '{valor}'), $label)
                ->and(helpFigures($text))->toBe(helpFigures($original), $label)
                // As a course text: no figure and no acronym (ITP, AJD, IVA, ICIO, OCT) lost.
                ->and(CourseTranslation::differences($original, $text, $label))->toBe([]);

            // What the Spanish sheet shows stays as the sheet writes it: its options and the labels quoted.
            preg_match_all('/«([^»]+)»|(?<![\p{L}])(SI|NO|SÍ)(?![\p{L}])/u', $original, $kept);
            foreach (array_filter([...$kept[1], ...$kept[2]]) as $words) {
                expect(str_contains($text, $words))->toBeTrue("{$label}: «{$words}» is not kept");
            }

            if (str_starts_with($key, 'inputs.') || str_ends_with($key, '.what')) {
                expect(preg_match('/\d[\d.,]*\s*(%|€)/u', $text))->toBe(0, "{$label}: a figure in the explanation");
            }
        }

        // Complete, so it is served in that language, every example with its value in place.
        $served = helpProfessional($locale);
        expect($served['idioma'])->toBe($locale)
            ->and((string) json_encode($served, JSON_UNESCAPED_UNICODE))->not->toContain('{valor}');
    }
});

it('keeps a text of the Spanish sheet in its own order inside a sentence written right to left', function () {
    // «Cooperativa, s. Coop.» ends in a dot: in an Arabic sentence the browser draws that dot before the
    // «C» unless the text is isolated (U+2066 … U+2069). A language written left to right needs nothing.
    foreach (config('locales.supported') as $locale) {
        $served = helpProfessional($locale);
        $name = $served['celdas']['Datos de Partida!D1']['ejemplo'];
        $every = (string) json_encode($served, JSON_UNESCAPED_UNICODE);

        if (in_array($locale, config('locales.rtl'), true)) {
            expect(str_contains($name, "«\u{2066}Cooperativa, s. Coop.\u{2069}»"))->toBeTrue("{$locale}: {$name}")
                // A figure goes with the sentence, as the figures of the course's own text do.
                ->and($served['celdas']['Datos de Partida!D82']['ejemplo'])->toContain('1.300.000 €')->not->toContain("\u{2066}");
        } else {
            expect(str_contains($name, '«Cooperativa, s. Coop.»'))->toBeTrue("{$locale}: {$name}")
                ->and(str_contains($every, "\u{2066}") || str_contains($every, "\u{2069}"))->toBeFalse($locale);
        }
    }

    // A reader of Arabic who gets the Spanish (a text missing) gets it left to right: nothing to isolate.
    Lang::addLines(['template_help.professional.inputs.land_price' => ''], 'ar');
    $fallback = helpProfessional('ar');
    expect($fallback['idioma'])->toBe('es')
        ->and($fallback['celdas']['Datos de Partida!D1']['ejemplo'])->toContain('«Cooperativa, s. Coop.»');
});

it('falls back to Spanish for the whole professional template, and says so, where a language lacks one text', function () {
    expect(helpProfessional('en')['idioma'])->toBe('en');

    Lang::addLines(['template_help.professional.inputs.land_price' => ''], 'en');

    expect(helpProfessional('en'))->toBe(helpProfessional('es'))
        ->and(helpProfessional('en')['idioma'])->toBe('es');
});
