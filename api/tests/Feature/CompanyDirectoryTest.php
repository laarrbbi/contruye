<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Province;
use App\Models\ProvinceGuide;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Madrid's Anexo A, with one row for phase 1 and one for phase 6. */
function madridGuide(): Province
{
    $madrid = Province::query()->firstOrCreate(['code' => 28], ['name_es' => 'Madrid', 'name_en' => 'Madrid']);
    ProvinceGuide::query()->create([
        'province_id' => $madrid->id,
        'ccaa' => 'Comunidad de Madrid',
        'section_es' => "### Madrid · capital: Madrid\n\n- **ITP:** 6 %",
        'data' => [
            'prov' => 'Madrid', 'cap' => 'Madrid', 'ccaa' => 'Comunidad de Madrid', 'ley' => 'Ley 9/2001', 'ocup' => 'Declaración responsable',
            'cedula' => null, 'itp' => '6 %', 'ajd' => '0,75 %', 'iva' => 'IVA 10 %', 'foral' => null,
            'phases' => [
                '1' => [['Catastro', 'La oficina del solar']],
                '6' => [['Ayuntamiento', 'La licencia de obra']],
            ],
        ],
    ]);

    return $madrid;
}

it('files a company under the category of its activity code', function () {
    expect(Company::categoryFor('4120'))->toBe('constructoras')
        ->and(Company::categoryFor('4211'))->toBe('obra_civil')
        ->and(Company::categoryFor('7111'))->toBe('arquitectura')
        ->and(Company::categoryFor('6820'))->toBe('otros')
        ->and(Company::categoryFor(null))->toBe('otros')
        ->and(Company::categoriesForPhase(1))->toContain('agencias_inmobiliarias', 'abogados')
        ->and(Company::categoriesForPhase(6))->toContain('constructoras', 'materiales')->not->toContain('abogados');
});

it('imports an Orbis export, and a newer one updates without touching the admin\'s choice', function () {
    Province::query()->firstOrCreate(['code' => 28], ['name_es' => 'Madrid']);
    $file = orbisFile([
        ['ACS, ACTIVIDADES DE CONSTRUCCION Y SERVICIOS, SA', '4120', '28036', 'MADRID', '+34 91 343 92 00', "www.grupoacs.com\nwww.acs.es", 'ESA28004885', 'A28004885', '148987'],
        ['ESTUDIO DE ARQUITECTURA SL', '7111', '28001', 'MADRID', '', '', 'ESB00000001', 'B00000001', ''],
    ]);
    $this->artisan('directory:import', ['files' => [$file]])->assertSuccessful();

    $acs = Company::where('source_ref', 'ESA28004885')->firstOrFail();
    expect(Company::count())->toBe(2)
        ->and($acs->category)->toBe('constructoras')
        ->and($acs->city)->toBe('Madrid')
        ->and($acs->website)->toBe('https://www.grupoacs.com')
        ->and($acs->employees)->toBe(148987)
        ->and($acs->province->code)->toBe(28)
        ->and(Company::where('source_ref', 'ESB00000001')->value('category'))->toBe('arquitectura');

    $acs->update(['is_visible' => false]);
    $this->artisan('directory:import', ['files' => [$file]])->assertSuccessful();
    expect(Company::count())->toBe(2)->and($acs->fresh()->is_visible)->toBeFalse();
});

