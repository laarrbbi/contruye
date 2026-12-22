<?php

use App\Mail\InvoiceIssuedMail;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Module;
use App\Models\Order;
use App\Models\OrderModule;
use App\Models\User;
use App\Services\InvoiceBuilder;
use App\Services\SpanishNumberSpeller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;

it('blocks invoicing endpoints for guests and non-admins', function () {
    $this->getJson('/api/admin/invoicing/settings')->assertUnauthorized();

    $student = User::factory()->create();
    $order = paidModulesOrder($student);

    $this->actingAs($student)->getJson('/api/admin/invoicing/settings')->assertForbidden();
    $this->actingAs($student)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertForbidden();
});

it('round-trips seller settings and reports missing required fields', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->getJson('/api/admin/invoicing/settings')
        ->assertOk()
        ->assertJsonPath('complete', false)
        ->assertJsonPath('missing', Invoice::REQUIRED_SELLER_FIELDS);

    $this->actingAs($admin)->putJson('/api/admin/invoicing/settings', [
        'business_name' => '[DEMO] Construye Academy',
        'legal_form' => 'S.L.',
    ])->assertOk()->assertJsonPath('complete', false);

    completeSellerSettings();

    $this->actingAs($admin)->getJson('/api/admin/invoicing/settings')
        ->assertOk()
        ->assertJsonPath('complete', true)
        ->assertJsonPath('missing', [])
        ->assertJsonPath('seller.business_name', '[DEMO] Construye Academy');
});

it('refuses a seller field over 500 characters, naming each one, and keeps the seller as it was', function () {
    $admin = User::factory()->admin()->create();
    completeSellerSettings();

    $this->actingAs($admin)->putJson('/api/admin/invoicing/settings', [
        'business_name' => str_repeat('a', 501),
        'nif' => 'B12345674',
        'address' => str_repeat('b', 501),
    ])->assertUnprocessable()->assertJsonValidationErrors(['business_name', 'address']);

    $this->actingAs($admin)->getJson('/api/admin/invoicing/settings')
        ->assertOk()
        ->assertJsonPath('complete', true)
        ->assertJsonPath('seller.business_name', '[DEMO] Construye Academy');
    expect(AuditLog::query()->where('action', 'invoicing.settings_updated')->exists())->toBeFalse();
});

it('refuses to invoice unpaid orders, incomplete settings, and duplicates', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);

    // Seller settings incomplete → blocked with the missing list.
    $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertConflict()
        ->assertJsonStructure(['missing']);

    completeSellerSettings();

    // Unpaid order → blocked.
    $pending = Order::factory()->create([
        'user_id' => $student->id,
        'course_id' => $order->course_id,
        'status' => 'pending',
        'amount' => 490,
        'scope' => 'full',
        'method' => 'cash',
    ]);
    $this->actingAs($admin)->postJson("/api/admin/orders/{$pending->id}/invoice", invoicePayload())
        ->assertConflict();

    // First issuance passes, second is refused.
    $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated();
    $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertConflict();
});

it('issues no invoice for an order whose money went back', function () {
    $admin = User::factory()->admin()->create();
    completeSellerSettings();
    $order = paidModulesOrder(User::factory()->create());
    expect($order->markRefunded(13200))->toBeTrue();

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertConflict()
        ->assertJsonPath('message', 'Only paid orders can be invoiced.');

    expect(Invoice::query()->count())->toBe(0);
});

it('issues no invoice for an order refunded while the request was on its way', function () {
    $admin = User::factory()->admin()->create();
    completeSellerSettings();
    $order = paidModulesOrder(User::factory()->create());
    // The refund (Stripe's webhook, another admin) commits right after this request first read the order.
    changeOrderOnFirstRead($order, ['status' => 'refunded', 'refunded_c' => 13200, 'refunded_at' => now()]);

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertConflict()
        ->assertJsonPath('message', 'Only paid orders can be invoiced.');

    expect(Invoice::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'invoice.created')->exists())->toBeFalse();
});

