<?php

use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinancialScenario;
use App\Models\LegalParameter;
use App\Models\LegalParameterChange;
use App\Models\Module;
use App\Models\Order;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\TemplateReferenceValue;
use App\Models\User;
use App\Services\FinancialsExtra;
use App\Services\LegalParameters;
use App\Services\ReferenceValues;
use App\Support\Financials\TemplateCatalog;
use App\Support\Financials\XlsxFiller;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/*
 * Package v5: five small templates included in the course, each in its
 * module, and the professional's two in Module 1 (the land database, a
 * download; the «números gordos», a calculator); the professional template
 * as a paid extra at the end, with the professional's feasibility guide, off
 * until the admin switches it on; the legal parameters every template
 * applies, kept by the admin with their history. The engine itself is tested
 * in financials/test and in the package (44 checks); here the service is
 * faked, but where a test says it runs the engine as a process.
 */

/**
 * The course's modules 1 to 8 and Financials, as the package numbers them.
 * $orders shows some of them in another position (number => position).
 */
function templatesCourse(array $orders = []): array
{
    $course = Course::factory()->create(['status' => 'published', 'slug' => 'promocion-inmobiliaria-espana', 'price_eur' => 490]);
    $phases = collect(range(1, 8))->mapWithKeys(fn (int $number) => [$number => Module::factory()->create(['course_id' => $course->id, 'order' => $orders[$number] ?? $number, 'number' => $number, 'price_eur' => 49])]);
    $financials = Module::factory()->create(['course_id' => $course->id, 'order' => 9, 'number' => Module::FINANCIALS_NUMBER, 'kind' => Module::KIND_FINANCIALS, 'price_eur' => null]);

    return [$course, $phases, $financials];
}

function studentOf(Course $course, ?Module $module): User
{
    $user = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $user->id, 'course_id' => $course->id, 'module_id' => $module?->id]);

    return $user;
}

/** Sends a downloaded file as the server would, and says whether it is still on disk afterwards. */
function stillOnDiskOnceSent(TestResponse $response): bool
{
    $path = $response->getFile()->getPathname();
    ob_start();
    $response->baseResponse->sendContent();
    ob_end_clean();
    clearstatcache();

    return is_file($path);
}

it('starts from the package\'s legal parameters, and the engine gets them whole', function () {
    $engine = app(LegalParameters::class)->forEngine();

    expect(LegalParameter::query()->orderBy('order')->pluck('code')->all())->toBe(['IVA_GENERAL', 'IVA_REDUCIDO', 'IPS', 'CLEA', 'INTERES_LEGAL', 'AJD_PRESTAMO'])
        ->and($engine)->toMatchArray(['IVA_GENERAL' => 0.21, 'IVA_REDUCIDO' => 0.1, 'IPS' => 0.08, 'CLEA' => 0.0015, 'INTERES_LEGAL' => 0.0325, 'AJD_PRESTAMO' => 0.0])
        ->and($engine['comunidades'])->toHaveCount(19)
        ->and($engine['comunidades']['Comunitat Valenciana'])->toBe(['itp' => 0.09, 'ajd' => 0.014])
        ->and(app(LegalParameters::class)->review()['at'])->toBe('2026-11-08');
});

it('lets the admin review the legal parameters, keeps every change, and refuses a value out of range', function () {
    $admin = User::factory()->admin()->create(['name' => 'Larbi']);
    $page = $this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.legal');
    expect($page['parameters'][0])->toMatchArray(['code' => 'IVA_GENERAL', 'value' => 0.21, 'original_value' => 0.16, 'legal_basis' => 'Ley 37/1992 del IVA, art. 90'])
        ->and($page['regions'][8])->toMatchArray(['name' => 'Cataluña', 'itp' => 0.1, 'ajd' => 0.015])
        ->and($page['history'])->toBe([]);

    $percent = fn (array $legal) => [
        'parameters' => collect($legal['parameters'])->mapWithKeys(fn ($p) => [$p['code'] => $p['value'] * 100])->all(),
        'regions' => collect($legal['regions'])->mapWithKeys(fn ($r) => [$r['name'] => ['itp' => $r['itp'] * 100, 'ajd' => $r['ajd'] * 100]])->all(),
    ];
    $review = $percent($page);
    $review['parameters']['IVA_GENERAL'] = 22;
    $review['regions']['Cataluña']['ajd'] = 1.8;

    // Not confirmed, or a value of 100 % or more, or below 0: nothing is saved.
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', $review)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', ['confirmed' => true] + array_replace_recursive($review, ['parameters' => ['IVA_REDUCIDO' => 100]]))
        ->assertUnprocessable()->assertJsonValidationErrors('parameters.IVA_REDUCIDO');
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', ['confirmed' => true] + array_replace_recursive($review, ['regions' => ['Galicia' => ['itp' => -1]]]))
        ->assertUnprocessable()->assertJsonValidationErrors('regions.Galicia.itp');
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', ['confirmed' => true] + array_replace_recursive($review, ['regions' => ['Narnia' => ['itp' => 1, 'ajd' => 1]]]))
        ->assertUnprocessable()->assertJsonValidationErrors('regions');
    expect(LegalParameterChange::query()->count())->toBe(0);

    $saved = $this->actingAs($admin)->putJson('/api/admin/templates/legal', ['confirmed' => true] + $review)->assertOk()->json('data.legal');

    // Two values changed: two entries, with who, before and after; the review is dated.
    expect($saved['parameters'][0]['value'])->toBe(0.22)
        ->and($saved['regions'][8]['ajd'])->toBe(0.018)
        ->and(collect($saved['history'])->map(fn ($c) => [$c['subject'], $c['field'], $c['old_value'], $c['new_value'], $c['by']])->all())->toEqualCanonicalizing([
            ['IVA_GENERAL', 'value', 0.21, 0.22, 'Larbi'],
            ['Cataluña', 'ajd', 0.015, 0.018, 'Larbi'],
        ])
        ->and($saved['reviewed_by'])->toBe('Larbi')
        ->and(substr($saved['reviewed_at'], 0, 10))->toBe(now()->toDateString());

    // Saving the same values again records no change, only the review.
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', ['confirmed' => true] + $percent($saved))->assertOk();
    expect(LegalParameterChange::query()->count())->toBe(2);

    $this->actingAs(User::factory()->create())->getJson('/api/admin/templates')->assertForbidden();
    $this->actingAs(User::factory()->create())->putJson('/api/admin/templates/legal', ['confirmed' => true] + $review)->assertForbidden();
});

it('reads the legal parameters under lock when the admin reviews them, so that each change records the value it replaced', function () {
    $admin = User::factory()->admin()->create();
    $statements = [];
    DB::listen(function ($query) use (&$statements) {
        $statements[] = $query->sql;
    });

    app(LegalParameters::class)->save($admin, ['IVA_GENERAL' => 22], ['Cataluña' => ['ajd' => 1.8]]);

    $read = fn (string $table) => collect($statements)->first(fn (string $sql) => str_starts_with($sql, 'select') && str_contains($sql, "from `{$table}`"));
    expect($read('legal_parameters'))->toContain('for update')
        ->and($read('legal_region_rates'))->toContain('for update')
        ->and(LegalParameterChange::query()->count())->toBe(2);
});