it('imports new companies hidden when asked, and refuses a file without a column of names', function () {
    $file = orbisFile([
        ['ACS, ACTIVIDADES DE CONSTRUCCION Y SERVICIOS, SA', '4120', '28036', 'MADRID', '', '', 'ESA28004885', 'A28004885', ''],
    ]);
    $this->artisan('directory:import', ['files' => [$file], '--hidden' => true])->assertSuccessful();
    $acs = Company::query()->where('source_ref', 'ESA28004885')->sole();
    expect($acs->is_visible)->toBeFalse();

    // Shown by the admin, then the next export: the admin's choice stays.
    $acs->update(['is_visible' => true]);
    $this->artisan('directory:import', ['files' => [$file], '--hidden' => true])->assertSuccessful();
    expect($acs->fresh()->is_visible)->toBeTrue();

    // No column of company names: nothing is read, and the command fails.
    $zip = new ZipArchive;
    $zip->open($file);
    $zip->addFromString('xl/sharedStrings.xml', str_replace(htmlspecialchars("Nom de l'entreprise Latin alphabet"), 'Columna A', $zip->getFromName('xl/sharedStrings.xml')));
    $zip->close();
    Company::query()->delete();
    $this->artisan('directory:import', ['files' => [$file]])->expectsOutputToContain('no sheet with a company-name column')->assertFailed();
    expect(Company::query()->count())->toBe(0);
});

it('keeps the first of the phones a cell lists, and the leading zero a number cell lost', function () {
    Province::query()->firstOrCreate(['code' => 8], ['name_es' => 'Barcelona']);
    $file = orbisFile([
        ['CANTERAS DEL NORTE SL', 811, 8001, 'BARCELONA', "+34 911 111 111\n+34 922 222 222", '', 'ESB00000011', 'B00000011', ''],
        ['OTRA CONSTRUCTORA SL', '4120', '28001', 'MADRID', '+34 933 333 333; +34 944 444 444', '', 'ESB00000012', 'B00000012', ''],
    ]);
    $this->artisan('directory:import', ['files' => [$file]])->assertSuccessful();

    $quarry = Company::where('source_ref', 'ESB00000011')->firstOrFail();
    expect($quarry->phone)->toBe('+34 911 111 111')
        ->and($quarry->postal_code)->toBe('08001')
        ->and($quarry->province?->code)->toBe(8)
        ->and($quarry->activity_code)->toBe('0811')
        ->and($quarry->category)->toBe('materiales')
        ->and(Company::where('source_ref', 'ESB00000012')->value('phone'))->toBe('+34 933 333 333');
});

it('keeps one company when one export keys it by its tax id and the next by its BvD number, and says what it left out', function () {
    $withoutBvd = orbisFile([
        ['CONSTRUCCIONES UNO SL', '4120', '28001', 'MADRID', '', '', '', 'B00000005', ''],
    ]);
    $this->artisan('directory:import', ['files' => [$withoutBvd]])->assertSuccessful();
    $company = Company::sole();
    expect($company->source_ref)->toBe('B00000005');
    $company->update(['is_visible' => false]);

    $withBvd = orbisFile([
        ['CONSTRUCCIONES UNO SL', '4120', '28001', 'MADRID', '', '', 'ESB00000005', 'B00000005', '12'],
        ['CONSTRUCCIONES UNO SL', '4120', '28001', 'MADRID', '', '', 'ESB00000005', 'B00000005', '99'],
        ['CONSTRUCCIONES UNO SL', '4120', '28001', 'MADRID', '', '', '', 'B00000005', '98'],
        ['', '4120', '28001', 'MADRID', '', '', 'ESB00000006', 'B00000006', ''],
        ['SIN REFERENCIA SL', '4120', '28001', 'MADRID', '', '', '', '', ''],
    ]);
    $this->artisan('directory:import', ['files' => [$withBvd]])
        ->expectsOutputToContain(': 1 companies')
        ->expectsOutputToContain('2 rows left out')
        ->expectsOutputToContain('2 rows repeat a company')
        ->assertSuccessful();

    $company = Company::sole();
    expect($company->source_ref)->toBe('ESB00000005')
        ->and($company->employees)->toBe(12)
        ->and($company->is_visible)->toBeFalse();

    // And an export without BvD numbers again updates that same company.
    $this->artisan('directory:import', ['files' => [$withoutBvd]])->assertSuccessful();
    expect(Company::sole()->source_ref)->toBe('ESB00000005');
});

