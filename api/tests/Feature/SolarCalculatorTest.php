<?php

use App\Models\Course;
use App\Models\LegalParameter;
use App\Models\LegalRegionRate;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReferenceValues;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
 * The public sample of Plantilla 1 · Compra del solar (constitution III,
 * amendment of 2026-11-12): four inputs, three results, run by the package's
 * engine with the legal parameters in force. Everything else of the template
 * stays with the owners of Module 1.
 */

const SOLAR = '/api/public/solar-calculator';

/** A full sheet as the engine returns it, every result with a value of its own. */
function solarSheet(): array
{
    return ['calculo' => [], 'parametros' => [], 'hoja' => ['nombre' => 'Calculadora', 'celdas' => [
        'B13' => ['v' => 105000.11], 'B14' => ['v' => 3750.22], 'B15' => ['v' => 0], 'B16' => ['v' => 2500.33],
        'B17' => ['v' => 509250], 'B18' => ['v' => 614250.44], 'B19' => ['v' => 254.625], 'B20' => ['v' => 0.0075],
    ]]];
}

it('offers the template\'s communities, defaults and the rates in force, without an account', function () {
    $this->getJson(SOLAR)
        ->assertOk()
        ->assertJsonCount(19, 'data.communities')
        ->assertJsonPath('data.defaults.community', 'Comunitat Valenciana')
        ->assertJsonPath('data.defaults.seller_company', true)
        ->assertJsonPath('data.labels.land_cost', 'Coste del solar (sin IVA)')
        ->assertJsonPath('data.locked', ['IVA del solar (lo adelantas y lo recuperas)', 'Dinero que necesitas el día de la compra'])
        ->assertJsonPath('data.defaults.notary_rate', 0.005)
        ->assertJsonPath('data.defaults.due_diligence', 3000)
        ->assertJsonPath('data.defaulted.0.label', 'Plusvalía (si la asumes), API y otros')
        ->assertJsonPath('data.vat', 0.21)
        ->assertJsonCount(19, 'data.regions')
        ->assertJsonPath('data.regions.0.name', 'Andalucía');
});

it('gives its results and withholds the VAT line and the money needed on the day', function () {
    Http::fake(['*/pequenas/1/calcular' => Http::response(solarSheet())]);

    $response = $this->postJson(SOLAR, ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => true, 'buildable_m2' => 2000, 'notary_rate' => 0.006, 'due_diligence' => 4000])
        ->assertOk()
        ->assertExactJson(['data' => [
            'land_cost' => 509250, 'per_m2' => 254.625, 'tax_rate' => 0.0075, 'tax' => 'AJD',
            'tax_amount' => 3750.22, 'notary' => 2500.33, 'price' => 500000, 'due_diligence' => 4000,
        ]]);

    // The VAT line and the money needed on the day are Module 1's.
    foreach (['105000.11', '614250.44'] as $locked) {
        expect($response->getContent())->not->toContain($locked);
    }

    // Only the six public inputs reach the engine; the plusvalía keeps the template's default.
    Http::assertSent(fn ($request) => (array) $request->data()['datos'] === ['Calculadora' => [
        'B4' => 'Comunidad de Madrid', 'B5' => 500000, 'B6' => 'SI', 'B7' => 2000, 'B8' => 0.006, 'B10' => 4000,
    ]]);
});

it('refuses what the template would not take', function (array $input, string $field) {
    $valid = ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => false, 'buildable_m2' => 2000];

    $this->postJson(SOLAR, [...$valid, ...$input])->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'a community the template does not list' => [['community' => 'Bretaña'], 'community'],
    'no price' => [['price' => 0], 'price'],
    'no floor area' => [['buildable_m2' => -5], 'buildable_m2'],
    'a seller that is neither' => [['seller_company' => 'quizá'], 'seller_company'],
    'a notary share above 5 %' => [['notary_rate' => 0.5], 'notary_rate'],
]);