it('refuses a review of the legal parameters that leaves a value out, so that its date never covers a rate nobody looked at', function () {
    $admin = User::factory()->admin()->create();
    $legal = app(LegalParameters::class);
    $before = $legal->review();
    $review = [
        'confirmed' => true,
        'parameters' => collect($legal->view()['parameters'])->mapWithKeys(fn (array $p) => [$p['code'] => $p['value'] * 100])->all(),
        'regions' => collect($legal->view()['regions'])->mapWithKeys(fn (array $r) => [$r['name'] => ['itp' => $r['itp'] * 100, 'ajd' => $r['ajd'] * 100]])->all(),
    ];
    $review['parameters']['IVA_GENERAL'] = 22;
    $without = fn (string $field, string $name) => array_replace($review, [$field => array_diff_key($review[$field], [$name => true])]);

    // The admin's page was open when a new package brought a rate: its review does not hold it.
    $this->actingAs($admin)->withHeader('Accept-Language', 'es')->putJson('/api/admin/templates/legal', $without('parameters', 'IVA_REDUCIDO'))
        ->assertUnprocessable()
        ->assertJsonPath('errors', ['parameters' => ['En esta revisión faltan: IVA, tipo reducido (vivienda y obra de vivienda). Recarga la página y comprueba todos los valores.']]);
    $this->actingAs($admin)->withHeader('Accept-Language', 'es')->putJson('/api/admin/templates/legal', $without('regions', 'Galicia'))
        ->assertUnprocessable()
        ->assertJsonPath('errors', ['regions' => ['En esta revisión faltan: Galicia. Recarga la página y comprueba todos los valores.']]);

    expect($legal->review())->toBe($before)
        ->and($legal->forEngine()['IVA_GENERAL'])->toBe(0.21)
        ->and(LegalParameterChange::query()->count())->toBe(0);

    // Whole, it is taken.
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', $review)->assertOk();
    expect($legal->review()['by'])->toBe($admin->name)->and($legal->forEngine()['IVA_GENERAL'])->toBe(0.22);
});

it('sends the legal parameters\' history as instants with their zone, newest first, the last 100 only', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
    $this->travelTo(Carbon::parse('2026-07-01 10:15:00', 'UTC'));
    foreach (range(1, 101) as $n) {
        LegalParameterChange::query()->create(['user_id' => $admin->id, 'subject' => 'IVA_GENERAL', 'field' => 'value', 'old_value' => $n / 1000, 'new_value' => ($n + 1) / 1000]);
    }
    $this->travelBack();

    $history = $this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.legal.history');

    // A bare «2026-07-01 10:15:00» is read by the browser as Madrid time: the change shows two hours early.
    expect($history)->toHaveCount(100)
        ->and($history[0])->toMatchArray(['new_value' => 0.102, 'by' => 'Ana Admin', 'at' => '2026-07-01T10:15:00+00:00'])
        ->and(collect($history)->pluck('at')->reject(fn ($at) => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) $at) === 1)->all())->toBe([]);
});

it('applies a change made in the admin to the next calculation of every template', function () {
    Http::fake(['*' => Http::response(['calculo' => [], 'parametros' => [], 'hoja' => ['celdas' => []], 'resumen' => [], 'vista' => [], 'hojas' => []])]);
    [$course, $phases, $financials] = templatesCourse();
    $student = studentOf($course, null);
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $financials->id]);

    LegalParameter::query()->where('code', 'IVA_GENERAL')->update(['value' => 0.22]);

    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => []])->assertOk();
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])->assertOk();

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['parametros']['IVA_GENERAL'] === 0.22);
});

it('keeps the extra out of every plan: the whole course does not open Financials', function () {
    [$course, $phases, $financials] = templatesCourse();
    $full = studentOf($course, null);

    expect($full->hasFullAccessTo($course))->toBeTrue()
        ->and($full->hasAccessToModule($phases[8]))->toBeTrue()
        ->and($full->hasAccessToModule($financials))->toBeFalse()
        ->and($full->accessibleModuleIds($course)->all())->not->toContain($financials->id);

    // Every module but Financials, one by one, is the whole course too.
    $completer = User::factory()->create();
    foreach ($phases as $module) {
        Enrollment::factory()->create(['user_id' => $completer->id, 'course_id' => $course->id, 'module_id' => $module->id]);
    }
    expect($completer->hasFullAccessTo($course))->toBeTrue();

    $learn = $this->actingAs($full)->getJson("/api/courses/{$course->slug}/learn")->assertOk()->json('data.course');
    expect($learn['full_access'])->toBeTrue()
        ->and($learn['total_modules_count'])->toBe(8)
        ->and($learn['owned_modules_count'])->toBe(8);

    // Each module says which small template it carries: 1, 2, 5, 7 and 8 do.
    $modules = collect($this->actingAs($full)->getJson("/api/courses/{$course->slug}/learn")->json('data.modules'))->keyBy('order');
    expect($modules->map(fn ($m) => $m['template']['number'] ?? null)->filter()->all())->toBe([1 => 1, 2 => 2, 5 => 3, 7 => 4, 8 => 5]);

    $dashboard = $this->actingAs($full)->getJson('/api/enrollments')->assertOk()->json('data.0');
    expect($dashboard['full_access'])->toBeTrue()
        ->and($dashboard['total_modules_count'])->toBe(8)
        ->and($dashboard['finished'])->toBeFalse();

    // The final exam passed, the course is finished: the dashboard offers the extra.
    $exam = Quiz::factory()->create(['course_id' => $course->id, 'kind' => 'final']);
    QuizAttempt::query()->create(['quiz_id' => $exam->id, 'user_id' => $full->id, 'answers' => [], 'score' => 36, 'total' => 40, 'passed' => true, 'started_at' => now(), 'submitted_at' => now()]);
    expect($this->actingAs($full)->getJson('/api/enrollments')->json('data.0.finished'))->toBeTrue();

    // The course's price list does not include it either.
    $quote = $this->actingAs(User::factory()->create())->postJson('/api/checkout/quote', ['course_id' => $course->id])->assertOk()->json('data');
    expect($quote['full_price_anchor'])->toBe(8 * 49);
});

it('sells the extra only once the admin switches it on with a price, to students of any plan', function () {
    config(['services.manual_payment.iban' => 'ES91 2100 0418 4502 0005 1332', 'services.manual_payment.holder' => '[DEMO] Construye Academy S.L.']);
    [$course, $phases, $financials] = templatesCourse();
    $admin = User::factory()->admin()->create();
    $student = studentOf($course, $phases[1]);
    $extra = ['course_id' => $course->id, 'scope' => 'extra'];

    // Off as delivered: no quote, no order, and the student's page says so.
    $this->actingAs($student)->postJson('/api/checkout/quote', $extra)->assertUnprocessable()->assertJsonValidationErrors('scope');
    $this->actingAs($student)->postJson('/api/checkout', $extra + ['method' => 'manual_transfer'])->assertUnprocessable();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/extra")->assertOk()
        ->assertJsonPath('data', ['on_sale' => false, 'price_eur' => null, 'owned' => false, 'module_id' => $financials->id]);

    // Switched on without a price: refused.
    $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('price_eur');
    $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => true, 'price_eur' => 290])->assertOk()
        ->assertJsonPath('data.extra', ['enabled' => true, 'price_eur' => 290, 'on_sale' => true, 'buyers' => 0]);

    // Not for someone who is not a student of the course.
    $this->actingAs(User::factory()->create())->postJson('/api/checkout/quote', $extra)->assertUnprocessable();

    // Its own price: no tier, no campaign, no coupon.
    $coupon = Coupon::factory()->create(['percent_off' => 50]);
    $this->actingAs($student)->postJson('/api/checkout/quote', $extra + ['coupon_code' => $coupon->code])->assertOk()
        ->assertJsonPath('data.total', 290)
        ->assertJsonPath('data.items.0.module_id', $financials->id);
    $orderId = $this->actingAs($student)->postJson('/api/checkout', $extra + ['method' => 'manual_transfer', 'coupon_code' => $coupon->code])
        ->assertCreated()->assertJsonPath('data.payment_instructions.amount', 290)->json('data.order.id');
    expect($coupon->fresh()->uses)->toBe(0);

    // Paid, it opens Financials and nothing else.
    $order = Order::query()->findOrFail($orderId);
    expect($order->scope)->toBe('modules')->and($order->markPaidAndEnroll())->toBeTrue();
    expect($student->hasAccessToModule($financials))->toBeTrue()
        ->and($student->hasAccessToModule($phases[2]))->toBeFalse()
        ->and(app(FinancialsExtra::class)->view($course, $student)['owned'])->toBeTrue();
    $this->actingAs($student)->postJson('/api/checkout/quote', $extra)->assertUnprocessable();

    // Off again: off sale, and the buyer keeps it.
    $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => false, 'price_eur' => 290])->assertOk()->assertJsonPath('data.extra.on_sale', false);
    expect($student->hasAccessToModule($financials))->toBeTrue();
});

