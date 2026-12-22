<?php

use App\Models\AssistantChunk;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Province;
use App\Models\ProvinceGuide;
use App\Models\User;
use App\Services\Assistant\Indexer;
use App\Services\Assistant\Retriever;
use App\Services\Assistant\Scope;
use App\Support\Course\CourseSource;
use Illuminate\Support\Facades\DB;

/*
 * What Nicolás's index holds beside the course text: each template of the
 * package, as its module's owners read it (what it calculates, its cells,
 * every formula, the course's example with its figures), and the offices of
 * each province phase by phase (Anexo A), which reach only the students of
 * that province.
 */

/** @return array{0: Course, 1: Module, 2: Module} */
function indexedCourse(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    $one = Module::factory()->for($course)->create(['order' => 1, 'number' => 1, 'kind' => 'phase']);
    $two = Module::factory()->for($course)->create(['order' => 2, 'number' => 2, 'kind' => 'phase']);

    return [$course->fresh(), $one, $two];
}

function indexedStudent(Course $course, ?Module $module = null, ?Province $province = null, bool $admin = false): User
{
    $user = ($admin ? User::factory()->admin() : User::factory())->create(['province_id' => $province?->id]);
    if (! $admin) {
        Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module?->id]);
    }

    return $user;
}

/** What the retriever gives this user for the query, as one text. */
function foundFor(User $user, Course $course, string $query, string $locale = 'es'): string
{
    return collect(app(Retriever::class)->search($query, $locale, Scope::for($user, $course), 10))->pluck('text')->implode("\n");
}

/**
 * @param  array<string, list<array{0: string, 1: string}>>  $phases
 * @param  array<string, mixed>|null  $english
 */
function guidedProvince(int $code, string $name, string $ccaa, array $phases, ?array $english = null): Province
{
    // The 52 provinces come with the schema.
    $province = Province::query()->firstOrCreate(['code' => $code], ['name_es' => $name, 'name_en' => $name]);
    ProvinceGuide::query()->create([
        'province_id' => $province->id, 'ccaa' => $ccaa, 'section_es' => "### {$name} · capital: {$name}",
        'data' => ['prov' => $name, 'ccaa' => $ccaa, 'phases' => $phases], 'data_en' => $english,
    ]);

    return $province;
}

it('indexes each template under its module: what it calculates, its cells, every formula and the course example', function () {
    [$course, $one, $two] = indexedCourse();
    app(Indexer::class)->rebuild();

    $templates = AssistantChunk::query()->where('source_type', 'template')->get();
    $card = fn (Module $module, string $title) => $templates->where('module_id', $module->id)
        ->filter(fn ($piece) => str_contains($piece->title, $title))->sortBy('id')->pluck('text')->implode("\n");

    expect($templates->pluck('locale')->unique()->all())->toBe(['es'])
        ->and($templates->pluck('access')->unique()->all())->toBe(['module'])
        ->and($templates->pluck('module_id')->unique()->sort()->values()->all())->toBe([$one->id, $two->id])
        ->and($templates->firstWhere('module_id', $two->id)->path)->toBe("/learn/{$course->slug}/modules/{$two->id}/plantilla")
        // Every cell an example names has its label: a wrong cell would leave «».
        ->and($templates->pluck('text')->implode("\n"))->not->toContain('«»');

    expect($card($two, 'Plantilla 2'))
        ->toContain('(Módulo 2 · Análisis de viabilidad)')
        ->toContain('- B9 · Coste de construcción (€/m² construido) (numero, €; ejemplo de la plantilla: 1.200)')
        ->toContain('B32 · Precio máximo del solar (método residual) = MAX(0,(B21*(1-B17)-B30)/(1+B31)), con B21 = «Ventas (sin IVA)»')
        ->toContain('B9 «Coste de construcción (€/m² construido)» = 1.400')
        ->toContain('B35 «Beneficio antes de impuestos» = 1.058.742,33 €')
        ->toContain('Escenario pesimista (ventas al 90 %, obra +10 %)');
    expect($card($one, 'Números gordos'))->toContain('C17 «Coste de construcción» = 1.400')->toContain('C14 «Precio € del Solar» = 71.392,05 €')
        ->and($card($one, 'Base de datos de gestión de suelo'))->toContain('Se descarga en Excel')
        ->and($card($one, 'Plantilla 1'))->toContain("'Parámetros legales'")->toContain('B17 «');
});