it('shows only figures: a result the engine did not calculate is «not available», never a 0 €', function () {
    $input = ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => true, 'buildable_m2' => 2000];
    $broken = solarSheet();
    $broken['hoja']['celdas']['B17'] = ['v' => '#VALUE!'];
    $missing = solarSheet();
    unset($missing['hoja']['celdas']['B14']);
    $other = solarSheet();
    $other['hoja']['celdas']['B15'] = ['v' => '#N/A'];
    Http::fake(['*/pequenas/1/calcular' => Http::sequence()->push($broken)->push($missing)->push($other)]);
    Log::spy();

    foreach (['B17', 'B14'] as $cell) {
        $response = $this->postJson(SOLAR, $input)->assertStatus(503)->assertHeader('Retry-After', '30');
        expect($response->json('data'))->toBeNull();
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $context['cell'] === $cell);
    }
    // The ITP line is not this seller's (a company sells with AJD): not needed, not checked.
    $this->postJson(SOLAR, $input)->assertOk()->assertJsonPath('data.tax_amount', 3750.22);
});

it('holds the notary\'s share and the due diligence to the bounds the admin\'s values are held to', function () {
    Http::fake(['*/pequenas/1/calcular' => Http::response(solarSheet())]);
    $input = ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => true, 'buildable_m2' => 2000];
    $admin = User::factory()->create(['role' => 'admin']);

    // The admin's: up to 5 % and 10,000,000 €.
    foreach (['1|Calculadora|B8' => 0.051, '1|Calculadora|B10' => 10000001] as $key => $value) {
        $this->actingAs($admin)->putJson('/api/admin/templates/reference', ['confirmed' => true, 'values' => [$key => $value]])
            ->assertUnprocessable()->assertJsonValidationErrors("values.{$key}");
    }
    $this->actingAs($admin)->putJson('/api/admin/templates/reference', ['confirmed' => true, 'values' => ['1|Calculadora|B8' => 0.05, '1|Calculadora|B10' => 10000000]])->assertOk();

    // The page starts from them, and its form takes them, and nothing above: the bounds it is given.
    $options = $this->getJson(SOLAR)->assertOk()->json('data');
    $defaults = $options['defaults'];
    expect($defaults['notary_rate'])->toEqual(0.05)->and($defaults['due_diligence'])->toEqual(10000000)
        ->and($options['limits'])->toEqual(['notary_rate' => 0.05, 'due_diligence' => 10000000]);
    $this->postJson(SOLAR, [...$input, 'notary_rate' => $defaults['notary_rate'], 'due_diligence' => $defaults['due_diligence']])->assertOk();
    $this->postJson(SOLAR, [...$input, 'notary_rate' => 0.051])->assertUnprocessable()->assertJsonValidationErrors('notary_rate');
    $this->postJson(SOLAR, [...$input, 'due_diligence' => 10000001])->assertUnprocessable()->assertJsonValidationErrors('due_diligence');
});

it('says when a calculation refused for coming too fast may be asked again, to a page on another origin too', function () {
    Http::fake(['*/pequenas/1/calcular' => Http::response(solarSheet())]);
    $input = ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => true, 'buildable_m2' => 2000];
    $origin = ['Origin' => collect(config('cors.allowed_origins'))->first()];

    // The route carries throttle:30,1.
    foreach (range(1, 30) as $ignored) {
        $this->postJson(SOLAR, $input, $origin)->assertOk();
    }

    $refused = $this->postJson(SOLAR, $input, $origin)->assertStatus(429);

    expect((int) $refused->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60)
        // The page asks again by itself when the server says it may: a browser
        // hides the header from a page on another origin unless it is exposed.
        ->and((string) $refused->headers->get('Access-Control-Expose-Headers'))->toContain('Retry-After');
});

it('runs the package\'s own engine with the rates the admin sets', function () {
    config(['services.plantilla.transport' => 'process']);
    $input = ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => false, 'buildable_m2' => 2000];

    // A private seller in Madrid: ITP 6 %, notary 0.5 % and due diligence 3,000 € by the template's defaults.
    $this->postJson(SOLAR, $input)->assertOk()
        ->assertJsonPath('data.land_cost', 535500)
        ->assertJsonPath('data.per_m2', 267.75)
        ->assertJsonPath('data.tax_rate', 0.06)
        ->assertJsonPath('data.tax', 'ITP')
        ->assertJsonPath('data.tax_amount', 30000)
        ->assertJsonPath('data.notary', 2500);

    LegalRegionRate::query()->where('name', 'Comunidad de Madrid')->update(['itp' => 0.07]);
    $this->postJson(SOLAR, $input)->assertOk()->assertJsonPath('data.land_cost', 540500);
});