it('computes the net/IVA breakdown from IVA-inclusive amounts, exactly', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    $response = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated();

    $data = $response->json('data');

    // 3 lines at 49 € IVA included: each 4 900 / 1.21 = 4 049,59 c, and together
    // 14 700 / 1.21 = 12 148,76 c → 12 149, so two lines carry 4 050 and one 4 049.
    expect(array_column($data['lines'], 'unit_net_c'))->toBe([4050, 4050, 4049])
        ->and($data['subtotal_net_c'])->toBe(12149)
        // Paid 132 €: the base is 13 200 / 1.21 = 10 909,09 c → 109,09 €, the discount the rest.
        ->and($data['total_net_c'])->toBe(10909)
        ->and($data['discount_net_c'])->toBe(12149 - 10909)
        // Net + IVA is what was actually paid, to the cent, and the IVA is 21 % of the base.
        ->and($data['iva_c'])->toBe(2291)
        ->and($data['total_net_c'] + $data['iva_c'])->toBe(13200)
        ->and($data['total_gross_c'])->toBe(13200)
        ->and($data['number'])->toBe('FAC-'.now()->year.'-00001');
});

it('prints a base whose IVA is the rate applied to it, on one line or many', function () {
    $builder = new InvoiceBuilder;
    $checked = 0;

    // Module orders of 1 to 12 lines at the catalogue's prices, paid in full or with the
    // tier, campaign and coupon reductions combined, nothing included; at each IVA rate.
    foreach ([0, 4, 10, 21] as $rate) {
        foreach ([4400, 4900, 5500] as $unitC) {
            foreach (range(1, 12) as $count) {
                $lines = array_fill(0, $count, ['designation' => 'Módulo', 'unit_gross_c' => $unitC]);
                $sumC = $count * $unitC;
                foreach ([100, 90, 80, 72, 70, 63, 50, 0] as $paidPercent) {
                    $paidC = intdiv($sumC * $paidPercent, 10000) * 100;
                    $invoice = $builder->retotal($lines, (float) $rate, $paidC);

                    // The base is the paid amount's net to the cent, the IVA the rest...
                    expect($invoice['total_net_c'] + $invoice['iva_c'])->toBe($paidC)
                        ->and(abs($invoice['total_net_c'] - $paidC * 100 / (100 + $rate)))->toBeLessThanOrEqual(0.5)
                        // ...so the IVA is the rate applied to the base, to the cent.
                        ->and(abs($invoice['iva_c'] - $invoice['total_net_c'] * $rate / 100))->toBeLessThan(1)
                        // The lines are each their own net to the cent and add up to the subtotal;
                        // the discount is what lies between the subtotal and the base.
                        ->and(array_sum(array_column($invoice['lines'], 'total_net_c')))->toBe($invoice['subtotal_net_c'])
                        ->and(abs($invoice['subtotal_net_c'] - $sumC * 100 / (100 + $rate)))->toBeLessThanOrEqual(0.5)
                        ->and($invoice['subtotal_net_c'] - $invoice['discount_net_c'])->toBe($invoice['total_net_c'])
                        ->and($invoice['discount_net_c'])->toBeGreaterThanOrEqual($paidPercent === 100 ? 0 : 1);
                    foreach ($invoice['lines'] as $line) {
                        expect(abs($line['total_net_c'] - $unitC * 100 / (100 + $rate)))->toBeLessThan(1);
                    }
                    if ($paidPercent === 100) {
                        expect($invoice['discount_net_c'])->toBe(0);
                    }
                    $checked++;
                }
            }
        }
    }
    expect($checked)->toBe(4 * 3 * 12 * 8);

    // An invoice cannot bill more than its lines.
    expect(fn () => $builder->retotal([['designation' => 'Módulo', 'unit_gross_c' => 5500]], 21.0, 5600))->toThrow(LogicException::class);
});

it('numbers invoices sequentially within a year', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    completeSellerSettings();

    foreach ([1, 2, 3] as $expected) {
        $student = User::factory()->create();
        $order = paidModulesOrder($student);

        $this->actingAs($admin)
            ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
            ->assertCreated()
            ->assertJsonPath('data.number', sprintf('FAC-%d-%05d', now()->year, $expected));
    }
});