it('gives each small template to the owners of its module, and calculates it with its own inputs only', function () {
    Http::fake(['*/pequenas/3/calcular' => Http::response(['calculo' => ['iteraciones' => 1], 'parametros' => [], 'hoja' => ['nombre' => 'Calculadora', 'celdas' => ['B22' => ['v' => 178000]]]])]);
    [$course, $phases] = templatesCourse();
    $module5 = studentOf($course, $phases[5]);

    $list = $this->actingAs($module5)->getJson("/api/courses/{$course->slug}/templates")->assertOk()->json('data');
    expect(collect($list)->map(fn ($t) => [$t['key'], $t['number'], $t['module_order'], $t['is_locked']])->all())->toBe([
        ['1', 1, 1, true], ['2', 2, 2, true], ['3', 3, 5, false], ['4', 4, 7, true], ['5', 5, 8, true],
        // The professional's «números gordos», with Plantilla 1 in Module 1.
        ['numeros_gordos_solar', null, 1, true],
    ]);

    $this->actingAs($module5)->getJson("/api/courses/{$course->slug}/templates/1")->assertForbidden();
    $this->actingAs($module5)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => []])->assertForbidden();
    $this->actingAs($module5)->postJson("/api/courses/{$course->slug}/templates/1/excel", ['datos' => []])->assertForbidden();
    $this->actingAs($module5)->getJson("/api/courses/{$course->slug}/templates/9")->assertNotFound();

    $show = $this->actingAs($module5)->getJson("/api/courses/{$course->slug}/templates/3")->assertOk()->json('data');
    expect($show['title'])->toBe('Plantilla 3 · Préstamo promotor')
        ->and($show['entradas'])->toHaveCount(9)
        ->and($show['legal']['reviewed_at'])->toBe('2026-11-08');

    // Only its input cells, each of its type.
    foreach ([['Calculadora' => ['B22' => 1]], ['Parámetros legales' => ['C5' => 0.5]], ['Calculadora' => ['B4' => 'mucho']]] as $datos) {
        $this->actingAs($module5)->postJson("/api/courses/{$course->slug}/templates/3/calculate", ['datos' => $datos])->assertUnprocessable();
    }
    Http::assertNothingSent();

    $this->actingAs($module5)->postJson("/api/courses/{$course->slug}/templates/3/calculate", ['datos' => ['Calculadora' => ['B4' => 3000000]]])
        ->assertOk()->assertJsonPath('data.hoja.celdas.B22.v', 178000);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/pequenas/3/calcular')
        && json_decode($request->body(), true)['datos'] === ['Calculadora' => ['B4' => 3000000]]);
});

it('lists each calculator under the module of its number in the package, whatever position the course shows it in', function () {
    // Modules 1 and 2 shown in each other's place.
    [$course, $phases] = templatesCourse([1 => 2, 2 => 1]);
    $first = studentOf($course, $phases[1]);

    $list = collect($this->actingAs($first)->getJson("/api/courses/{$course->slug}/templates")->assertOk()->json('data'))->keyBy('key');

    expect($list['1'])->toMatchArray(['module_id' => $phases[1]->id, 'module_order' => 1, 'is_locked' => false])
        ->and($list['numeros_gordos_solar'])->toMatchArray(['module_id' => $phases[1]->id, 'is_locked' => false])
        ->and($list['2'])->toMatchArray(['module_id' => $phases[2]->id, 'module_order' => 2, 'is_locked' => true]);
});

it('has no calculator or Excel for a download-only template, nor for a module the course does not have', function () {
    Http::fake();
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, null);
    $slug = $course->slug;

    // The land database is a download of Module 1, not a calculator.
    $this->actingAs($student)->postJson("/api/courses/{$slug}/templates/base_datos_suelo/calculate", ['datos' => []])->assertNotFound();
    $this->actingAs($student)->postJson("/api/courses/{$slug}/templates/base_datos_suelo/excel", ['datos' => []])->assertNotFound();

    // A course without Module 7 has no Plantilla 4, and lists it locked, with no module.
    $phases[7]->delete();
    $this->actingAs($student)->getJson("/api/courses/{$slug}/templates/4")->assertNotFound();
    $this->actingAs($student)->postJson("/api/courses/{$slug}/templates/4/calculate", ['datos' => []])->assertNotFound();
    $four = collect($this->actingAs($student)->getJson("/api/courses/{$slug}/templates")->assertOk()->json('data'))->firstWhere('key', '4');
    expect($four)->toMatchArray(['module_id' => null, 'is_locked' => true]);
    Http::assertNothingSent();
});

it('hands out a small template in Excel with the student\'s inputs and the legal parameters in force', function () {
    [$course, $phases] = templatesCourse();
    LegalParameter::query()->where('code', 'IVA_GENERAL')->update(['value' => 0.22]);
    $student = studentOf($course, $phases[1]);

    $response = $this->actingAs($student)->post("/api/courses/{$course->slug}/templates/1/excel", [
        'datos' => ['Calculadora' => ['B4' => 'Comunidad de Madrid', 'B5' => 750000, 'B6' => 'NO']],
    ])->assertOk();
    $path = $response->getFile()->getPathname();

    expect($response->headers->get('content-disposition'))->toContain('1_compra_del_solar.xlsx')
        ->and(workbookCell($path, 'Calculadora', 'B4'))->toBe(['text', 'Comunidad de Madrid'])
        ->and(workbookCell($path, 'Calculadora', 'B5'))->toBe(['number', 750000.0])
        ->and(workbookCell($path, 'Calculadora', 'B6'))->toBe(['text', 'NO'])
        // The formulas travel untouched.
        ->and(workbookCell($path, 'Calculadora', 'B17'))->toBe(['formula', 'B5+B14+B15+B16+B9+B10'])
        // The legal parameters in force, not the package's.
        ->and(workbookCell($path, 'Parámetros legales', 'C5'))->toBe(['number', 0.22])
        ->and(workbookCell($path, 'Parámetros legales', 'B27'))->toBe(['number', 0.06]);
});

