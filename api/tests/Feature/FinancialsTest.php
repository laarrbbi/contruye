<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialScenario;
use App\Models\LegalParameter;
use App\Models\LegalRegionRate;
use App\Models\Module;
use App\Models\User;
use App\Support\Financials\TemplateCatalog;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * Financials: the professional template, the extra at the end of the course.
 * The API checks who is asking, holds the inputs to the template's dictionary
 * and passes them, with the legal parameters in force, to the financials
 * service, which runs the template. The service itself is tested in
 * financials/test; here it is faked at the HTTP boundary.
 */
function financialsCourse(): array
{
    $course = Course::factory()->create(['status' => 'published']);
    $phase = Module::factory()->create(['course_id' => $course->id, 'order' => 1]);
    $financials = Module::factory()->create(['course_id' => $course->id, 'order' => 2, 'kind' => 'financials']);

    return [$course, $phase, $financials];
}

function enrolledIn(Course $course, ?Module $module): User
{
    $user = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module?->id]);

    return $user;
}

it('is for the buyers of the extra: not even the whole course opens it', function () {
    Http::fake();
    [$course, $phase, $financials] = financialsCourse();

    foreach ([enrolledIn($course, $phase), enrolledIn($course, null)] as $other) {
        $this->actingAs($other)->getJson("/api/courses/{$course->slug}/financials/inputs")->assertForbidden();
        $this->actingAs($other)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])->assertForbidden();
        $this->actingAs($other)->postJson("/api/courses/{$course->slug}/financials/excel", ['datos' => []])->assertForbidden();
        $this->actingAs($other)->getJson("/api/courses/{$course->slug}/financials/scenarios")->assertForbidden();
    }
    Http::assertNothingSent();

    // The template's own dictionary of inputs, as delivered, and the legal parameters it applies.
    $inputs = $this->actingAs(enrolledIn($course, $financials))
        ->getJson("/api/courses/{$course->slug}/financials/inputs")->assertOk()->json('data');
    expect($inputs['entradas'])->toHaveCount(275)
        ->and($inputs['entradas'][2])->toMatchArray(['hoja' => 'Datos de Partida', 'celda' => 'C9', 'tipo' => 'numero'])
        ->and($inputs['ejemplos'][0]['datos']['Datos de Partida']['C9'])->toBe(24)
        ->and($inputs['legal']['parameters'][0])->toMatchArray(['code' => 'IVA_GENERAL', 'value' => 0.21])
        ->and($inputs['legal']['regions'])->toHaveCount(19);
});

it('passes the inputs to the template service and returns its result untouched', function () {
    Http::fake(['*/calcular' => Http::response([
        'calculo' => ['iteraciones' => 22, 'cambio_maximo' => 0.0001, 'convergido' => true],
        'resumen' => [['concepto' => 'TOTAL', 'neto' => 6056013.13]],
        'vista' => [],
        'hojas' => [],
    ])]);
    [$course, , $financials] = financialsCourse();

    $this->actingAs(enrolledIn($course, $financials))->postJson("/api/courses/{$course->slug}/financials/calculate", [
        'datos' => ['Datos de Partida' => ['C9' => 24, 'D79' => '01/01/2027', 'D80' => 'SI', 'D81' => 0.04]],
        'hojas' => ['8º Resumen'],
    ])->assertOk()->assertJsonPath('data.resumen.0.neto', 6056013.13);

    Http::assertSent(function (Request $request) {
        $body = json_decode($request->body(), true);

        return str_ends_with($request->url(), '/calcular')
            && $body['datos'] === ['Datos de Partida' => ['C9' => 24, 'D79' => '01/01/2027', 'D80' => 'SI', 'D81' => 0.04]]
            && $body['hojas'] === ['8º Resumen']
            // The legal parameters in force go with every calculation.
            && $body['parametros']['IVA_GENERAL'] === 0.21
            && $body['parametros']['comunidades']['Cataluña'] === ['itp' => 0.1, 'ajd' => 0.015];
    });
});