it('gives a module\'s companies only to students who own the module, and only visible ones', function () {
    $course = directoryCourse();
    [$solar, $obra] = $course->modules()->orderBy('order')->get();
    company(['name' => 'Constructora Visible']);
    company(['name' => 'Constructora Oculta', 'is_visible' => false]);
    company(['name' => 'Agencia Solar', 'category' => 'agencias_inmobiliarias']);

    // A guest gets nothing.
    $this->getJson("/api/courses/{$course->slug}/modules/{$obra->id}/companies")->assertUnauthorized();

    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $obra->id]);

    $names = collect($this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$obra->id}/companies")
        ->assertOk()->json('data'))->pluck('name');
    expect($names->all())->toBe(['Constructora Visible']);

    // Module 1 is not owned: no contacts.
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$solar->id}/companies")->assertForbidden();
});

it('serves a module\'s companies only under its own course, and only for a phase', function () {
    $course = directoryCourse();
    $obra = $course->modules()->where('number', 6)->sole();
    $financials = Module::factory()->create(['course_id' => $course->id, 'kind' => Module::KIND_FINANCIALS, 'number' => Module::FINANCIALS_NUMBER, 'order' => 13]);
    company(['name' => 'Constructora de la obra']);
    $student = moduleOwner($obra);
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $financials->id]);
    $other = Course::factory()->create(['status' => 'published']);
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $other->id]);

    $this->actingAs($student)->getJson("/api/courses/{$other->slug}/modules/{$obra->id}/companies")->assertNotFound();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$financials->id}/companies")->assertNotFound();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/modules/{$obra->id}/companies")->assertOk()->assertJsonPath('meta.total', 1);
});

it('lists the Partners page from the owned modules, naming the locked ones', function () {
    $course = directoryCourse();
    [$solar, $obra] = $course->modules()->orderBy('order')->get();
    company(['name' => 'Constructora Uno']);
    company(['name' => 'Agencia Solar', 'category' => 'agencias_inmobiliarias']);

    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $obra->id]);

    $response = $this->actingAs($student)->getJson("/api/courses/{$course->slug}/companies")->assertOk();
    expect(collect($response->json('data'))->pluck('name')->all())->toBe(['Constructora Uno'])
        ->and(collect($response->json('meta.phases'))->firstWhere('phase', 1)['is_locked'])->toBeTrue()
        ->and(collect($response->json('meta.phases'))->firstWhere('phase', 6)['is_locked'])->toBeFalse()
        // The phases describe the listing: they sit in meta, and the top level is data and meta only.
        ->and(array_keys($response->json()))->toBe(['data', 'meta']);

    // Not enrolled at all: nothing.
    $this->actingAs(User::factory()->create())->getJson("/api/courses/{$course->slug}/companies")->assertForbidden();
});

it('finds a module\'s companies and its Anexo A rows by its number in the package, wherever it is shown', function () {
    $course = directoryCourse();
    $solar = $course->modules()->where('number', 1)->sole();
    $obra = $course->modules()->where('number', 6)->sole();
    // Module 6 shown first, Module 1 sixth (by a free place: a position is unique).
    $solar->update(['order' => 100]);
    $obra->update(['order' => 1]);
    $solar->update(['order' => 6]);
    company(['name' => 'Constructora de la obra']);
    company(['name' => 'Agencia del solar', 'category' => 'agencias_inmobiliarias']);
    $madrid = madridGuide();
    $builder = moduleOwner($obra);

    $names = fn (string $url) => collect($this->actingAs($builder)->getJson($url)->assertOk()->json('data'))->pluck('name')->all();
    expect($names("/api/courses/{$course->slug}/modules/{$obra->id}/companies"))->toBe(['Constructora de la obra'])
        ->and($names("/api/courses/{$course->slug}/companies"))->toBe(['Constructora de la obra']);

    $phases = collect($this->actingAs($builder)->getJson("/api/courses/{$course->slug}/directory/{$madrid->id}")->assertOk()->json('data.phases'))->keyBy('phase');
    expect($phases[6])->toMatchArray(['module_id' => $obra->id, 'is_locked' => false])
        ->and($phases[6]['rows'][0]['name'])->toBe('Ayuntamiento')
        ->and($phases[1])->toMatchArray(['module_id' => $solar->id, 'is_locked' => true, 'rows' => [], 'rows_count' => 1]);

    // The admin reads every phase's rows.
    $admin = collect($this->actingAs(User::factory()->admin()->create())->getJson("/api/courses/{$course->slug}/directory/{$madrid->id}")->assertOk()->json('data.phases'))->keyBy('phase');
    expect($admin[1]['rows'][0]['name'])->toBe('Catastro')->and($admin[6]['is_locked'])->toBeFalse();
});