it('bills full-access orders at the agreed price without fabricating a discount', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 490]);
    completeSellerSettings();

    // A coupon brought the price to 245 but discount_percent only stores
    // the (synthetic) volume tier — the pre-discount price is NOT
    // reconstructable, so the invoice must simply bill what was agreed.
    $order = Order::factory()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'amount' => 245,
        'discount_percent' => 31,
        'currency' => 'EUR',
        'method' => 'cash',
        'scope' => 'full',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $data = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    expect($data['lines'])->toHaveCount(1)
        ->and($data['lines'][0]['unit_gross_c'])->toBe(24500)
        ->and($data['discount_net_c'])->toBe(0)
        ->and($data['total_net_c'] + $data['iva_c'])->toBe(24500);
});

it('corrects from the stored snapshot even when the order lines are gone', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    $created = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    // Deleting a sold module is now refused outright — the order lines an
    // invoice is built from cannot be taken away behind its back.
    $soldModule = $order->orderModules()->first()->module_id;
    $this->actingAs($admin)->deleteJson("/api/admin/modules/{$soldModule}")
        ->assertConflict();
    expect($order->orderModules()->count())->toBe(3);

    // Even so, a correction must never rebuild from live data: force the
    // lines away directly and check the snapshot still stands on its own.
    $order->orderModules()->delete();

    $updated = $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$created['id']}", invoicePayload(['buyer_name' => 'Corrigé']))
        ->assertOk()
        ->json('data');

    // The legal snapshot survives: same three designations, same totals.
    expect($updated['lines'])->toHaveCount(3)
        ->and(array_column($updated['lines'], 'designation'))
        ->toBe(array_column($created['lines'], 'designation'))
        ->and($updated['total_net_c'])->toBe($created['total_net_c'])
        ->and($updated['iva_c'])->toBe($created['iva_c']);

    // And a fresh order in the same broken state refuses to invoice rather
    // than fabricate an "acceso completo" line.
    $other = paidModulesOrder(User::factory()->create());
    $other->orderModules()->delete();
    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$other->id}/invoice", invoicePayload())
        ->assertConflict();
});

it('rejects out-of-range issue dates', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    // Out of range in Madrid's calendar, the one the rule uses: between 23:00
    // and midnight UTC, tomorrow in UTC is already today there.
    $today = now(config('app.business_timezone'));
    foreach ([$today->copy()->addDay(), $today->copy()->subDays(90)] as $bad) {
        $this->actingAs($admin)
            ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload([
                'issued_at' => $bad->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('issued_at');
    }
});

it('lists every field an invoice request gets wrong, and takes only the four Spanish IVA rates', function () {
    $admin = User::factory()->admin()->create();
    completeSellerSettings();
    $order = paidModulesOrder(User::factory()->create());

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", [])
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors'])
        ->assertJsonValidationErrors(['buyer_name', 'buyer_address', 'iva_rate']);

    foreach ([19, 7, 21.5, '21%', -21] as $rate) {
        $this->actingAs($admin)
            ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload(['iva_rate' => $rate]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['iva_rate']);
    }

    expect(Invoice::query()->count())->toBe(0);

    // A correction takes the same rates, and a refused one changes nothing.
    $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())->assertCreated();
    $invoice = Invoice::query()->sole();

    $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$invoice->id}", invoicePayload(['iva_rate' => 19]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['iva_rate']);

    expect((float) $invoice->fresh()->iva_rate)->toBe(21.0)
        ->and($invoice->fresh()->iva_c)->toBe($invoice->iva_c)
        ->and(AuditLog::query()->where('action', 'invoice.updated')->exists())->toBeFalse();
});