it('serves the calculator\'s page to search engines, with the rates of every community', function () {
    config(['seo.spa_index' => base_path('../web/index.html'), 'app.url' => 'https://construye.example']);

    $html = $this->get('/calculadora-precio-solar')->assertOk()->getContent();

    expect($html)
        ->toContain('<title>Calculadora del precio de un solar: ITP, AJD e IVA — Construye Academy</title>')
        ->toContain('<link rel="canonical" href="https://construye.example/calculadora-precio-solar"')
        ->toContain('Calculadora del precio de un solar</h1>')
        // Madrid's ITP, as the legal parameters hold it, written the Spanish way.
        ->toContain('<th scope="row">Comunidad de Madrid</th>')
        ->toContain("<td>6\u{a0}%</td>")
        ->toContain("el IVA (21\u{a0}%)")
        ->not->toContain('noindex');

    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $match);
    $types = collect(json_decode($match[1], true)['@graph'])->pluck('@type')->all();
    expect($types)->toContain('WebApplication', 'FAQPage', 'BreadcrumbList');

    // Each language at its own address, with its own words.
    expect($this->get('/en/calculadora-precio-solar')->assertOk()->getContent())
        ->toContain('Building plot price calculator</h1>');

    // The day the rates were checked is that day in Madrid: 00:30 on the 17th there.
    Setting::setValue('legal.review', ['at' => '2026-12-16T23:30:00+00:00', 'by' => 'Admin']);
    expect($this->get('/calculadora-precio-solar')->assertOk()->getContent())
        ->toContain('17 de diciembre de 2026')
        ->not->toContain('16 de diciembre de 2026');
});

it('never shows a VAT rate of 0 % on the public pages when the general rate is no longer in force', function () {
    config(['seo.spa_index' => base_path('../web/index.html'), 'app.url' => 'https://construye.example']);
    // A package without IVA_GENERAL: the seeder retires it, and no query reads it any more.
    LegalParameter::query()->where('code', 'IVA_GENERAL')->sole()->delete();

    // The rate the pages quote is the one in force, or none: they name the tax, never a 0 % nobody set.
    expect($this->getJson(SOLAR)->assertOk()->json('data'))->toMatchArray(['vat' => null]);

    foreach ([
        '' => 'pagas el IVA, que adelantas', '/en' => 'you pay the VAT, which you', '/fr' => 'vous payez la TVA, que vous',
        '/ru' => 'вы платите НДС, кото', '/uk' => 'ви сплачуєте ПДВ, який', '/ar' => 'تدفع ضريبة القيمة المضافة، التي',
    ] as $prefix => $words) {
        expect($this->get("{$prefix}/calculadora-precio-solar")->assertOk()->getContent())
            ->toContain($words)
            ->not->toContain('{{vat}}');
    }
});

it('lists the calculator\'s page in the sitemap and links it from the menu of every public page', function () {
    config(['seo.spa_index' => base_path('../web/index.html'), 'app.url' => 'https://construye.example']);
    Course::factory()->create(['slug' => config('seo.main_course'), 'status' => 'published']);

    expect($this->get('/sitemap.xml')->assertOk()->getContent())
        ->toContain('<loc>https://construye.example/calculadora-precio-solar</loc>')
        ->toContain('<loc>https://construye.example/fr/calculadora-precio-solar</loc>');

    expect($this->get('/')->assertOk()->getContent())->toContain('href="/calculadora-precio-solar"');
});

it('starts from the reference values the admin keeps up to date', function () {
    config(['services.plantilla.transport' => 'process']);
    $admin = User::factory()->create(['role' => 'admin']);
    app(ReferenceValues::class)->save($admin, ['1|Calculadora|B8' => 0.007]);

    $this->getJson(SOLAR)->assertOk()->assertJsonPath('data.defaults.notary_rate', 0.007);

    // Left empty, the notary's share is the admin's: 0.7 % of 500,000 €.
    $this->postJson(SOLAR, ['community' => 'Comunidad de Madrid', 'price' => 500000, 'seller_company' => false, 'buildable_m2' => 2000])
        ->assertOk()->assertJsonPath('data.notary', 3500);
});
