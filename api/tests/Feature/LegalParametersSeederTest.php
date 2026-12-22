<?php

use App\Models\LegalParameter;
use App\Models\LegalRegionRate;
use App\Models\User;
use App\Services\LegalParameters;
use Database\Seeders\LegalParametersSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The legal parameters follow the package's parametros_legales.json, which
 * the engine reads itself and holds the platform to: a code or a community
 * the package does not have makes it refuse every calculation.
 */
function legalPackageFile(): array
{
    return json_decode((string) file_get_contents(config('curso.path').'/'.LegalParametersSeeder::PACKAGE_FILE), true);
}

/** Where the packages of these tests are written, until each test ends. */
function legalPackages(): string
{
    return storage_path('framework/testing/legal-packages');
}

/** Points the course package at a copy that holds only this parametros_legales.json. */
function useLegalPackage(array $package): void
{
    $dir = legalPackages().'/'.Str::uuid();
    File::ensureDirectoryExists(dirname($dir.'/'.LegalParametersSeeder::PACKAGE_FILE));
    File::put($dir.'/'.LegalParametersSeeder::PACKAGE_FILE, json_encode($package, JSON_UNESCAPED_UNICODE));
    config(['curso.path' => $dir]);
}

afterEach(fn () => File::deleteDirectory(legalPackages()));

/** Everything the seeder may write, to compare before and after. */
function legalTables(): array
{
    return [
        DB::table('legal_parameters')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        DB::table('legal_region_rates')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        DB::table('settings')->where('key', 'legal.review')->value('value'),
    ];
}

/**
 * The package of the next tests: one rate added, one gone, a community
 * renamed, a label and a legal basis corrected, a later review.
 */
function nextLegalPackage(): array
{
    $package = legalPackageFile();
    $package['revisado'] = '2027-01-15';
    $package['parametros'][0]['etiqueta'] = 'IVA general';
    $package['parametros'][0]['base_legal'] = 'Ley 37/1992 del IVA, art. 90.Uno';
    $package['parametros'] = array_values(array_filter($package['parametros'], fn (array $p) => $p['codigo'] !== 'INTERES_LEGAL'));
    $package['parametros'][] = [
        'codigo' => 'IVA_SUPERREDUCIDO', 'etiqueta' => 'IVA, tipo superreducido', 'celda' => 'C11', 'valor' => 0.04,
        'base_legal' => 'Ley 37/1992 del IVA, art. 91.Dos', 'fuente' => 'AEAT', 'donde_se_usa' => 'Vivienda protegida',
    ];
    foreach ($package['comunidades'] as &$community) {
        if ($community['nombre'] === 'Comunitat Valenciana') {
            $community = [...$community, 'nombre' => 'Comunidad Valenciana', 'itp' => 0.1, 'ajd' => 0.015];
        }
    }

    return $package;
}

it('brings the legal parameters up to a new package: the admin\'s values kept, the new added, the gone retired and never deleted', function () {
    $admin = User::factory()->admin()->create(['name' => 'Marta']);
    $legal = app(LegalParameters::class);
    $legal->save($admin, ['IVA_GENERAL' => 22], ['Andalucía' => ['itp' => 8], 'Comunitat Valenciana' => ['itp' => 9.5]]);
    $course = config('curso.path');
    useLegalPackage($package = nextLegalPackage());

    $this->seed(LegalParametersSeeder::class);

    // The engine is sent exactly what its package holds, in the package's order.
    $engine = $legal->forEngine();
    expect(array_keys($engine))->toBe([...array_column($package['parametros'], 'codigo'), 'comunidades'])
        ->and(array_keys($engine['comunidades']))->toBe(array_column($package['comunidades'], 'nombre'))
        // The admin's values stay; what is new comes with the package's.
        ->and($engine['IVA_GENERAL'])->toBe(0.22)
        ->and($engine['IVA_SUPERREDUCIDO'])->toBe(0.04)
        ->and($engine['comunidades']['Andalucía'])->toBe(['itp' => 0.08, 'ajd' => 0.012])
        ->and($engine['comunidades']['Comunidad Valenciana'])->toBe(['itp' => 0.1, 'ajd' => 0.015]);

    // The package's texts, and its review date: values the admin has not reviewed are in force.
    $view = $legal->view();
    expect(collect($view['parameters'])->firstWhere('code', 'IVA_GENERAL'))
        ->toMatchArray(['label' => 'IVA general', 'legal_basis' => 'Ley 37/1992 del IVA, art. 90.Uno', 'value' => 0.22])
        ->and(collect($view['regions'])->pluck('name'))->not->toContain('Comunitat Valenciana')
        ->and($legal->review())->toBe(['at' => '2027-01-15', 'by' => null]);

    // What the package no longer has is kept, retired, with its last value.
    expect(LegalParameter::onlyTrashed()->pluck('code')->all())->toBe(['INTERES_LEGAL'])
        ->and(LegalRegionRate::onlyTrashed()->sole()->only(['name', 'itp']))->toBe(['name' => 'Comunitat Valenciana', 'itp' => 0.095])
        ->and(LegalParameter::withTrashed()->count())->toBe(7);

    // Neither the admin's form nor the public calculator offer it.
    config(['curso.path' => $course]);
    $this->actingAs($admin)->putJson('/api/admin/templates/legal', [
        'confirmed' => true,
        'parameters' => ['IVA_GENERAL' => 22],
        'regions' => ['Comunitat Valenciana' => ['itp' => 9, 'ajd' => 1.4]],
    ])->assertUnprocessable()->assertJsonValidationErrors('regions');
    expect(collect($this->getJson('/api/public/solar-calculator')->assertOk()->json('data.regions'))->pluck('name'))
        ->toContain('Comunidad Valenciana')->not->toContain('Comunitat Valenciana');

    // The same package again changes nothing.
    useLegalPackage($package);
    $before = legalTables();
    $this->travel(1)->days();
    $this->seed(LegalParametersSeeder::class);
    expect(legalTables())->toBe($before);
});