it('writes the legal parameters in force into the professional template\'s Excel, not the package\'s', function () {
    [$course, , $financials] = financialsCourse();
    $buyer = enrolledIn($course, $financials);
    LegalParameter::query()->where('code', 'IVA_GENERAL')->update(['value' => 0.22]);
    LegalRegionRate::query()->where('name', 'Cataluña')->update(['ajd' => 0.018]);
    $cells = TemplateCatalog::fromConfig()->legalCells();

    $path = $this->actingAs($buyer)->post("/api/courses/{$course->slug}/financials/excel", ['datos' => ['Datos de Partida' => ['C9' => 24]]])
        ->assertOk()->getFile()->getPathname();

    expect(workbookCell($path, $cells['sheet'], $cells['parameters']['IVA_GENERAL']))->toBe(['number', 0.22])
        ->and(workbookCell($path, $cells['sheet'], $cells['regions']['Cataluña']['ajd']))->toBe(['number', 0.018]);
});

it('refuses inputs outside the template before they reach it, and says which value the template itself refuses', function () {
    Http::fake(['*/calcular' => Http::response([
        'error' => 'La celda Datos de Partida!A1 no es una entrada de la plantilla',
        'campo' => 'datos',
        'celda' => 'Datos de Partida!A1',
    ], 422)]);
    [$course, , $financials] = financialsCourse();
    $student = enrolledIn($course, $financials);

    // A sheet that has no input cells, a cell that is a formula, a legal
    // parameter, a value that is not a value, a community that is not one.
    foreach ([
        ['3ª Coste Total Promoción' => ['C24' => 1]],
        ['Datos de Partida' => ['A1' => 'x']],
        ['Parámetros legales' => ['C5' => 0.5]],
        ['Datos de Partida' => ['C9' => ['x']]],
        ['Datos de Partida' => ['C9' => '24']],
        ['Datos de Partida' => ['D93' => 'Narnia']],
        ['Datos de Partida' => ['D80' => 'sí']],
    ] as $datos) {
        $this->actingAs($student)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => $datos])
            ->assertUnprocessable()->assertJsonValidationErrors('datos');
    }
    Http::assertNothingSent();

    // What the template itself refuses comes back naming the value, in the reader's language.
    $this->actingAs($student)->withHeader('Accept-Language', 'es')
        ->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => ['Datos de Partida' => ['C9' => 24]]])
        ->assertUnprocessable()
        ->assertJsonPath('errors.datos.0', 'El valor de Datos de Partida!A1 no es válido.');
});

it('asks the service for two sheets at most, each a name of sixty characters at most, and for nothing when asked for more', function () {
    Http::fake();
    [$course, , $financials] = financialsCourse();
    $buyer = enrolledIn($course, $financials);
    $url = "/api/courses/{$course->slug}/financials/calculate";

    $this->actingAs($buyer)->postJson($url, ['datos' => [], 'hojas' => ['8º Resumen', '2º Auxiliar', '3ª Terrenos']])
        ->assertUnprocessable()->assertJsonValidationErrors('hojas');
    $this->actingAs($buyer)->postJson($url, ['datos' => [], 'hojas' => [str_repeat('x', 61)]])
        ->assertUnprocessable()->assertJsonValidationErrors('hojas.0');
    $this->actingAs($buyer)->postJson($url, ['datos' => [], 'hojas' => [['8º Resumen']]])
        ->assertUnprocessable()->assertJsonValidationErrors('hojas.0');
    $this->actingAs($buyer)->postJson($url, ['datos' => [], 'hojas' => '8º Resumen'])
        ->assertUnprocessable()->assertJsonValidationErrors('hojas');

    Http::assertNothingSent();
});

it('says the calculator is unavailable instead of failing when the service is down', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));
    [$course, , $financials] = financialsCourse();

    $this->actingAs(enrolledIn($course, $financials))
        ->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])
        ->assertStatus(503)
        ->assertJsonPath('message', __('The financial template is not available at the moment. Please try again later.'));
});