it('gives the Partners page nothing of a module the student has not bought, even when asked for it by name', function () {
    $course = directoryCourse();
    $solar = $course->modules()->where('number', 1)->sole();
    $obra = $course->modules()->where('number', 6)->sole();
    company(['name' => 'Constructora de la obra']);
    company(['name' => 'Agencia del solar', 'category' => 'agencias_inmobiliarias']);
    $builder = moduleOwner($obra);

    $locked = $this->actingAs($builder)->getJson("/api/courses/{$course->slug}/companies?module={$solar->id}")->assertOk();
    expect($locked->json('data'))->toBe([])
        ->and($locked->json('meta.total'))->toBe(0)
        ->and(collect($locked->json('meta.categories'))->sum('count'))->toBe(0);

    // The module the student owns, asked by name, is the one listed.
    expect(collect($this->actingAs($builder)->getJson("/api/courses/{$course->slug}/companies?module={$obra->id}")->assertOk()->json('data'))->pluck('name')->all())
        ->toBe(['Constructora de la obra']);
});

it('lists larger firms first, unknown sizes last, and counts the pages from the filter', function () {
    $course = directoryCourse();
    $obra = $course->modules()->orderBy('order')->get()[1];
    company(['name' => 'Sin Datos', 'employees' => null]);
    company(['name' => 'Pequeña', 'employees' => 3]);
    company(['name' => 'Grande', 'employees' => 900]);
    company(['name' => 'Aseguradora', 'category' => 'seguros', 'employees' => 50]);
    foreach (range(1, 24) as $n) {
        company(['name' => sprintf('Obra Civil %02d', $n), 'category' => 'obra_civil', 'employees' => 10]);
    }

    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $obra->id]);
    $url = "/api/courses/{$course->slug}/modules/{$obra->id}/companies";

    $all = $this->actingAs($student)->getJson($url)->assertOk();
    expect($all->json('data.0.name'))->toBe('Grande')
        ->and($all->json('meta.total'))->toBe(28)
        ->and($all->json('meta.last_page'))->toBe(2);
    $last = $this->actingAs($student)->getJson("{$url}?page=2")->assertOk();
    expect(collect($last->json('data'))->pluck('name')->last())->toBe('Sin Datos');

    $builders = $this->actingAs($student)->getJson("{$url}?category=constructoras")->assertOk();
    expect(collect($builders->json('data'))->pluck('name')->all())->toBe(['Grande', 'Pequeña', 'Sin Datos'])
        ->and($builders->json('meta.total'))->toBe(3)
        ->and($builders->json('meta.last_page'))->toBe(1);
});