it('hands out the professional template in Excel to its buyers, with their inputs, dates as Excel dates', function () {
    [$course, $phases, $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);

    $response = $this->actingAs($buyer)->post("/api/courses/{$course->slug}/financials/excel", [
        'datos' => ['Datos de Partida' => ['C9' => 24, 'D79' => '2027-01-01', 'D93' => 'Cataluña', 'D121' => 'chalets']],
    ])->assertOk();
    $path = $response->getFile()->getPathname();

    expect(workbookCell($path, 'Datos de Partida', 'C9'))->toBe(['number', 24.0])
        ->and(workbookCell($path, 'Datos de Partida', 'D79'))->toBe(['number', 46388.0])
        ->and(workbookCell($path, 'Datos de Partida', 'D93'))->toBe(['text', 'Cataluña'])
        ->and(workbookCell($path, 'Parámetros legales', 'B36')[0])->toBe('formula')
        ->and(workbookCell($path, 'Parámetros legales', 'C5'))->toBe(['number', 0.21]);
});

it('writes into a copy only, keeping each cell\'s style and every other part of the workbook', function () {
    $source = base_path('../curso/2_plantilla_financiera/plantillas_pequenas/3_prestamo_promotor.xlsx');
    $before = md5_file($source);

    $copy = XlsxFiller::fill($source, ['Calculadora' => ['B4' => 2500000.5, 'Z999' => 'nuevo']]);

    $zip = new ZipArchive;
    $zip->open($copy);
    $parts = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
    $zip->close();
    $original = new ZipArchive;
    $original->open($source);
    $originalParts = collect(range(0, $original->numFiles - 1))->map(fn ($i) => $original->getNameIndex($i))->all();
    $original->close();

    expect(md5_file($source))->toBe($before)
        ->and($parts)->toEqualCanonicalizing($originalParts)
        ->and(workbookCell($copy, 'Calculadora', 'B4'))->toBe(['number', 2500000.5])
        ->and(workbookCell($copy, 'Calculadora', 'Z999'))->toBe(['text', 'nuevo']);
    unlink($copy);
});

it('calculates through the engine run as a process where no service can stay up (the Vercel preview)', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[1]);

    // The package's engine itself, with the parameters in force: a private seller in Madrid, ITP 6 %.
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => ['Calculadora' => ['B4' => 'Comunidad de Madrid', 'B6' => 'NO']]])
        ->assertOk()->assertJsonPath('data.hoja.celdas.B15.v', 30000);

    // The platform's values refused (a legal parameter written as 21 instead of
    // 0.21): nothing the student can change, so «not available», logged with
    // the engine's words, the template, the student and the calculation's id.
    Log::spy();
    LegalParameter::query()->where('code', 'IVA_GENERAL')->update(['value' => 21]);
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => []])
        ->assertStatus(503)->assertHeader('Retry-After', '30');
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'Financials service refused the platform\'s values'
        && $context['template'] === '1' && $context['user'] === $student->id && $context['field'] === 'parametros'
        && str_contains($context['error'], 'IVA_GENERAL') && Str::isUuid($context['request']));

    // A missing engine is «not available», never an error page.
    config(['services.plantilla.cli' => base_path('../financials/no-existe.js')]);
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => []])
        ->assertStatus(503)->assertHeader('Retry-After', '30');
});

it('answers «not available» to a calculation the engine run as a process does not finish in time, as over HTTP', function () {
    config(['services.plantilla.transport' => 'process', 'services.plantilla.timeout' => 1]);
    // An engine that never answers.
    $script = sys_get_temp_dir().'/engine-'.Str::random(12).'.js';
    file_put_contents($script, 'setTimeout(() => {}, 10000);');
    config(['services.plantilla.cli' => $script]);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[1]);
    Log::spy();

    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/1/calculate", ['datos' => []])
        ->assertStatus(503)->assertHeader('Retry-After', '30')
        ->assertJsonPath('message', __('The financial template is not available at the moment. Please try again later.'));
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'Financials process timed out' && $context['template'] === '1' && $context['user'] === $student->id);
    unlink($script);
});

it('answers «not available» when the service answers with something that is not a result', function () {
    [$course, $phases, $financials] = templatesCourse();
    $student = studentOf($course, $phases[5]);
    $buyer = studentOf($course, $financials);
    Http::fake(['*' => Http::response('<html>502 Bad Gateway</html>', 200, ['Content-Type' => 'text/html'])]);
    Log::spy();

    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/3/calculate", ['datos' => []])
        ->assertStatus(503)->assertHeader('Retry-After', '30')->assertJsonMissingPath('data');
    $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])
        ->assertStatus(503)->assertHeader('Retry-After', '30')->assertJsonMissingPath('data');

    Log::shouldHaveReceived('error')->twice()->withArgs(fn (string $message, array $context) => $message === 'Financials service failed' && $context['status'] === 200);
});

it('says the engine\'s refusal of a student\'s value in their language, on its field, and keeps the engine\'s words for the log', function () {
    [$course, $phases, $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);
    $student = studentOf($course, $phases[7]);
    Log::spy();
    // The service's answers, one per calculation, in order.
    $answers = [];
    Http::fake(function (Request $request) use (&$answers) {
        $answer = array_shift($answers);

        return $answer instanceof Closure ? $answer($request) : $answer;
    });

    // A cell of theirs: under «datos», naming the cell.
    $answers[] = Http::response(['error' => 'Calculadora!A5: se espera un texto, una cifra o nada', 'campo' => 'datos', 'celda' => 'Calculadora!A5'], 422);
    $this->actingAs($student)->withHeader('Accept-Language', 'fr')
        ->postJson("/api/courses/{$course->slug}/templates/4/calculate", ['datos' => ['Calculadora' => ['A5' => 'Terrassement']]])
        ->assertUnprocessable()->assertJsonPath('errors.datos.0', 'La valeur de Calculadora!A5 n\'est pas valide.');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['template'] === '4'
        && $context['user'] === $student->id && $context['error'] === 'Calculadora!A5: se espera un texto, una cifra o nada');
    // The calculation's id goes with the request, to find it in the service's log.
    Http::assertSent(fn (Request $request) => Str::isUuid($request->header('X-Request-Id')[0] ?? ''));

    // A sheet that is not the template's: under «hojas».
    $answers[] = Http::response(['error' => 'La hoja Constructor no existe en la plantilla', 'campo' => 'hojas', 'hoja' => 'Constructor'], 422);
    $this->actingAs($buyer)->withHeader('Accept-Language', 'ru')
        ->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => [], 'hojas' => ['Constructor']])
        ->assertUnprocessable()->assertJsonPath('errors.hojas.0', 'В финансовой модели нет листа Constructor.')
        ->assertJsonMissingPath('errors.datos');

    // The platform's own (a tariff, the request itself), the service failing or
    // out of reach: «not available», and when to try again.
    $answers = [
        Http::response(['error' => '3ª Construcción!A1 no es una tarifa de referencia', 'campo' => 'tarifas', 'celda' => '3ª Construcción!A1'], 422),
        Http::response(['error' => 'Se espera { datos… }'], 422),
        Http::response(['error' => 'Error al calcular la plantilla'], 500),
        Http::failedConnection('Connection refused'),
    ];
    foreach (range(1, 4) as $attempt) {
        $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => []])
            ->assertStatus(503)->assertHeader('Retry-After', '30');
    }
    Log::shouldHaveReceived('error')->times(4)->withArgs(fn (string $message, array $context) => $context['template'] === ReferenceValues::PROFESSIONAL && $context['user'] === $buyer->id);
});

/*
 * The reference values the admin keeps up to date (financials/valores_de_referencia.json):
 * the 2002 tariffs of the professional template and the values its inputs and
 * the small templates' are presented with.
 */