it('keeps each student\'s scenarios to themselves', function () {
    [$course, , $financials] = financialsCourse();
    $alice = enrolledIn($course, $financials);
    $bob = enrolledIn($course, $financials);

    $id = $this->actingAs($alice)->postJson("/api/courses/{$course->slug}/financials/scenarios", [
        'name' => '24 viviendas en Sevilla',
        'inputs' => ['Datos de Partida' => ['C9' => 24]],
    ])->assertCreated()->json('data.id');

    $this->actingAs($alice)->putJson("/api/courses/{$course->slug}/financials/scenarios/{$id}", [
        'name' => '24 viviendas en Sevilla (v2)',
        'inputs' => ['Datos de Partida' => ['C9' => 26]],
    ])->assertOk()->assertJsonPath('data.inputs.Datos de Partida.C9', 26);

    expect($this->actingAs($bob)->getJson("/api/courses/{$course->slug}/financials/scenarios")->json('data'))->toBe([]);
    $this->actingAs($bob)->putJson("/api/courses/{$course->slug}/financials/scenarios/{$id}", ['name' => 'x', 'inputs' => []])->assertNotFound();
    $this->actingAs($bob)->deleteJson("/api/courses/{$course->slug}/financials/scenarios/{$id}")->assertNotFound();

    $this->actingAs($alice)->deleteJson("/api/courses/{$course->slug}/financials/scenarios/{$id}")->assertNoContent();
    expect(FinancialScenario::query()->count())->toBe(0);
});

it('refuses saving, changing or deleting a scenario to a student who did not buy the extra, and changes nothing', function () {
    Http::fake();
    [$course, $phase, $financials] = financialsCourse();
    $buyer = enrolledIn($course, $financials);
    $scenario = FinancialScenario::query()->create(['user_id' => $buyer->id, 'name' => '24 viviendas', 'inputs' => ['Datos de Partida' => ['C9' => 24]]]);
    $url = "/api/courses/{$course->slug}/financials/scenarios";

    // A phase's owner, the whole course, and an owner of the scenario who lost the extra.
    $lost = enrolledIn($course, $phase);
    $own = FinancialScenario::query()->create(['user_id' => $lost->id, 'name' => 'Mío', 'inputs' => []]);
    foreach ([enrolledIn($course, $phase), enrolledIn($course, null), $lost] as $other) {
        $this->actingAs($other)->postJson($url, ['name' => 'Nuevo', 'inputs' => []])->assertForbidden();
        foreach ([$scenario, $own] as $target) {
            $this->actingAs($other)->putJson("{$url}/{$target->id}", ['name' => 'Cambiado', 'inputs' => []])->assertForbidden();
            $this->actingAs($other)->deleteJson("{$url}/{$target->id}")->assertForbidden();
        }
    }

    expect(FinancialScenario::query()->orderBy('id')->pluck('name')->all())->toBe(['24 viviendas', 'Mío']);
    Http::assertNothingSent();
});

it('keeps in a scenario only the template\'s inputs: never a legal parameter, a formula or another sheet', function () {
    [$course, , $financials] = financialsCourse();
    $buyer = enrolledIn($course, $financials);
    $url = "/api/courses/{$course->slug}/financials/scenarios";
    $saved = FinancialScenario::query()->create(['user_id' => $buyer->id, 'name' => 'Base', 'inputs' => ['Datos de Partida' => ['C9' => 24]]]);

    // The legal parameters are the platform's (constitution II): a scenario never carries them.
    foreach ([
        ['Parámetros legales' => ['C5' => 0.5]],
        ['3ª Coste Total Promoción' => ['C24' => 1]],
        ['Datos de Partida' => ['C9' => '24']],
        ['Datos de Partida' => ['D79' => '1800-01-01']],
    ] as $inputs) {
        $this->actingAs($buyer)->postJson($url, ['name' => 'Otro', 'inputs' => $inputs])
            ->assertUnprocessable()->assertJsonValidationErrors('inputs');
        $this->actingAs($buyer)->putJson("{$url}/{$saved->id}", ['name' => 'Cambiado', 'inputs' => $inputs])
            ->assertUnprocessable()->assertJsonValidationErrors('inputs');
    }

    expect(FinancialScenario::query()->count())->toBe(1)
        ->and($saved->fresh()->only(['name', 'inputs']))->toBe(['name' => 'Base', 'inputs' => ['Datos de Partida' => ['C9' => 24]]]);

    // What it does keep, it keeps as the calculator takes it: a date as the student
    // typed it, and no figure that was emptied (the template's own applies).
    $this->actingAs($buyer)->putJson("{$url}/{$saved->id}", ['name' => 'Base', 'inputs' => ['Datos de Partida' => ['C9' => 26, 'D79' => '01/01/2027', 'D81' => null]]])
        ->assertOk()->assertJsonPath('data.inputs', ['Datos de Partida' => ['C9' => 26, 'D79' => '01/01/2027']]);
    $id = $this->actingAs($buyer)->postJson($url, ['name' => 'Nuevo', 'inputs' => ['Datos de Partida' => ['C9' => 22, 'D81' => null]]])
        ->assertCreated()->assertJsonPath('data.inputs', ['Datos de Partida' => ['C9' => 22]])->json('data.id');
    expect(FinancialScenario::query()->findOrFail($id)->inputs)->toBe(['Datos de Partida' => ['C9' => 22]]);
});