it('lets the admin correct an invoice without touching number or date', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    $created = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    $updated = $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$created['id']}", invoicePayload([
            'buyer_name' => 'Promociones Ejemplo S.L.',
            'buyer_nif' => 'B87654321',
            'iva_rate' => 0,
        ]))
        ->assertOk()
        ->json('data');

    expect($updated['number'])->toBe($created['number'])
        ->and($updated['issued_at'])->toBe($created['issued_at'])
        ->and($updated['buyer_name'])->toBe('Promociones Ejemplo S.L.')
        ->and($updated['buyer_nif'])->toBe('B87654321')
        // 0 % IVA → net equals what was paid.
        ->and($updated['iva_c'])->toBe(0)
        ->and($updated['total_net_c'])->toBe(13200);
});

it('serves the PDF to the buyer and the admin, and to nobody else', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $other = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    // No invoice yet → 404 for the owner.
    $this->actingAs($student)->get("/api/orders/{$order->id}/invoice")->assertNotFound();

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated();

    $this->actingAs($other)->get("/api/orders/{$order->id}/invoice")->assertNotFound();

    $this->actingAs($student)->get("/api/orders/{$order->id}/invoice")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $invoiceId = Invoice::query()->firstOrFail()->id;
    $this->actingAs($admin)->get("/api/admin/invoices/{$invoiceId}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('prints the total in words on the invoice, the same document for the buyer and the admin', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create();
    completeSellerSettings();
    $order = paidModulesOrder($student);
    $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())->assertCreated();
    $invoice = Invoice::query()->sole();

    $rendered = [];
    View::composer('pdf.invoice', function ($view) use (&$rendered): void {
        $rendered[] = [$view->getData()['invoice']->number, $view->getData()['amountInWords']];
    });

    expect($this->actingAs($student)->get("/api/orders/{$order->id}/invoice")->assertOk()->headers->get('content-disposition'))
        ->toContain('factura-'.$invoice->number.'.pdf');
    expect($this->actingAs($admin)->get("/api/admin/invoices/{$invoice->id}/pdf")->assertOk()->headers->get('content-disposition'))
        ->toContain('factura-'.$invoice->number.'.pdf');

    // 132 € paid, IVA included: the total in words, never the base (109,09 €).
    expect($rendered)->toBe([
        [$invoice->number, 'ciento treinta y dos euros'],
        [$invoice->number, 'ciento treinta y dos euros'],
    ]);
});

it('exposes the invoice on both order resources once issued', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated();

    $this->actingAs($student)->getJson('/api/orders')
        ->assertOk()
        ->assertJsonPath('data.0.invoice.number', 'FAC-'.now()->year.'-00001');

    $this->actingAs($admin)->getJson("/api/admin/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.invoice.number', 'FAC-'.now()->year.'-00001');
});

it('lists invoices newest year and number first, and finds one by its number, buyer or e-mail', function () {
    $admin = User::factory()->admin()->create();
    $ana = User::factory()->create(['name' => 'Ana Ruiz Prieto', 'email' => 'ana.ruiz@example.es']);
    $issue = fn (int $year, int $sequence, array $attributes = []) => Invoice::factory()->create([
        'number' => sprintf('FAC-%d-%05d', $year, $sequence),
        'year' => $year,
        'sequence' => $sequence,
        ...$attributes,
    ]);

    $issue(2025, 7);
    $issue(2026, 2);
    $issue(2026, 10, ['buyer_name' => 'Comunidad de Bienes Río Tajo']);
    $issue(2026, 3, ['order_id' => Order::factory()->paid()->for($ana)->create()->id]);

    $this->actingAs($admin)->getJson('/api/admin/invoices')
        ->assertOk()
        ->assertJsonPath('data.*.number', ['FAC-2026-00010', 'FAC-2026-00003', 'FAC-2026-00002', 'FAC-2025-00007']);

    foreach ([
        'FAC-2026-00002' => 'FAC-2026-00002',
        'Río Tajo' => 'FAC-2026-00010',
        'ana.ruiz@' => 'FAC-2026-00003',
        'Ruiz Prieto' => 'FAC-2026-00003',
    ] as $search => $number) {
        $this->actingAs($admin)->getJson('/api/admin/invoices?search='.urlencode($search))
            ->assertOk()
            ->assertJsonPath('data.*.number', [$number]);
    }
});