it('lists every reference value with the package\'s beside it, for admins only', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $reference = $this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.reference');

    expect(collect($reference['tariffs'])->pluck('group')->all())
        ->toBe(['oct', 'seguro_decenal', 'avales', 'honorarios_bloque', 'honorarios_chalets', 'honorarios_actuacion', 'honorarios_coeficientes']);
    // The OCT table: 15 tranches by 5 missions, each the package's value until changed.
    $oct = collect($reference['tariffs'])->firstWhere('group', 'oct')['table'];
    expect($oct['rows'])->toHaveCount(15)
        ->and($oct['rows'][0]['cells'][0])->toMatchArray(['cell' => '3ª Construcción!R39', 'value' => 0.0119, 'package' => 0.0119, 'changed' => false]);
    $loan = collect(collect($reference['inputs'])->firstWhere('group', 'plantillas_pequenas')['items'])->firstWhere('cell', 'Calculadora!B6');
    expect($loan)->toMatchArray(['template' => '3', 'label' => 'Tipo de interés anual', 'package' => 0.045]);

    $this->actingAs(User::factory()->create())->getJson('/api/admin/templates')->assertForbidden();
});

it('saves a value with its history, and the package\'s value again removes the change', function () {
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Ana Admin']);
    $url = '/api/admin/templates/reference';

    $this->actingAs($admin)->putJson($url, ['values' => ['profesional|3ª Terrenos|J24' => 0.01]])
        ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    $this->actingAs($admin)->putJson($url, ['confirmed' => true, 'values' => ['profesional|3ª Terrenos|J24' => 7]])
        ->assertUnprocessable();
    $this->actingAs($admin)->putJson($url, ['confirmed' => true, 'values' => ['profesional|Datos de Partida|C9' => 1]])
        ->assertUnprocessable()->assertJsonValidationErrors('values');

    $avales = fn (array $data) => collect(collect($data['reference']['tariffs'])->firstWhere('group', 'avales')['items'])->firstWhere('cell', '3ª Terrenos!J24');
    $this->travelTo(Carbon::parse('2026-07-01 10:15:00', 'UTC'));
    $data = $this->actingAs($admin)->putJson($url, ['confirmed' => true, 'values' => ['profesional|3ª Terrenos|J24' => 0.01]])->assertOk()->json('data');
    expect($avales($data))->toMatchArray(['value' => 0.01, 'package' => 0.0075, 'changed' => true])
        ->and($data['reference']['history'][0])->toMatchArray(['old_value' => 0.0075, 'new_value' => 0.01, 'by' => 'Ana Admin'])
        ->and($data['reference']['reviewed_by'])->toBe('Ana Admin');
    // The instant with its zone, as the legal parameters' history sends it: a
    // bare «2026-07-01 10:15:00» was read by the browser as Madrid time and
    // showed the change two hours early.
    $page = $this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.reference');
    expect($page['history'][0]['at'])->toBe('2026-07-01T10:15:00+00:00')
        ->and($data['reference']['history'][0]['at'])->toBe('2026-07-01T10:15:00+00:00');
    $this->travelBack();

    $data = $this->actingAs($admin)->putJson($url, ['confirmed' => true, 'values' => ['profesional|3ª Terrenos|J24' => 0.0075]])->assertOk()->json('data');
    expect($avales($data)['changed'])->toBeFalse()
        ->and(DB::table('template_reference_values')->count())->toBe(0)
        ->and(DB::table('template_reference_changes')->count())->toBe(2);
});

it('reads the admin\'s values under lock when it saves, so that each change records the value it replaced', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $reference = app(ReferenceValues::class);
    $reference->save($admin, ['1|Calculadora|B8' => 0.006]);
    expect($reference->overrides())->toBe(['1|Calculadora|B8' => 0.006]);

    // Another admin's save lands in between: 0.7 %.
    TemplateReferenceValue::query()->where(['template' => '1', 'cell' => 'B8'])->update(['value' => 0.007]);

    $statements = [];
    DB::listen(function ($query) use (&$statements) {
        $statements[] = $query->sql;
    });
    $reference->save($admin, ['1|Calculadora|B8' => 0.008]);

    $change = DB::table('template_reference_changes')->latest('id')->first();
    expect((float) $change->old_value)->toBe(0.007)
        ->and((float) $change->new_value)->toBe(0.008)
        ->and(collect($statements)->first(fn (string $sql) => str_contains($sql, 'from `template_reference_values`')))->toContain('for update');
});

it('keeps every template setting the admin\'s, and writes each change the admin makes in the audit log', function () {
    templatesCourse();
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();

    $this->actingAs($student)->putJson('/api/admin/templates/extra', ['enabled' => true, 'price_eur' => 290])->assertForbidden();
    $this->actingAs($student)->putJson('/api/admin/templates/reference', ['confirmed' => true, 'values' => ['3|Calculadora|B6' => 0.039]])->assertForbidden();
    expect(Module::query()->where('kind', Module::KIND_FINANCIALS)->value('price_eur'))->toBeNull()
        ->and(DB::table('template_reference_values')->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);

    $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => true, 'price_eur' => 290])->assertOk();
    $this->actingAs($admin)->putJson('/api/admin/templates/reference', ['confirmed' => true, 'values' => ['3|Calculadora|B6' => 0.039]])->assertOk();
    $legal = $this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.legal');
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', [
        'confirmed' => true,
        'parameters' => [...collect($legal['parameters'])->mapWithKeys(fn ($p) => [$p['code'] => $p['value'] * 100])->all(), 'IVA_GENERAL' => 22],
        'regions' => collect($legal['regions'])->mapWithKeys(fn ($r) => [$r['name'] => ['itp' => $r['itp'] * 100, 'ajd' => $r['ajd'] * 100]])->all(),
    ])->assertOk();

    expect(AuditLog::query()->orderBy('id')->get()->map(fn (AuditLog $log) => [$log->user_id, $log->action, $log->meta])->all())->toBe([
        [$admin->id, 'financials_extra.updated', ['enabled' => true, 'price_eur' => 290]],
        [$admin->id, 'reference_values.reviewed', ['changes' => 1]],
        [$admin->id, 'legal_parameters.reviewed', ['changes' => 1]],
    ]);
});

it('removes a student\'s scenarios with their account, and keeps every legal and reference change when the admin who made it is deleted', function () {
    $student = User::factory()->create();
    $other = User::factory()->create();
    foreach ([$student, $student, $other] as $user) {
        FinancialScenario::query()->create(['user_id' => $user->id, 'name' => 'Escenario', 'inputs' => []]);
    }
    $admin = User::factory()->admin()->create();
    app(LegalParameters::class)->save($admin, ['IVA_GENERAL' => 22], []);
    app(ReferenceValues::class)->save($admin, ['3|Calculadora|B6' => 0.039]);

    $student->delete();
    $admin->delete();

    expect(FinancialScenario::query()->pluck('user_id')->all())->toBe([$other->id])
        ->and(LegalParameterChange::query()->sole()->only(['subject', 'user_id']))->toBe(['subject' => 'IVA_GENERAL', 'user_id' => null])
        ->and(DB::table('template_reference_changes')->sole()->user_id)->toBeNull()
        ->and(DB::table('template_reference_values')->sole()->updated_by)->toBeNull()
        ->and((float) DB::table('template_reference_values')->value('value'))->toBe(0.039);
});