it('gives the templates only to the owners of their module', function () {
    [$course, $one, $two] = indexedCourse();
    app(Indexer::class)->rebuild();
    $query = 'precio máximo del solar método residual beneficio Nicolás';

    expect(foundFor(indexedStudent($course, $two), $course, $query))->toContain('B32 · Precio máximo del solar')->toContain('1.058.742,33 €')
        ->and(foundFor(indexedStudent($course, $one), $course, $query))->not->toContain('B32 · Precio máximo del solar')->not->toContain('1.058.742,33')
        ->and(foundFor(indexedStudent($course), $course, $query))->toContain('B32 · Precio máximo del solar');
});

it('gives the professional template, with the package example, only to the owners of the extra', function () {
    [$course] = indexedCourse();
    $financials = Module::factory()->for($course)->create(['order' => 13, 'number' => Module::FINANCIALS_NUMBER, 'kind' => 'financials']);
    app(Indexer::class)->rebuild();

    $pieces = AssistantChunk::query()->where('source_type', 'template')->where('module_id', $financials->id)->orderBy('id')->get();
    expect($pieces)->not->toBeEmpty()
        ->and($pieces->pluck('access')->unique()->all())->toBe(['module'])
        ->and($pieces->first()->path)->toBe("/learn/{$course->slug}/financials")
        ->and($pieces->pluck('text')->implode("\n"))
        ->toContain('E9 · VIVIENDA: coste de construcción por m² (numero, €/m²)')
        ->toContain('C9 «VIVIENDA: nº de unidades» = 24')
        ->toContain('D79 «Mes cero (inicio de la promoción)» = 01/01/2027')
        ->toContain('- TOTAL: 6.097.401 € · 6.918.553,32 €');

    $query = 'plantilla profesional garaje vinculado coste de construcción por m²';
    expect(foundFor(indexedStudent($course, $financials), $course, $query))->toContain('GARAJE VINCULADO')
        ->and(foundFor(indexedStudent($course), $course, $query))->not->toContain('GARAJE VINCULADO');
});

it('quotes in the course example only figures its lessons give', function () {
    $lessons = [];
    foreach (CourseSource::fromConfig()->modules() as $module) {
        foreach ($module['lessons'] as $lesson) {
            if (preg_match('/^Lección (\d+\.\d+)/u', $lesson['title'], $m) === 1) {
                $lessons[$m[1]] = str_replace("\u{A0}", ' ', $lesson['content']);
            }
        }
    }

    foreach (config('assistant_examples.templates') as $key => $example) {
        $text = implode("\n", array_map(fn (string $n) => $lessons[$n] ?? throw new RuntimeException("The course has no Lesson {$n}"), $example['lessons']));
        $figures = array_merge(array_values($example['results']), ...array_map(fn (array $variant) => array_values($variant['results']), $example['variants'] ?? []));
        foreach ($figures as $figure) {
            $number = trim((string) preg_replace('/\s*(€\/m²|€|%)$/u', '', $figure));
            expect(str_contains($text, $number))->toBeTrue("Plantilla {$key}: {$figure} is in none of Lección ".implode(', ', $example['lessons']));
        }
    }
});