it('spells Spanish amounts correctly, including the awkward ones', function () {
    $cases = [
        [100, 'un euro'],
        [2100, 'veintiún euros'],
        [2200, 'veintidós euros'],
        [1600, 'dieciséis euros'],
        [3100, 'treinta y un euros'],
        [4900, 'cuarenta y nueve euros'],
        [10000, 'cien euros'],
        [10100, 'ciento un euros'],
        [50000, 'quinientos euros'],
        [70000, 'setecientos euros'],
        [90000, 'novecientos euros'],
        [100000, 'mil euros'],
        [149000, 'mil cuatrocientos noventa euros'],
        [2100000, 'veintiún mil euros'],
        [20100000, 'doscientos un mil euros'],
        [13200, 'ciento treinta y dos euros'],
        [100000000, 'un millón de euros'],
        [200000000, 'dos millones de euros'],
        [125000000, 'un millón doscientos cincuenta mil euros'],
        // "mil millones", never "un billón" (a million millions).
        [100000000000, 'mil millones de euros'],
        [150, 'un euro con cincuenta céntimos'],
        [2101, 'veintiún euros con un céntimo'],
        [4050, 'cuarenta euros con cincuenta céntimos'],
        [0, 'cero euros'],
    ];

    foreach ($cases as [$centimos, $expected]) {
        expect(SpanishNumberSpeller::amountInWords($centimos, 'EUR'))->toBe($expected);
    }
});

it('dates an invoice by the Madrid calendar, not UTC', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();

    // 31 December 23:30 UTC is already 1 January in Madrid (UTC+1 in winter):
    // the factura must carry the new year's date and start that year's
    // sequence.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));

    $data = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", [
            'buyer_name' => 'Javier Morales',
            'buyer_address' => 'Madrid',
            'iva_rate' => 21,
        ])
        ->assertCreated()
        ->json('data');

    expect($data['issued_at'])->toStartWith('2027-01-01')
        ->and($data['number'])->toBe('FAC-2027-00001');

    $this->travelBack();
});

it('prints the day the order was paid in Madrid, not the UTC day', function (string $paidAtUtc, string $madridDay) {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    $order->forceFill(['paid_at' => CarbonImmutable::parse($paidAtUtc, 'UTC')])->save();
    completeSellerSettings();
    $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00:00', 'UTC'));

    $data = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    expect($data['payment_date'])->toBe($madridDay)
        ->and(Invoice::query()->sole()->payment_date->toDateString())->toBe($madridDay);

    $this->travelBack();
})->with([
    // 00:30 on 1 January in Madrid (UTC+1): the UTC day is the year before.
    'winter, new year' => ['2026-12-31 23:30:00', '2027-01-01'],
    // 01:30 in Madrid in summer (UTC+2).
    'summer' => ['2026-07-14 23:30:00', '2026-07-15'],
    // Midday: both calendars agree.
    'midday' => ['2026-12-15 11:00:00', '2026-12-15'],
]);

it('names Financials, the extra, by its title: it has no module number', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 490, 'title_es' => 'CONSTRUYE']);
    $financials = Module::factory()->create([
        'course_id' => $course->id, 'order' => 13, 'number' => Module::FINANCIALS_NUMBER, 'kind' => Module::KIND_FINANCIALS,
        'title_es' => 'Financials — extra: la plantilla financiera profesional', 'price_eur' => 290,
    ]);
    $order = Order::factory()->create([
        'user_id' => $student->id, 'course_id' => $course->id, 'amount' => 290, 'discount_percent' => 0,
        'currency' => 'EUR', 'method' => 'stripe', 'scope' => 'modules', 'status' => 'paid', 'paid_at' => now(),
    ]);
    $order->orderModules()->create(['module_id' => $financials->id, 'unit_price' => 290]);
    completeSellerSettings();

    $lines = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data.lines');

    expect(array_column($lines, 'designation'))->toBe([
        'Curso online — CONSTRUYE — Financials — extra: la plantilla financiera profesional (acceso de por vida)',
    ]);
});