it('keeps fifty scenarios a student, counted under a lock so two saves at once cannot both pass', function () {
    [$course, , $financials] = financialsCourse();
    $student = enrolledIn($course, $financials);
    $url = "/api/courses/{$course->slug}/financials/scenarios";
    $fill = function (User $user, int $count) {
        foreach (range(1, $count) as $i) {
            FinancialScenario::query()->create(['user_id' => $user->id, 'name' => "Escenario {$i}", 'inputs' => []]);
        }
    };

    // Fifty saved: the next is refused, with what to do, until one is deleted.
    $fill($student, 50);
    $this->actingAs($student)->withHeader('Accept-Language', 'es')
        ->postJson($url, ['name' => 'Uno más', 'inputs' => []])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Has llegado al máximo de escenarios guardados. Borra uno antes.');
    expect(FinancialScenario::query()->where('user_id', $student->id)->count())->toBe(50);
    FinancialScenario::query()->where('user_id', $student->id)->latest('id')->first()->delete();
    $this->actingAs($student)->postJson($url, ['name' => 'Cabe de nuevo', 'inputs' => []])->assertCreated();
    // Another student is not held to this one's count.
    $this->actingAs(enrolledIn($course, $financials))->postJson($url, ['name' => 'El primero', 'inputs' => []])->assertCreated();

    // Forty-nine saved, and another tab saves the fiftieth as this save begins.
    $other = enrolledIn($course, $financials);
    $fill($other, 49);
    $statements = [];
    $inside = false;
    Event::listen(TransactionBeginning::class, function () use (&$inside, $other) {
        if ($inside) {
            return;
        }
        $inside = true;
        FinancialScenario::query()->create(['user_id' => $other->id, 'name' => 'Desde la otra pestaña', 'inputs' => []]);
    });
    DB::listen(function ($query) use (&$statements, &$inside) {
        if ($inside) {
            $statements[] = $query->sql;
        }
    });

    $this->actingAs($other)->postJson($url, ['name' => 'El quincuagésimo primero', 'inputs' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    expect(FinancialScenario::query()->where('name', 'El quincuagésimo primero')->exists())->toBeFalse();
    // The student's row is locked before the scenarios are counted.
    $first = collect($statements)->first(fn (string $sql) => ! str_starts_with($sql, 'insert into `financial_scenarios`'));
    expect($first)->toContain('from `users`')->toContain('for update');
});

it('sends an empty set of inputs as an object, the shape the service expects', function () {
    Http::fake(['*/calcular' => Http::response(['calculo' => [], 'resumen' => [], 'vista' => [], 'hojas' => []])]);
    [$course, , $financials] = financialsCourse();

    $this->actingAs(enrolledIn($course, $financials))
        ->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])->assertOk();

    Http::assertSent(fn (Request $request) => str_contains($request->body(), '"datos":{}'));
});