it('keeps a reference value of the professional\'s «números gordos» as of any template, by its id', function () {
    // A package that presents one of its inputs with a value of the admin's.
    $catalogue = json_decode((string) file_get_contents((string) config('services.plantilla.reference')), true);
    $catalogue['entradas'][0]['celdas'][] = ['plantilla' => 'numeros_gordos_solar', 'hoja' => 'Números gordos', 'celda' => 'C15'];
    $path = sys_get_temp_dir().'/reference-'.Str::random(12).'.json';
    file_put_contents($path, json_encode($catalogue));
    config(['services.plantilla.reference' => $path]);
    Http::fake(['*/pequenas/numeros_gordos_solar/calcular' => Http::response(['calculo' => [], 'parametros' => null, 'hoja' => ['nombre' => 'Números gordos', 'celdas' => []]])]);
    [$course, $phases] = templatesCourse();
    $admin = User::factory()->create(['role' => 'admin']);
    $student = studentOf($course, $phases[1]);

    $item = collect($this->actingAs($admin)->getJson('/api/admin/templates')->assertOk()->json('data.reference.inputs.0.items'))->firstWhere('key', 'numeros_gordos_solar|Números gordos|C15');
    expect($item)->toMatchArray(['label' => 'Repercusión del suelo', 'package' => 45, 'template' => 'numeros_gordos_solar', 'max' => 1000000000]);

    $this->actingAs($admin)->putJson('/api/admin/templates/reference', ['confirmed' => true, 'values' => ['numeros_gordos_solar|Números gordos|C15' => 50]])->assertOk();
    expect(DB::table('template_reference_changes')->value('template'))->toBe('numeros_gordos_solar');

    $inputs = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/numeros_gordos_solar")->assertOk()->json('data.entradas');
    expect(collect($inputs)->firstWhere('celda', 'C15')['defecto'])->toBe(50);
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/numeros_gordos_solar/calculate", ['datos' => []])->assertOk();
    Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['datos'] === ['Números gordos' => ['C15' => 50]]);
    unlink($path);
});

it('cannot be rolled back to twelve characters while a key is longer, and narrows neither table then', function () {
    $migration = require database_path('migrations/2026_12_17_150000_widen_the_reference_values_template_key.php');
    DB::table('template_reference_changes')->insert([
        'template' => 'numeros_gordos_solar', 'sheet' => 'Números gordos', 'cell' => 'C15', 'old_value' => 45, 'new_value' => 50,
    ]);

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'template_reference_changes');
    foreach (['template_reference_values', 'template_reference_changes'] as $table) {
        expect(collect(Schema::getColumns($table))->firstWhere('name', 'template')['type'])->toBe('varchar(64)');
    }
});

it('sends the tariffs the admin changed with every calculation of the professional template, and writes them in its Excel', function () {
    Http::fake(['*' => Http::response(['calculo' => [], 'parametros' => [], 'resumen' => [], 'vista' => [], 'hojas' => []])]);
    [$course, $phases, $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);
    $admin = User::factory()->create(['role' => 'admin']);
    app(ReferenceValues::class)->save($admin, ['profesional|3ª Construcción|AI78' => 0.006, 'profesional|Datos de Partida|D147' => 0.04]);

    $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => ['Datos de Partida' => ['C9' => 24]]])->assertOk();
    Http::assertSent(function (Request $request) {
        $body = json_decode($request->body(), true);

        return $body['tarifas'] === ['3ª Construcción' => ['AI78' => 0.006]]
            // The loan's rate, left empty by the student, is the admin's.
            && $body['datos']['Datos de Partida'] === ['C9' => 24, 'D147' => 0.04];
    });

    // The form presents the admin's value.
    $inputs = $this->actingAs($buyer)->getJson("/api/courses/{$course->slug}/financials/inputs")->assertOk()->json('data.entradas');
    expect(collect($inputs)->firstWhere('celda', 'D147')['defecto'])->toBe(0.04);

    $path = $this->actingAs($buyer)->post("/api/courses/{$course->slug}/financials/excel", ['datos' => ['Datos de Partida' => ['C9' => 24]]])
        ->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, '3ª Construcción', 'AI78'))->toBe(['number', 0.006])
        ->and(workbookCell($path, 'Datos de Partida', 'D147'))->toBe(['number', 0.04]);
});

it('writes the tariffs the admin brought up to date into the professional\'s guide, as its calculator applies them', function () {
    [$course, , $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);
    $url = "/api/courses/{$course->slug}/files/guia-analisis-viabilidad";
    $guide = base_path('../curso/2_plantilla_financiera/excel_corregido/Guia_Analisis_de_Viabilidad_corregida.xlsx');
    expect(workbookCell($guide, '3ª Construcción', 'AI78'))->not->toBe(['number', 0.006]);

    app(ReferenceValues::class)->save(User::factory()->admin()->create(), ['profesional|3ª Construcción|AI78' => 0.006]);

    $path = $this->actingAs($buyer)->get($url)->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, '3ª Construcción', 'AI78'))->toBe(['number', 0.006])
        // Every other tariff is the package's.
        ->and(workbookCell($path, '3ª Construcción', 'R39'))->toBe(workbookCell($guide, '3ª Construcción', 'R39'));
});

it('presents a small template\'s inputs with the admin\'s values and calculates with them when left empty', function () {
    Http::fake(['*/pequenas/3/calcular' => Http::response(['calculo' => [], 'parametros' => [], 'hoja' => ['nombre' => 'Calculadora', 'celdas' => []]])]);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[5]);
    app(ReferenceValues::class)->save(User::factory()->create(['role' => 'admin']), ['3|Calculadora|B6' => 0.039]);

    $inputs = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/3")->assertOk()->json('data.entradas');
    expect(collect($inputs)->firstWhere('celda', 'B6')['defecto'])->toBe(0.039);

    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/3/calculate", ['datos' => ['Calculadora' => ['B4' => 3000000]]])->assertOk();
    Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['datos'] === ['Calculadora' => ['B4' => 3000000, 'B6' => 0.039]]);

    // What the student types wins.
    $this->actingAs($student)->postJson("/api/courses/{$course->slug}/templates/3/calculate", ['datos' => ['Calculadora' => ['B4' => 3000000, 'B6' => 0.05]]])->assertOk();
    Http::assertSent(fn (Request $request) => json_decode($request->body(), true)['datos'] === ['Calculadora' => ['B4' => 3000000, 'B6' => 0.05]]);
});

it('writes the admin\'s reference value into a small template\'s Excel where the student left it empty, and the student\'s own where they typed one', function () {
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[5]);
    app(ReferenceValues::class)->save(User::factory()->admin()->create(), ['3|Calculadora|B6' => 0.039]);
    $url = "/api/courses/{$course->slug}/templates/3/excel";

    // The file calculates what the platform calculated (TemplatesTest: the calculation takes 3.9 %).
    $path = $this->actingAs($student)->post($url, ['datos' => ['Calculadora' => ['B4' => 3000000]]])->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Calculadora', 'B6'))->toBe(['number', 0.039])
        ->and(workbookCell($path, 'Calculadora', 'B4'))->toBe(['number', 3000000.0]);

    $path = $this->actingAs($student)->post($url, ['datos' => ['Calculadora' => ['B4' => 3000000, 'B6' => 0.05]]])->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Calculadora', 'B6'))->toBe(['number', 0.05]);
});