it('searches a module\'s companies by name and province', function () {
    $course = directoryCourse();
    $obra = $course->modules()->where('number', 6)->sole();
    $madrid = Province::query()->firstOrCreate(['code' => 28], ['name_es' => 'Madrid', 'name_en' => 'Madrid']);
    $sevilla = Province::query()->firstOrCreate(['code' => 41], ['name_es' => 'Sevilla', 'name_en' => 'Seville']);
    company(['name' => 'Construcciones Atocha', 'province_id' => $madrid->id]);
    company(['name' => 'Construcciones Triana', 'province_id' => $sevilla->id]);
    company(['name' => 'Obras 50%', 'province_id' => $sevilla->id]);
    $student = moduleOwner($obra);
    $url = "/api/courses/{$course->slug}/modules/{$obra->id}/companies";
    $names = fn (string $query) => collect($this->actingAs($student)->getJson("{$url}?{$query}")->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

    expect($names('q=triana'))->toBe(['Construcciones Triana'])
        ->and($names("province={$sevilla->id}"))->toBe(['Construcciones Triana', 'Obras 50%'])
        ->and($names("q=construcciones&province={$madrid->id}"))->toBe(['Construcciones Atocha'])
        // A wildcard is a character like any other.
        ->and($names('q=%25'))->toBe(['Obras 50%']);

    $this->actingAs($student)->getJson("{$url}?province=sevilla&q=".str_repeat('a', 101))
        ->assertUnprocessable()->assertJsonValidationErrors(['province', 'q']);
});

it('lets the admin show and hide companies, one by one or by filter', function () {
    $admin = User::factory()->admin()->create();
    $a = company(['name' => 'Alfa Construcciones']);
    company(['name' => 'Beta Construcciones']);
    company(['name' => 'Gamma Abogados', 'category' => 'abogados']);

    // The player's per-module count is kept between requests: every change must reach it.
    expect(Company::visibleCountForPhase(6))->toBe(2);

    $this->actingAs($admin)->patchJson("/api/admin/companies/{$a->id}", ['is_visible' => false])->assertOk();
    expect($a->fresh()->is_visible)->toBeFalse()
        ->and(Company::visibleCountForPhase(6))->toBe(1);

    // The filter finds both builders (one already hidden): the admin confirmed 2.
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'category' => 'constructoras', 'expected' => 2])
        ->assertOk()->assertJsonPath('data.updated', 1);
    expect(Company::where('category', 'constructoras')->where('is_visible', true)->count())->toBe(0)
        ->and(Company::where('category', 'abogados')->value('is_visible'))->toBeTrue()
        ->and(Company::visibleCountForPhase(6))->toBe(0)
        ->and(Company::visibleCountForPhase(11))->toBe(1);

    $this->actingAs($admin)->getJson('/api/admin/companies?visible=0')->assertOk()->assertJsonPath('meta.total', 2);
    $this->actingAs(User::factory()->create())->getJson('/api/admin/companies')->assertForbidden();
});

it('counts the companies again once a change is committed, not while it is being made', function () {
    $company = company();
    expect(Company::visibleCountForPhase(6))->toBe(1);

    DB::transaction(function () use ($company): void {
        $company->update(['is_visible' => false]);
        // A page that loads now still finds the company, and keeps what it counted.
        Cache::put('directory.visible-counts', ['constructoras' => 1], now()->addHour());
    });

    expect(Company::visibleCountForPhase(6))->toBe(0);
});

it('changes every company a filter finds only when the admin confirmed that many', function () {
    $admin = User::factory()->admin()->create();
    company(['name' => 'Alfa Construcciones']);
    company(['name' => 'Beta Construcciones']);
    company(['name' => 'Gamma Abogados', 'category' => 'abogados']);
    $shown = fn () => Company::where('is_visible', true)->count();

    // The page still showed «Abogados» (1 company) when a cleared filter went
    // out: the request finds 3, not the 1 confirmed, and nothing is hidden.
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'expected' => 1])
        ->assertStatus(409)
        ->assertJsonPath('message', __('The list changed before this was applied. Check what the filter finds now and try again.'));
    expect($shown())->toBe(3);

    // No count confirmed, no change.
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('expected');
    expect($shown())->toBe(3);

    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'category' => 'abogados', 'expected' => 1])
        ->assertOk()->assertJsonPath('data.updated', 1);
    expect($shown())->toBe(2);
});