it('names the invoice lines in Spanish, whatever language the admin\'s browser reads', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['locale' => 'en']);
    $course = Course::factory()->create(['status' => 'published', 'title_es' => 'CONSTRUYE', 'title_en' => 'BUILD']);
    $module = Module::factory()->create(['course_id' => $course->id, 'order' => 1, 'number' => 1, 'title_es' => 'El solar', 'title_en' => 'The plot', 'price_eur' => 49]);
    $paid = ['user_id' => $student->id, 'course_id' => $course->id, 'discount_percent' => 0, 'currency' => 'EUR', 'method' => 'manual_transfer', 'status' => 'paid', 'paid_at' => now()];
    $modules = Order::factory()->create($paid + ['amount' => 49, 'scope' => 'modules']);
    OrderModule::query()->create(['order_id' => $modules->id, 'module_id' => $module->id, 'unit_price' => 49]);
    $full = Order::factory()->create($paid + ['amount' => 490, 'scope' => 'full']);
    completeSellerSettings();

    $lines = fn (Order $order) => array_column($this->actingAs($admin)->withHeader('Accept-Language', 'en')
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data.lines'), 'designation');

    expect($lines($modules))->toBe(['Curso online — CONSTRUYE — Módulo 1: El solar (acceso de por vida)'])
        ->and($lines($full))->toBe(['Curso online — CONSTRUYE — Acceso completo (acceso de por vida)']);
});

it('freezes the seller block into the invoice at issuance', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();

    $created = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    // The emisor block is COPIED onto the document, not referenced.
    $invoice = Invoice::query()->findOrFail($created['id']);

    expect($invoice->seller['business_name'])->toBe('[DEMO] Construye Academy')
        ->and($invoice->seller['registry'])->toBe('Inscrita en el Registro Mercantil de Madrid, tomo 1, folio 1, hoja M-1')
        ->and($invoice->seller['nif'])->toBe('B12345674');

    // The company changes form and moves. Correcting the settings must never
    // rewrite a numbered document that has already been handed to a buyer.
    $this->actingAs($admin)->putJson('/api/admin/invoicing/settings', [
        'business_name' => 'Construye Academy S.A.',
        'legal_form' => 'S.A.',
        'capital' => '60.000 €',
        'address' => 'Nueva dirección, Valencia',
        'registry' => 'Inscrita en el Registro Mercantil de Valencia, tomo 9, folio 9, hoja V-9',
        'nif' => 'A99999999',
    ])->assertOk()->assertJsonPath('seller.nif', 'A99999999');

    expect($invoice->fresh()->seller['nif'])->toBe('B12345674')
        ->and($invoice->fresh()->seller['business_name'])->toBe('[DEMO] Construye Academy');

    // And what is printed reads from that snapshot, not from the live settings.
    $html = view('pdf.invoice', [
        'invoice' => $invoice->fresh()->load(['order.user', 'order.course']),
        'amountInWords' => SpanishNumberSpeller::amountInWords($invoice->total_gross_c, $invoice->currency),
    ])->render();

    expect($html)->toContain('B12345674')
        ->and($html)->toContain('[DEMO] Construye Academy')
        ->and($html)->toContain('hoja M-1')
        ->and($html)->toContain('ciento treinta y dos euros')
        ->and($html)->not->toContain('A99999999')
        ->and($html)->not->toContain('Construye Academy S.A.');

    // A correction on the invoice must not quietly re-pull the new block either.
    $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$invoice->id}", invoicePayload(['buyer_name' => 'Corrigé']))
        ->assertOk();

    expect($invoice->fresh()->seller['nif'])->toBe('B12345674');

    // The NEXT factura carries the new identity: the snapshot is taken per
    // document at issuance, it is not a global freeze on the settings.
    $next = paidModulesOrder(User::factory()->create());
    $nextId = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$next->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data.id');

    expect(Invoice::query()->findOrFail($nextId)->seller['nif'])->toBe('A99999999');
});