it('empties a name the student emptied, in the sheet and in its Excel, and keeps the template\'s figure where a figure is empty', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[7]);
    $url = "/api/courses/{$course->slug}/templates/4";

    // As the calculator sends them: the first chapter's name removed (the
    // request turns '' into null), its budget at zero; the second chapter's
    // budget without a value.
    $datos = ['Calculadora' => ['A5' => '', 'B5' => 0, 'B6' => null]];

    $cells = $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => $datos])->assertOk()->json('data.hoja.celdas');
    // Not «Movimiento de tierras»: the sheet once kept the example's name under an empty field.
    expect($cells['A5']['v'])->toBe('')
        // A name that was not sent is the template's.
        ->and($cells['A6']['v'])->toBe('Cimentación')
        ->and($cells['B5']['v'])->toEqual(0)
        ->and($cells['B6']['v'])->toEqual(180000)
        ->and($cells['B17']['v'])->toEqual(2100000 - 60000);

    $path = $this->actingAs($student)->post("{$url}/excel", ['datos' => $datos])->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Calculadora', 'A5'))->toBe(['empty', null])
        ->and(workbookCell($path, 'Calculadora', 'B5'))->toBe(['number', 0.0])
        ->and(workbookCell($path, 'Calculadora', 'B6'))->toBe(['number', 180000.0])
        ->and(workbookCell($path, 'Calculadora', 'B17'))->toBe(['formula', 'SUM(B5:B16)']);

    // A figure cannot be emptied that way: only a number fits its cell.
    $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => ['Calculadora' => ['B5' => 'sesenta mil']]])->assertUnprocessable();
});

it('keeps a name as the student wrote it, on screen and in its Excel, even when it looks like a formula or a figure', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[7]);
    $url = "/api/courses/{$course->slug}/templates/4";

    // The engine reads what it is given as Excel reads what is typed: «=B24»
    // would be the total, «2027» a number, «TRUE» a boolean, and a large range
    // left the template broken for every student.
    $datos = ['Calculadora' => ['A5' => '=B24', 'A6' => '2027', 'A7' => 'TRUE', 'A8' => '=COUNTBLANK(B1:Z10000)']];

    $cells = $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => $datos])->assertOk()->json('data.hoja.celdas');
    expect($cells['A5']['v'])->toBe('=B24')
        ->and($cells['A6']['v'])->toBe('2027')
        ->and($cells['A7']['v'])->toBe('TRUE')
        ->and($cells['A8']['v'])->toBe('=COUNTBLANK(B1:Z10000)')
        ->and(round($cells['B24']['v'], 2))->toEqual(900900);

    $path = $this->actingAs($student)->post("{$url}/excel", ['datos' => $datos])->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Calculadora', 'A5'))->toBe(['text', '=B24'])
        ->and(workbookCell($path, 'Calculadora', 'A6'))->toBe(['text', '2027'])
        ->and(workbookCell($path, 'Calculadora', 'A7'))->toBe(['text', 'TRUE'])
        ->and(workbookCell($path, 'Calculadora', 'A8'))->toBe(['text', '=COUNTBLANK(B1:Z10000)']);

    // And the next student's calculation is the template's own.
    $other = studentOf($course, $phases[7]);
    $cells = $this->actingAs($other)->postJson("{$url}/calculate", ['datos' => []])->assertOk()->json('data.hoja.celdas');
    expect($cells['A5']['v'])->toBe('Movimiento de tierras')
        ->and(round($cells['B24']['v'], 2))->toEqual(900900);
});

it('refuses a name an Excel file cannot hold, before the engine or the Excel sees it, and keeps every other character', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[7]);
    $url = "/api/courses/{$course->slug}/templates/4";

    // A vertical tab pasted with a chapter's name once made its download fail
    // (and left the copy behind): XML has no place for it. (At either end of a
    // name the request trims it already.)
    foreach (["Movimiento\u{000B}de tierras", "Cimen\u{0000}tación", "Red de\u{001F}saneamiento", "Estructura\u{FFFF}"] as $name) {
        $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => ['Calculadora' => ['A5' => $name]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['datos' => 'Calculadora!A5']);
        $this->actingAs($student)->postJson("{$url}/excel", ['datos' => ['Calculadora' => ['A5' => $name]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['datos' => 'Calculadora!A5']);
    }

    // A tab, a line break, an accent or Arabic are text like any other.
    $name = "Movimiento\tde tierras\nfase 1 · حفر";
    $cells = $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => ['Calculadora' => ['A5' => $name]]])->assertOk()->json('data.hoja.celdas');
    expect($cells['A5']['v'])->toBe($name);
    $path = $this->actingAs($student)->post("{$url}/excel", ['datos' => ['Calculadora' => ['A5' => $name]]])->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Calculadora', 'A5'))->toBe(['text', $name]);
});

it('takes a name of up to 120 characters, whatever its letters, and refuses a longer one naming its cell', function () {
    $catalog = TemplateCatalog::fromConfig();
    $dictionary = $catalog->calculatorDictionary($catalog->calculator('4'));

    foreach ([str_repeat('a', 120), str_repeat('ñ', 120), str_repeat('ح', 120)] as $name) {
        expect($catalog->inputs($dictionary, ['Calculadora' => ['A5' => $name]], 'datos'))->toBe(['Calculadora' => ['A5' => $name]]);
    }

    foreach ([str_repeat('a', 121), str_repeat('ñ', 121)] as $name) {
        try {
            $catalog->inputs($dictionary, ['Calculadora' => ['A5' => $name]], 'datos');
            $this->fail('A name of 121 characters was taken');
        } catch (ValidationException $e) {
            expect($e->errors())->toBe(['datos' => [__('The value of :cell is not valid.', ['cell' => 'Calculadora!A5'])]]);
        }
    }
});