it('records who showed or hid companies, one or by a filter, and how many', function () {
    $admin = User::factory()->admin()->create();
    $alfa = company(['name' => 'Alfa Construcciones']);
    company(['name' => 'Beta Construcciones']);

    $this->actingAs($admin)->patchJson("/api/admin/companies/{$alfa->id}", ['is_visible' => false])->assertOk();
    $this->actingAs($admin)->patchJson("/api/admin/companies/{$alfa->id}", ['is_visible' => true])->assertOk();
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'category' => 'constructoras', 'expected' => 2])->assertOk();

    $entries = AuditLog::query()->where('user_id', $admin->id)->orderBy('id')->get();
    expect($entries->map(fn (AuditLog $entry) => [$entry->action, $entry->auditable_id])->all())
        ->toBe([['company.hidden', $alfa->id], ['company.shown', $alfa->id], ['companies.hidden', null]])
        ->and($entries->last()->meta)->toEqual(['count' => 2, 'filters' => ['category' => 'constructoras']]);
});

it('reads the visibility filter the same whether it comes as text, a number or a boolean', function () {
    $admin = User::factory()->admin()->create();
    company(['name' => 'Alfa Construcciones']);
    company(['name' => 'Beta Construcciones', 'is_visible' => false]);
    company(['name' => 'Gamma Abogados', 'category' => 'abogados']);
    $shown = fn () => Company::where('is_visible', true)->count();

    // «Hide the visible ones»: two companies, whichever way the filter is written.
    foreach (['1', 1, true] as $visible) {
        $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => true, 'visible' => $visible, 'expected' => 2])
            ->assertOk()->assertJsonPath('data.updated', 0);
    }
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'visible' => 1, 'expected' => 2])
        ->assertOk()->assertJsonPath('data.updated', 2);
    expect($shown())->toBe(0);

    foreach (['0', 0, false] as $visible) {
        $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => false, 'visible' => $visible, 'expected' => 3])
            ->assertOk()->assertJsonPath('data.updated', 0);
    }
    $this->actingAs($admin)->getJson('/api/admin/companies?visible=0')->assertOk()->assertJsonPath('meta.total', 3);
    $this->actingAs($admin)->postJson('/api/admin/companies/visibility', ['is_visible' => true, 'visible' => 'maybe', 'expected' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors('visible');
});

it('filters the admin\'s list of companies and counts the visible ones, refusing a filter it cannot read', function () {
    $admin = User::factory()->admin()->create();
    $madrid = Province::query()->firstOrCreate(['code' => 28], ['name_es' => 'Madrid', 'name_en' => 'Madrid']);
    company(['name' => 'Alfa Construcciones', 'province_id' => $madrid->id]);
    company(['name' => 'Beta Construcciones', 'is_visible' => false]);
    company(['name' => 'Gamma Abogados', 'category' => 'abogados', 'province_id' => $madrid->id]);
    $list = fn (string $query) => $this->actingAs($admin)->getJson("/api/admin/companies?{$query}")->assertOk();

    expect($list('')->json('meta'))->toMatchArray(['total' => 3, 'visible' => 2])
        ->and($list('q=construcciones')->json('meta'))->toMatchArray(['total' => 2, 'visible' => 1])
        ->and(collect($list('category=abogados')->json('data'))->pluck('name')->all())->toBe(['Gamma Abogados'])
        ->and(collect($list("province={$madrid->id}")->json('data'))->pluck('name')->all())->toBe(['Alfa Construcciones', 'Gamma Abogados']);

    $this->actingAs($admin)->getJson('/api/admin/companies?category=astrologos&province=madrid&visible=quizas')
        ->assertUnprocessable()->assertJsonValidationErrors(['category', 'province', 'visible']);
});