it('keeps the admin\'s review date when a new package brings no new rate', function () {
    $admin = User::factory()->admin()->create(['name' => 'Marta']);
    $legal = app(LegalParameters::class);
    $legal->save($admin, ['IVA_GENERAL' => 22], []);
    $reviewed = $legal->review();
    $package = legalPackageFile();
    $package['revisado'] = '2027-01-15';
    $package['parametros'][0]['donde_se_usa'] .= ', IVA de la obra';
    $package['comunidades'] = array_values(array_filter($package['comunidades'], fn (array $c) => $c['nombre'] !== 'Ciudad Autónoma de Melilla'));
    useLegalPackage($package);

    $this->seed(LegalParametersSeeder::class);

    expect($legal->review())->toBe($reviewed)
        ->and($legal->forEngine()['comunidades'])->not->toHaveKey('Ciudad Autónoma de Melilla')
        ->and(collect($legal->view()['parameters'])->firstWhere('code', 'IVA_GENERAL')['used_in'])->toEndWith(', IVA de la obra');
});

it('brings a retired rate back as the package delivers it', function () {
    $admin = User::factory()->admin()->create();
    $legal = app(LegalParameters::class);
    $legal->save($admin, ['INTERES_LEGAL' => 4], []);
    $again = [...legalPackageFile(), 'revisado' => '2027-03-01'];
    useLegalPackage(nextLegalPackage());
    $this->seed(LegalParametersSeeder::class);
    expect($legal->forEngine())->not->toHaveKey('INTERES_LEGAL');

    useLegalPackage($again);
    $this->seed(LegalParametersSeeder::class);

    expect($legal->forEngine())->toHaveKey('INTERES_LEGAL', 0.0325)
        ->and($legal->forEngine())->not->toHaveKey('IVA_SUPERREDUCIDO')
        ->and($legal->forEngine()['comunidades'])->toHaveKey('Comunitat Valenciana', ['itp' => 0.09, 'ajd' => 0.014])
        ->and(LegalParameter::onlyTrashed()->pluck('code')->all())->toBe(['IVA_SUPERREDUCIDO'])
        ->and($legal->review())->toBe(['at' => '2027-03-01', 'by' => null]);
});

it('writes nothing from a package it cannot use, and says why', function (Closure $break, string $why) {
    $package = nextLegalPackage();
    $break($package);
    useLegalPackage($package);
    $before = legalTables();

    expect(fn () => $this->seed(LegalParametersSeeder::class))->toThrow(RuntimeException::class, $why);
    expect(legalTables())->toBe($before);
})->with([
    'a rate that is not a fraction' => [function (array &$p) {
        $p['comunidades'][3]['itp'] = 8;
    }, 'comunidades.3.itp'],
    'a negative rate' => [function (array &$p) {
        $p['parametros'][1]['valor'] = -0.1;
    }, 'parametros.1.valor'],
    'a code twice' => [function (array &$p) {
        $p['parametros'][2]['codigo'] = 'IVA_GENERAL';
    }, 'parametros.2.codigo'],
    'a community without a name' => [function (array &$p) {
        unset($p['comunidades'][0]['nombre']);
    }, 'comunidades.0.nombre'],
    'no review date' => [function (array &$p) {
        unset($p['revisado']);
    }, 'revisado'],
    'communities as a map' => [function (array &$p) {
        $p['comunidades'] = ['Andalucía' => $p['comunidades'][0]];
    }, 'comunidades'],
]);

it('writes nothing when it fails half-way', function () {
    useLegalPackage(nextLegalPackage());
    $before = legalTables();
    // The parameters are written, then a community cannot be.
    Event::listen('eloquent.saving: '.LegalRegionRate::class, function (LegalRegionRate $rate) {
        if ($rate->name === 'Comunidad Valenciana') {
            throw new RuntimeException('Disco lleno');
        }
    });

    expect(fn () => $this->seed(LegalParametersSeeder::class))->toThrow(RuntimeException::class, 'Disco lleno');
    expect(legalTables())->toBe($before);
});

it('cannot be rolled back while a rate is retired: it would be in force again, and the engine refuses it', function () {
    $migration = require database_path('migrations/2026_12_17_160000_retire_the_legal_rates_a_package_no_longer_has.php');
    LegalRegionRate::query()->where('name', 'Ciudad Autónoma de Melilla')->sole()->delete();

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'legal_region_rates');
    expect(Schema::hasColumn('legal_region_rates', 'retired_at'))->toBeTrue()
        ->and(Schema::hasColumn('legal_parameters', 'retired_at'))->toBeTrue();
});
