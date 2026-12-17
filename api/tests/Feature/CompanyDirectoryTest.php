<?php

use App\Models\Company;
use App\Models\Enrollment;
use App\Models\Module;
use App\Models\Province;
use App\Models\User;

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