it('accepts a backdated issue date and takes the sequence from that fiscal year', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    completeSellerSettings();

    // Mid-January: December's facturas still have to be issued, dated
    // December, and numbered in the year that is now closed.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 09:00:00', 'Europe/Madrid'));

    $january = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$january->id}/invoice", invoicePayload())
        ->assertCreated()
        ->assertJsonPath('data.issued_at', '2027-01-15')
        ->assertJsonPath('data.number', 'FAC-2027-00001');

    // The 60-day window is inclusive at its edge (16 November, in 2026's run)...
    $edge = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$edge->id}/invoice", invoicePayload([
        'issued_at' => now()->subDays(60)->toDateString(),
    ]))
        ->assertCreated()
        ->assertJsonPath('data.issued_at', now()->subDays(60)->toDateString())
        ->assertJsonPath('data.number', 'FAC-2026-00001');

    $december = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$december->id}/invoice", invoicePayload([
        'issued_at' => '2026-12-20',
    ]))
        ->assertCreated()
        // Kept verbatim — not quietly replaced by today...
        ->assertJsonPath('data.issued_at', '2026-12-20')
        // ...and numbered in 2026's run, not punched as a hole in 2027's.
        ->assertJsonPath('data.number', 'FAC-2026-00002');

    // 2027 carries on where it was: the two years are independent sequences.
    $next = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$next->id}/invoice", invoicePayload())
        ->assertCreated()
        ->assertJsonPath('data.number', 'FAC-2027-00002');

    // Backdating never reaches before an invoice already issued in that run:
    // FAC-2026-00003 dated 1 December would precede FAC-2026-00002 (C15).
    $outOfOrder = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$outOfOrder->id}/invoice", invoicePayload([
        'issued_at' => '2026-12-01',
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('issued_at');

    // ...and closed one day past it.
    $tooFar = paidModulesOrder(User::factory()->create());
    $this->actingAs($admin)->postJson("/api/admin/orders/{$tooFar->id}/invoice", invoicePayload([
        'issued_at' => now()->subDays(61)->toDateString(),
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('issued_at');

    $this->travelBack();
});

it('re-sends an invoice for admins only, not even for the buyer it belongs to', function () {
    Mail::fake();

    $student = User::factory()->create();
    $invoice = Invoice::factory()->create(['order_id' => paidModulesOrder($student)->id]);

    // Guest first — `actingAs` sticks for the rest of the test.
    $this->postJson("/api/admin/invoices/{$invoice->id}/send")->assertUnauthorized();

    // The buyer owns the document but not the act of issuing it again.
    $this->actingAs($student)->postJson("/api/admin/invoices/{$invoice->id}/send")->assertForbidden();

    Mail::assertNothingQueued();
    expect(AuditLog::query()->where('action', 'invoice.sent')->count())->toBe(0);
});

it('emails the invoice to the buyer, audits it, and throttles the endpoint', function () {
    Mail::fake();

    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create();
    $order = paidModulesOrder($student);
    completeSellerSettings();

    $invoiceId = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($admin)->postJson("/api/admin/invoices/{$invoiceId}/send")
        ->assertNoContent(202);

    // Queued (the PDF is rendered by the worker) and addressed to the BUYER —
    // never to the admin who pressed the button.
    Mail::assertQueued(InvoiceIssuedMail::class, 1);
    Mail::assertQueued(
        InvoiceIssuedMail::class,
        fn (InvoiceIssuedMail $mail) => $mail->hasTo($student->email)
            && ! $mail->hasTo($admin->email)
            && $mail->invoice->id === $invoiceId,
    );

    $entry = AuditLog::query()->where('action', 'invoice.sent')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->user_id)->toBe($admin->id)
        ->and($entry->auditable_id)->toBe($invoiceId)
        ->and($entry->meta['to'])->toBe($student->email);

    // Ten a minute: the eleventh call is refused, so a stuck admin (or a stuck
    // admin UI) cannot mailbomb a buyer with re-issued invoices.
    foreach (range(2, 10) as $ignored) {
        $this->actingAs($admin)->postJson("/api/admin/invoices/{$invoiceId}/send")->assertNoContent(202);
    }

    $this->actingAs($admin)->postJson("/api/admin/invoices/{$invoiceId}/send")->assertStatus(429);

    Mail::assertQueued(InvoiceIssuedMail::class, 10);
});