it('gives a student the offices of their own province, in the modules they have', function () {
    [$course, $one] = indexedCourse();
    $alicante = guidedProvince(3, 'Alicante', 'Comunitat Valenciana', [
        '1' => [['Gerencia del Catastro de Alicante', 'Referencia catastral; palabra de control coral']],
        '2' => [['Colegio de Arquitectos de Alicante', 'Visado del proyecto; palabra de control ámbar']],
    ], ['prov' => 'Alicante', 'ccaa' => 'Valencian Community', 'phases' => ['1' => [['Alicante Cadastre Office', 'Cadastral reference; control word coral']]]]);
    $madrid = guidedProvince(28, 'Madrid', 'Comunidad de Madrid', ['1' => [['Gerencia del Catastro de Madrid', 'Referencia catastral; palabra de control jade']]]);
    app(Indexer::class)->rebuild();

    $pieces = AssistantChunk::query()->where('source_type', 'province')->get();
    expect($pieces)->toHaveCount(4)
        ->and($pieces->firstWhere(fn ($piece) => $piece->locale === 'es' && str_contains($piece->text, 'coral'))->only(['access', 'module_id', 'province_id', 'path', 'text']))->toBe([
            'access' => 'module', 'module_id' => $one->id, 'province_id' => $alicante->id, 'path' => "/learn/{$course->slug}/modules/{$one->id}/partners",
            'text' => "**Alicante (Comunitat Valenciana) · Módulo 1, dónde ir**\n- Gerencia del Catastro de Alicante: Referencia catastral; palabra de control coral",
        ]);

    $fromAlicante = indexedStudent($course, $one, $alicante);
    expect(foundFor($fromAlicante, $course, 'catastro palabra de control coral jade'))->toContain('coral')->not->toContain('jade')
        ->and(foundFor($fromAlicante, $course, 'cadastre control word coral', 'en'))->toContain('Alicante Cadastre Office')
        // Module 2 is not theirs; the whole course is another student's.
        ->and(foundFor($fromAlicante, $course, 'colegio de arquitectos ámbar'))->not->toContain('ámbar')
        ->and(foundFor(indexedStudent($course, null, $alicante), $course, 'colegio de arquitectos ámbar'))->toContain('ámbar')
        // Another province sees its own; a student who gave none, none.
        ->and(foundFor(indexedStudent($course, $one, $madrid), $course, 'catastro palabra de control coral jade'))->toContain('jade')->not->toContain('coral')
        ->and(foundFor(indexedStudent($course, $one), $course, 'catastro palabra de control coral jade'))->not->toContain('coral')->not->toContain('jade')
        // An admin like anyone: with no province, no offices; with one, that one's.
        ->and(foundFor(indexedStudent($course, admin: true), $course, 'catastro palabra de control coral jade'))->not->toContain('coral')->not->toContain('jade')
        ->and(foundFor(indexedStudent($course, province: $madrid, admin: true), $course, 'catastro palabra de control coral jade'))->toContain('jade')->not->toContain('coral');

    // Two provinces never share a cached answer.
    expect(Scope::for($fromAlicante, $course)->signature())->not->toBe(Scope::for(indexedStudent($course, $one, $madrid), $course)->signature());
});

it('never lets a piece of another province through, whatever the student owns', function () {
    [$course] = indexedCourse();
    [$mine, $other] = Province::query()->orderBy('id')->limit(2)->get()->all();
    $student = Scope::for(indexedStudent($course, province: $mine), $course);
    $admin = Scope::for(indexedStudent($course, province: $mine, admin: true), $course);
    $piece = fn (?Province $province) => ['access' => 'free', 'module_id' => null, 'province_id' => $province?->id];

    expect($student->allows($piece($other)))->toBeFalse()
        ->and($admin->allows($piece($other)))->toBeFalse()
        ->and($student->allows($piece($mine)))->toBeTrue()
        ->and($student->allows($piece(null)))->toBeTrue();
});

it('keeps the index as it was when a rebuild fails half-way', function () {
    [, $one] = indexedCourse();
    Lesson::factory()->for($one)->create(['order' => 1, 'number' => '1.1', 'title_es' => 'Lección 1.1 — El solar',
        'content_es' => 'La nota simple se pide en el Registro de la Propiedad antes de firmar nada.']);
    app(Indexer::class)->rebuild();
    $index = fn () => [
        AssistantChunk::query()->orderBy('id')->pluck('text', 'id')->all(),
        DB::table('assistant_postings')->count(), Indexer::version(),
    ];
    $before = $index();

    // The course has grown since; the database refuses the rebuild's last piece.
    Lesson::factory()->for($one)->create(['order' => 2, 'number' => '1.2', 'title_es' => 'Lección 1.2 — La cédula',
        'content_es' => 'La cédula urbanística la expide el Ayuntamiento. Palabra de control: topacio.']);
    AssistantChunk::creating(function (AssistantChunk $chunk) {
        throw_if(str_contains($chunk->text, 'topacio'), RuntimeException::class, 'The database went away.');
    });

    expect(fn () => app(Indexer::class)->rebuild())->toThrow(RuntimeException::class, 'The database went away.')
        ->and($before[0])->not->toBe([])
        ->and($before[1])->toBeGreaterThan(5)
        ->and($index())->toBe($before);
});