it('deletes its copy of the workbook when a value cannot be written, and leaves the package\'s file untouched', function () {
    // A workbook of this test's own, so that a copy of it can only be this test's.
    $source = sys_get_temp_dir().'/source-'.Str::random(12).'.xlsx';
    copy(base_path('../curso/2_plantilla_financiera/plantillas_pequenas/4_control_costes_obra.xlsx'), $source);
    $zip = new ZipArchive;
    $zip->open($source);
    $zip->setArchiveComment(Str::random(32));
    $zip->close();
    $fingerprint = md5_file($source);

    // Refused by the writer itself, however libxml is set for the process:
    // collecting its errors instead of raising them, it wrote the cell empty
    // and said nothing. A number that is not finite was written «INF».
    $unwritable = [
        ['Calculadora' => ['A5' => "Movimiento\u{000B}de tierras"]],
        ['Calculadora' => ['A5' => "Cimentaci\xF3n"]],
        ['Calculadora' => ['B5' => INF]],
        ['Calculadora' => ['B5' => NAN]],
    ];
    foreach ([false, true] as $collected) {
        $before = libxml_use_internal_errors($collected);
        try {
            foreach ($unwritable as $values) {
                $cell = 'Calculadora!'.array_key_first($values['Calculadora']);
                expect(fn () => XlsxFiller::fill($source, $values))->toThrow(RuntimeException::class, "A workbook cannot hold the value given for {$cell}");
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    $copies = array_filter(glob(sys_get_temp_dir().'/xlsx*') ?: [], fn (string $file) => md5_file($file) === $fingerprint);
    expect($copies)->toBe([])
        ->and(md5_file($source))->toBe($fingerprint);
    unlink($source);
});

it('deletes the student\'s copy of a workbook once it is sent', function () {
    [$course, $phases, $financials] = templatesCourse();
    $student = studentOf($course, $phases[7]);
    $buyer = studentOf($course, $financials);
    $slug = $course->slug;

    // The copies hold the student's own figures: none stays in the server's temporary folder.
    expect(stillOnDiskOnceSent($this->actingAs($student)->post("/api/courses/{$slug}/templates/4/excel", ['datos' => ['Calculadora' => ['A5' => 'Movimiento de tierras']]])->assertOk()))->toBeFalse()
        ->and(stillOnDiskOnceSent($this->actingAs($buyer)->post("/api/courses/{$slug}/financials/excel", ['datos' => ['Datos de Partida' => ['C9' => 24]]])->assertOk()))->toBeFalse()
        ->and(stillOnDiskOnceSent($this->actingAs($buyer)->get("/api/courses/{$slug}/files/guia-analisis-viabilidad")->assertOk()))->toBeFalse();
});

it('takes a date within Excel\'s, as the engine reads it: from 1 March 1900 to 31 December 9999, or none', function () {
    [$course, , $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);
    $catalog = TemplateCatalog::fromConfig();
    $dictionary = $catalog->professionalDictionary();

    // Before 1 March 1900 the 1900 system counts a 29 February that never
    // was: a date of 1800 showed #NUM on screen and 1999 in its Excel.
    foreach (['1800-01-01', '1899-12-30', '1900-02-28', '01/01/1800', 60, -1, 2958466] as $date) {
        $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/excel", ['datos' => ['Datos de Partida' => ['D79' => $date]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['datos' => 'Datos de Partida!D79']);
    }

    foreach (['1900-03-01' => '1900-03-01', '9999-12-31' => '9999-12-31', '01/10/2027' => '01/10/2027', 'none' => 0, 'first' => 61, 'last' => 2958465] as $date) {
        expect($catalog->inputs($dictionary, ['Datos de Partida' => ['D79' => $date]], 'datos'))->toBe(['Datos de Partida' => ['D79' => $date]]);
    }
    expect($catalog->toWorkbook($dictionary, ['Datos de Partida' => ['D79' => '1900-03-01', 'C86' => '9999-12-31']]))
        ->toBe(['Datos de Partida' => ['D79' => 61, 'C86' => 2958465]]);

    $path = $this->actingAs($buyer)->post("/api/courses/{$course->slug}/financials/excel", ['datos' => ['Datos de Partida' => ['D79' => '1900-03-01']]])
        ->assertOk()->getFile()->getPathname();
    expect(workbookCell($path, 'Datos de Partida', 'D79'))->toBe(['number', 61.0]);
});

it('gives Module 1\'s owners the professional\'s «números gordos»: a calculator with no taxes in it, and its Excel with their inputs', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, $phases] = templatesCourse();
    $student = studentOf($course, $phases[1]);
    $url = "/api/courses/{$course->slug}/templates/numeros_gordos_solar";

    // Another module's owner does not have it; a download-only template is no calculator.
    $this->actingAs(studentOf($course, $phases[2]))->getJson($url)->assertForbidden();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/templates/base_datos_suelo")->assertNotFound();

    $show = $this->actingAs($student)->getJson($url)->assertOk()->json('data');
    expect($show['key'])->toBe('numeros_gordos_solar')
        ->and($show['number'])->toBeNull()
        ->and($show['title'])->toBe('Plantilla del profesional · Números gordos del solar')
        ->and($show['excel'])->toBe('numeros_gordos_solar.xlsx')
        ->and($show['entradas'])->toHaveCount(13)
        // No taxes in it: no legal parameters to show.
        ->and($show['legal'])->toBeNull();

    // The package's engine, with the professional's example: the plot's price and the profit (ventas − coste).
    $result = $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => []])->assertOk()->json('data');
    expect(round($result['hoja']['celdas']['C14']['v'], 2))->toBe(71392.05)
        ->and(round($result['hoja']['celdas']['C25']['v'], 2))->toBe(461192.64)
        // Each result with the format its Excel gives it, where the template's JSON has none.
        ->and($result['hoja']['celdas']['C25']['nf'])->toBe('#,##0.00\\ "€"')
        ->and($result['hoja']['celdas']['C26']['nf'])->toBe('0.00%');
    $result = $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => ['Números gordos' => ['C15' => 60]]])->assertOk()->json('data');
    expect(round($result['hoja']['celdas']['C14']['v'], 2))->toBe(round(1586.49 * 60, 2));
    // Only its input cells.
    $this->actingAs($student)->postJson("{$url}/calculate", ['datos' => ['Números gordos' => ['C25' => 1]]])->assertUnprocessable();

    $response = $this->actingAs($student)->post("{$url}/excel", ['datos' => ['Números gordos' => ['C15' => 60, 'C4' => 'Urbano']]])->assertOk();
    $path = $response->getFile()->getPathname();
    expect($response->headers->get('content-disposition'))->toContain('numeros_gordos_solar.xlsx')
        ->and(workbookCell($path, 'Números gordos', 'C15'))->toBe(['number', 60.0])
        ->and(workbookCell($path, 'Números gordos', 'C4'))->toBe(['text', 'Urbano'])
        ->and(workbookCell($path, 'Números gordos', 'C25'))->toBe(['formula', 'C24-C19*C10']);
});

it('offers the extra\'s buyers the example of the professional\'s guide, and the calendar warning beside month zero', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, , $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);

    $examples = collect($this->actingAs($buyer)->getJson("/api/courses/{$course->slug}/financials/inputs")->assertOk()->json('data.ejemplos'))->keyBy('key');
    expect($examples->keys()->all())->toBe(['24-viviendas', 'guia-profesional']);
    $guide = $examples['guia-profesional']['datos'];
    // D133 and D154 are legal parameters in the corrected template: not in the example.
    expect($guide['Datos de Partida'])->not->toHaveKeys(['D133', 'D154'])
        ->and($guide['Datos de Partida']['C9'])->toBe(22)
        // Its dates as the template stores them (01/01/2005).
        ->and($guide['Datos de Partida']['D79'])->toBe(38353)
        // «BLOQUE» in the guide, «bloque» in the template's list: the list's spelling.
        ->and($guide['Datos de Partida']['D121'])->toBe('bloque')
        ->and($guide)->toHaveKeys(['3ª Proyectos', '3ª Pólizas de Crédito']);

    // Its payments fall before the cash flow: the template says so in Datos de Partida E79.
    $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => $guide])
        ->assertOk()->assertJsonPath('data.calculo.convergido', true)
        ->assertJson(fn ($json) => $json->where('data.calendario', fn (string $text) => str_starts_with($text, 'AVISO'))->etc());
    $this->actingAs($buyer)->postJson("/api/courses/{$course->slug}/financials/calculate", ['datos' => $examples['24-viviendas']['datos']])
        ->assertOk()->assertJson(fn ($json) => $json->where('data.calendario', fn (string $text) => str_starts_with($text, 'Calendario O.K.'))->etc());
});

it('shows the extra\'s buyers any sheet of the template they pick, «Datos de Partida» first, and no name that is not a sheet', function () {
    config(['services.plantilla.transport' => 'process']);
    [$course, , $financials] = templatesCourse();
    $buyer = studentOf($course, $financials);
    $url = "/api/courses/{$course->slug}/financials/calculate";

    // The sheet holding every input is the template's first (number 0).
    $sheets = $this->actingAs($buyer)->postJson($url, ['datos' => ['Datos de Partida' => ['C9' => 24]], 'hojas' => ['8º Resumen', 'Datos de Partida']])
        ->assertOk()->json('data.hojas');
    expect($sheets['Datos de Partida']['celdas']['C9']['v'])->toEqual(24)
        ->and(count($sheets['8º Resumen']['celdas']))->toBeGreaterThan(800);

    // A name every object answers to is no sheet.
    $this->actingAs($buyer)->postJson($url, ['datos' => [], 'hojas' => ['constructor']])
        ->assertUnprocessable()->assertJsonPath('errors.hojas.0', 'The financial template has no sheet constructor.');
});