it('audits the issuance and the correction of a numbered invoice', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();

    $created = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$created['id']}", invoicePayload([
            'buyer_name' => 'Promociones Alameda S.L.',
            'iva_rate' => 10,
        ]))
        ->assertOk();

    $issued = AuditLog::query()->where('action', 'invoice.created')->latest('id')->first();
    $corrected = AuditLog::query()->where('action', 'invoice.updated')->latest('id')->first();

    expect($issued)->not->toBeNull()
        ->and($issued->user_id)->toBe($admin->id)
        ->and($issued->auditable_id)->toBe($created['id'])
        ->and($issued->meta['number'])->toBe($created['number']);

    // A correction to a numbered document has to keep what it overwrote, or
    // the original invoice becomes unrecoverable.
    expect($corrected)->not->toBeNull()
        ->and($corrected->meta['before']['buyer_name'])->toBe('Javier Morales')
        ->and($corrected->meta['after']['buyer_name'])->toBe('Promociones Alameda S.L.')
        ->and((float) $corrected->meta['before']['iva_rate'])->toBe(21.0)
        ->and((float) $corrected->meta['after']['iva_rate'])->toBe(10.0)
        ->and($corrected->meta['before']['iva_c'])->not->toBe($corrected->meta['after']['iva_c']);
});

it('records what a correction overwrote as the invoice was then, not as it was first read', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();
    $id = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data.id');

    // Another admin's correction commits between this request's first read and its write.
    changeRowOnFirstRead(Invoice::query()->findOrFail($id), ['buyer_name' => 'Construcciones Ribera S.L.']);

    $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$id}", invoicePayload(['buyer_name' => 'Promociones Alameda S.L.']))
        ->assertOk();

    $corrected = AuditLog::query()->where('action', 'invoice.updated')->sole();

    expect($corrected->meta['before']['buyer_name'])->toBe('Construcciones Ribera S.L.')
        ->and($corrected->meta['after']['buyer_name'])->toBe('Promociones Alameda S.L.');
});

it('issues no invoice, corrects none and sends none without the entry that records it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();
    // The production queue: a job is a row, written in the request's transaction.
    config(['queue.default' => 'database']);

    $created = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');
    $second = paidModulesOrder(User::factory()->create());

    // Sending it queues its e-mail as a job row.
    $this->actingAs($admin)->postJson("/api/admin/invoices/{$created['id']}/send")->assertNoContent(202);
    expect(DB::table('jobs')->count())->toBe(1);
    DB::table('jobs')->delete();

    // The audit log cannot be written: the change it would record is not made.
    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));

    $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$second->id}/invoice", invoicePayload())
        ->assertServerError();
    $this->actingAs($admin)
        ->putJson("/api/admin/invoices/{$created['id']}", invoicePayload(['buyer_name' => 'Promociones Alameda S.L.']))
        ->assertServerError();
    $this->actingAs($admin)
        ->postJson("/api/admin/invoices/{$created['id']}/send")
        ->assertServerError();

    expect(Invoice::query()->where('order_id', $second->id)->exists())->toBeFalse()
        ->and(Invoice::query()->findOrFail($created['id'])->buyer_name)->toBe('Javier Morales')
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('invoices an order a 100 % coupon made free, at a zero base', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $order = paidModulesOrder(User::factory()->create());
    $order->update(['amount' => 0]);
    completeSellerSettings();

    $data = $this->actingAs($admin)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()
        ->json('data');

    // The three lines at their price, a discount of all of it, nothing to pay.
    expect($data['total_net_c'])->toBe(0)
        ->and($data['iva_c'])->toBe(0)
        ->and($data['total_gross_c'])->toBe(0)
        ->and($data['discount_net_c'])->toBe($data['subtotal_net_c']);
});
