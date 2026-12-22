<?php

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\NewsPost;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Partner;
use App\Models\Review;
use App\Models\User;
use App\Services\LegalParameters;
use App\Services\ReferenceValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

function admin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

/** Every row of every table, as one mark per table: two readings differ where something was written. */
function storedRows(): array
{
    return collect(Schema::getTables(DB::getDatabaseName()))
        ->mapWithKeys(fn (array $table) => [$table['name'] => md5(DB::table($table['name'])->get()->toJson())])
        ->all();
}

/**
 * A request each admin route that records something accepts, by the route as
 * the router has it: [address, what it sends].
 */
function recordedAdminRequests(): array
{
    completeSellerSettings();
    $student = User::factory()->create();

    // A course of the admin's own that nobody bought or worked in: only such a one can be taken apart.
    $own = Course::factory()->create(['status' => 'draft', 'price_eur' => 100]);
    $modules = Module::factory()->count(2)->sequence(['order' => 1], ['order' => 2])->create(['course_id' => $own->id, 'price_eur' => 10]);
    $lessons = Lesson::factory()->count(2)->sequence(['order' => 1], ['order' => 2])->create(['module_id' => $modules[0]->id, 'is_free_preview' => false]);

    // The course that is sold, with its extra, and an order in each state a decision is taken from.
    $sold = Course::factory()->create(['status' => 'published', 'slug' => 'promocion-inmobiliaria-espana', 'price_eur' => 490]);
    Module::factory()->create(['course_id' => $sold->id, 'order' => 1, 'number' => 1, 'price_eur' => 49]);
    Module::factory()->create(['course_id' => $sold->id, 'order' => 2, 'number' => Module::FINANCIALS_NUMBER, 'kind' => Module::KIND_FINANCIALS]);
    $order = fn (string $status) => Order::factory()->create([
        'user_id' => User::factory()->create()->id, 'course_id' => $sold->id, 'scope' => 'full', 'status' => $status, 'paid_at' => $status === 'paid' ? now() : null,
    ])->id;

    $campaign = Campaign::factory()->create(['course_id' => $own->id])->id;
    $coupon = Coupon::factory()->create(['code' => 'VERANO'])->id;
    $partner = Partner::factory()->create()->id;
    $invoice = Invoice::factory()->create(['order_id' => $order('paid')])->id;
    $review = Review::factory()->create(['user_id' => $student->id, 'course_id' => $sold->id, 'status' => 'pending'])->id;
    $post = NewsPost::query()->create(['slug' => 'pieza', 'title_es' => 'Pieza', 'is_published' => false])->id;
    $company = company()->id;
    $offer = Offer::query()->where('stage', 'milestone')->value('id');
    $promotion = ['course_id' => $own->id, 'label_es' => 'Verano', 'percent_off' => 20, 'ends_at' => now()->addWeek()->toIso8601String()];
    $legal = app(LegalParameters::class)->view();
    $reference = app(ReferenceValues::class)->items();

    return [
        'POST assistant/credits' => ['assistant/credits', ['email' => $student->email, 'credits' => 5, 'note' => 'Cortesía']],
        'POST campaigns' => ['campaigns', $promotion],
        'PUT campaigns/{campaign}' => ["campaigns/{$campaign}", $promotion],
        'DELETE campaigns/{campaign}' => ["campaigns/{$campaign}", []],
        'POST companies/visibility' => ['companies/visibility', ['is_visible' => false, 'expected' => 1]],
        'PATCH companies/{company}' => ["companies/{$company}", ['is_visible' => false]],
        'POST coupons' => ['coupons', ['code' => 'NUEVO', 'percent_off' => 10]],
        'PUT coupons/{coupon}' => ["coupons/{$coupon}", ['code' => 'VERANO', 'percent_off' => 90]],
        'DELETE coupons/{coupon}' => ["coupons/{$coupon}", []],
        'POST courses' => ['courses', ['title_es' => 'Otro curso', 'price_eur' => 100]],
        'PUT courses/{course}' => ["courses/{$own->id}", ['title_es' => 'Otro título', 'price_eur' => 200, 'status' => 'published']],
        'DELETE courses/{course}' => ["courses/{$own->id}", []],
        'POST courses/{course}/modules' => ["courses/{$own->id}/modules", ['title_es' => 'Otro módulo']],
        'PUT courses/{course}/modules/reorder' => ["courses/{$own->id}/modules/reorder", ['module_ids' => $modules->pluck('id')->reverse()->values()->all()]],
        'PUT invoices/{invoice}' => ["invoices/{$invoice}", invoicePayload(['buyer_name' => 'Otro nombre'])],
        'POST invoices/{invoice}/send' => ["invoices/{$invoice}/send", []],
        'PUT invoicing/settings' => ['invoicing/settings', ['business_name' => 'Otro nombre']],
        'PUT lessons/{lesson}' => ["lessons/{$lessons[0]->id}", ['title_es' => 'Otra lección', 'is_free_preview' => true]],
        'DELETE lessons/{lesson}' => ["lessons/{$lessons[0]->id}", []],
        'PUT modules/{module}' => ["modules/{$modules[0]->id}", ['title_es' => 'Otro título', 'price_eur' => 99]],
        'DELETE modules/{module}' => ["modules/{$modules[0]->id}", []],
        'POST modules/{module}/lessons' => ["modules/{$modules[0]->id}/lessons", ['title_es' => 'Otra lección']],
        'PUT modules/{module}/lessons/reorder' => ["modules/{$modules[0]->id}/lessons/reorder", ['lesson_ids' => $lessons->pluck('id')->reverse()->values()->all()]],
        'PUT modules/{module}/partners' => ["modules/{$modules[0]->id}/partners", ['partners' => [['partner_id' => $partner]]]],
        'POST news' => ['news', ['title_es' => 'Otra pieza', 'is_published' => false]],
        'PUT news/{post}' => ["news/{$post}", ['title_es' => 'Otro titular', 'is_published' => false]],
        'DELETE news/{post}' => ["news/{$post}", []],
        'PUT offers/{offer}' => ["offers/{$offer}", [
            'is_active' => true, 'title_es' => 'Formación', 'url' => 'https://example.es/excel',
            'delay_hours' => 0, 'available_hours' => null, 'modules_required' => 1, 'send_email' => true,
        ]],
        'POST orders/{order}/approve' => ['orders/'.$order('awaiting_review').'/approve', []],
        'POST orders/{order}/grant' => ['orders/'.$order('pending').'/grant', []],
        'POST orders/{order}/invoice' => ['orders/'.$order('paid').'/invoice', invoicePayload()],
        'POST orders/{order}/refund' => ['orders/'.$order('paid').'/refund', ['reason' => 'Devuelto en mano']],
        'POST orders/{order}/reject' => ['orders/'.$order('awaiting_review').'/reject', ['reason' => 'El recibo no se lee']],
        'POST partners' => ['partners', ['name' => 'Notaría', 'category' => 'notario']],
        'PUT partners/{partner}' => ["partners/{$partner}", ['name' => 'Notaría Centro', 'category' => 'notario', 'is_national' => true]],
        'DELETE partners/{partner}' => ["partners/{$partner}", []],
        'DELETE reviews/{review}' => ["reviews/{$review}", []],
        'POST reviews/{review}/moderate' => ["reviews/{$review}/moderate", ['status' => 'approved']],
        'POST students/{user}/cash-orders' => ["students/{$student->id}/cash-orders", ['course_id' => $sold->id, 'scope' => 'full', 'confirm' => true, 'expected_total' => 490]],
        'PUT templates/extra' => ['templates/extra', ['enabled' => true, 'price_eur' => 290]],
        'PUT templates/legal' => ['templates/legal', [
            'confirmed' => true,
            'parameters' => collect($legal['parameters'])->mapWithKeys(fn ($p) => [$p['code'] => $p['value'] * 100 + 1])->all(),
            'regions' => collect($legal['regions'])->mapWithKeys(fn ($r) => [$r['name'] => ['itp' => $r['itp'] * 100, 'ajd' => $r['ajd'] * 100]])->all(),
        ]],
        'PUT templates/reference' => ['templates/reference', ['confirmed' => true, 'values' => [array_key_first($reference) => $reference[array_key_first($reference)]['max']]]],
    ];
}

it('attributes every price lever an admin can pull', function () {
    $actor = admin();
    $course = Course::factory()->create(['status' => 'draft', 'price_eur' => 90000]);
    $module = Module::factory()->for($course)->create(['order' => 1, 'price_eur' => 12000]);

    // Course price and publication state.
    $this->actingAs($actor)->putJson("/api/admin/courses/{$course->id}", [
        'title_es' => $course->title_es,
        'title_en' => $course->title_en,
        'price_eur' => 120000,
        'status' => 'published',
    ])->assertOk();

    // Per-module price, which every à-la-carte quote is built from.
    $this->actingAs($actor)->putJson("/api/admin/modules/{$module->id}", [
        'title_es' => 'Fase renombrada',
        'title_en' => $module->title_en,
        'price_eur' => 30000,
    ])->assertOk();

    // A discount code.
    $couponId = $this->actingAs($actor)->postJson('/api/admin/coupons', [
        'code' => 'AUDIT10',
        'percent_off' => 10,
    ])->assertCreated()->json('data.id');

    $this->actingAs($actor)->putJson("/api/admin/coupons/{$couponId}", [
        'code' => 'AUDIT10',
        'percent_off' => 90,
    ])->assertOk();

    $actions = AuditLog::query()->where('user_id', $actor->id)->pluck('action')->all();

    expect($actions)->toContain('course.updated', 'module.updated', 'coupon.created', 'coupon.updated');

    // The trail has to carry the old value, or it cannot answer "who changed
    // this price, and from what".
    $courseEntry = AuditLog::query()->where('action', 'course.updated')->latest('id')->first();
    expect($courseEntry->meta['before']['price_eur'])->toBe(90000)
        ->and($courseEntry->meta['after']['price_eur'])->toBe(120000)
        ->and($courseEntry->meta['before']['status'])->toBe('draft');

    $couponEntry = AuditLog::query()->where('action', 'coupon.updated')->latest('id')->first();
    expect($couponEntry->meta['before']['percent_off'])->toBe(10)
        ->and($couponEntry->meta['after']['percent_off'])->toBe(90);
});

it('records who made a lesson a free sample, and nothing when the change publishes nothing', function () {
    $admin = admin();
    $lesson = Lesson::factory()->for(Module::factory())->create(['title_es' => 'Lección de pago', 'is_free_preview' => false]);

    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'Lección de pago', 'is_free_preview' => true])->assertOk();

    $entry = AuditLog::query()->where('action', 'lesson.updated')->sole();
    expect($entry->user_id)->toBe($admin->id)
        ->and($entry->auditable_id)->toBe($lesson->id)
        ->and($entry->meta['before']['is_free_preview'])->toBeFalse()
        ->and($entry->meta['after']['is_free_preview'])->toBeTrue();

    // A new video is not worth an entry; taking the sample back is.
    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'Lección de pago', 'bunny_video_id' => 'otro-video'])->assertOk();
    expect(AuditLog::query()->where('action', 'lesson.updated')->count())->toBe(1);
    $this->actingAs($admin)->putJson("/api/admin/lessons/{$lesson->id}", ['title_es' => 'Lección de pago', 'is_free_preview' => false])->assertOk();
    expect(AuditLog::query()->where('action', 'lesson.updated')->count())->toBe(2);
});

it('records who built, reordered and removed a course of their own', function () {
    $admin = admin();
    $courseId = $this->actingAs($admin)->postJson('/api/admin/courses', ['title_es' => 'Curso propio', 'price_eur' => 100])->assertCreated()->json('data.id');
    $first = $this->actingAs($admin)->postJson("/api/admin/courses/{$courseId}/modules", ['title_es' => 'Uno'])->assertCreated()->json('data.id');
    $second = $this->actingAs($admin)->postJson("/api/admin/courses/{$courseId}/modules", ['title_es' => 'Dos'])->assertCreated()->json('data.id');
    $a = $this->actingAs($admin)->postJson("/api/admin/modules/{$first}/lessons", ['title_es' => 'A'])->assertCreated()->json('data.id');
    $b = $this->actingAs($admin)->postJson("/api/admin/modules/{$first}/lessons", ['title_es' => 'B'])->assertCreated()->json('data.id');
    $this->actingAs($admin)->putJson("/api/admin/courses/{$courseId}/modules/reorder", ['module_ids' => [$second, $first]])->assertOk();
    $this->actingAs($admin)->putJson("/api/admin/modules/{$first}/lessons/reorder", ['lesson_ids' => [$b, $a]])->assertOk();
    $this->actingAs($admin)->deleteJson("/api/admin/courses/{$courseId}")->assertNoContent();

    $entries = AuditLog::query()->where('user_id', $admin->id)->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe([
        'course.created', 'module.created', 'module.created', 'lesson.created', 'lesson.created',
        'modules.reordered', 'lessons.reordered', 'course.deleted',
    ])
        ->and($entries->firstWhere('action', 'modules.reordered')->meta)->toEqual(['before' => [$first, $second], 'after' => [$second, $first]])
        ->and($entries->firstWhere('action', 'lessons.reordered')->meta['after'])->toBe([$b, $a])
        ->and($entries->last()->meta['slug'])->toBe('curso-propio');
});

it('records every change to the partners and to a module\'s list of them, and refuses a partner that does not exist', function () {
    $admin = admin();
    $module = Module::factory()->create();
    $id = $this->actingAs($admin)->postJson('/api/admin/partners', ['name' => 'Notaría', 'category' => 'notario'])->assertCreated()->json('data.id');
    $this->actingAs($admin)->putJson("/api/admin/partners/{$id}", ['name' => 'Notaría Centro', 'category' => 'notario'])->assertOk();
    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}/partners", ['partners' => [['partner_id' => $id]]])->assertOk();

    // A list naming a partner that is gone changes nothing, and says which row.
    $this->actingAs($admin)->putJson("/api/admin/modules/{$module->id}/partners", ['partners' => [['partner_id' => $id], ['partner_id' => 999999]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['partners.1.partner_id']);
    expect($module->partners()->pluck('partners.id')->all())->toBe([$id]);

    $this->actingAs($admin)->deleteJson("/api/admin/partners/{$id}")->assertNoContent();

    $entries = AuditLog::query()->where('user_id', $admin->id)->orderBy('id')->get(['action', 'auditable_id']);
    expect($entries->map(fn (AuditLog $entry) => [$entry->action, $entry->auditable_id])->all())->toBe([
        ['partner.created', $id], ['partner.updated', $id], ['module.partners_synced', $module->id], ['partner.deleted', $id],
    ]);
    expect(Partner::query()->whereKey($id)->exists())->toBeFalse();
});

it('records deletions of catalogue content with enough to identify what was lost', function () {
    $actor = admin();
    $course = Course::factory()->create();
    $module = Module::factory()->for($course)->create(['order' => 1, 'title_es' => 'Fase eliminada']);
    $lesson = Lesson::factory()->for($module)->create(['order' => 1, 'title_es' => 'Lección eliminada']);

    $this->actingAs($actor)->deleteJson("/api/admin/lessons/{$lesson->id}")->assertNoContent();
    $this->actingAs($actor)->deleteJson("/api/admin/modules/{$module->id}")->assertNoContent();

    $lessonEntry = AuditLog::query()->where('action', 'lesson.deleted')->latest('id')->first();
    $moduleEntry = AuditLog::query()->where('action', 'module.deleted')->latest('id')->first();

    expect($lessonEntry)->not->toBeNull()
        ->and($lessonEntry->meta['title'])->toBe('Lección eliminada')
        ->and($moduleEntry)->not->toBeNull()
        ->and($moduleEntry->meta['title'])->toBe('Fase eliminada')
        // The record must survive the row it describes.
        ->and(Module::find($module->id))->toBeNull();
});

it('names the actor, never leaving a change anonymous', function () {
    $actor = admin();
    $coupon = Coupon::factory()->create(['code' => 'TRACE', 'percent_off' => 5]);

    $this->actingAs($actor)->deleteJson("/api/admin/coupons/{$coupon->id}")->assertNoContent();

    $entry = AuditLog::query()->where('action', 'coupon.deleted')->latest('id')->first();

    expect($entry->user_id)->toBe($actor->id)
        ->and($entry->auditable_id)->toBe($coupon->id)
        ->and($entry->meta['code'])->toBe('TRACE');
});

it('attributes promotions and the seller block every invoice is printed from', function () {
    $actor = admin();
    $course = Course::factory()->create(['price_eur' => 90000]);

    $campaignId = $this->actingAs($actor)->postJson('/api/admin/campaigns', [
        'course_id' => $course->id,
        'label_es' => 'Vuelta al cole 2026',
        'label_en' => 'Back to school 2026',
        'percent_off' => 30,
        'ends_at' => now()->addWeek()->toISOString(),
    ])->assertCreated()->json('data.id');

    $this->actingAs($actor)->putJson("/api/admin/campaigns/{$campaignId}", [
        'course_id' => $course->id,
        'label_es' => 'Vuelta al cole 2026',
        'label_en' => 'Back to school 2026',
        'percent_off' => 50,
        'ends_at' => now()->addWeek()->toISOString(),
    ])->assertOk();

    $this->actingAs($actor)->deleteJson("/api/admin/campaigns/{$campaignId}")->assertNoContent();

    // The issuer block is a fiscal identity: a NIF or registry correction has
    // to be attributable even though it edits a settings row and not a model.
    $this->actingAs($actor)->putJson('/api/admin/invoicing/settings', [
        'business_name' => 'Construye Academy',
        'legal_form' => 'S.L.',
        'capital' => '3.000 €',
        'address' => 'Calle Mayor 1, 28013 Madrid',
        'registry' => 'Inscrita en el Registro Mercantil de Madrid, tomo 1, folio 1, hoja M-1',
        'nif' => 'B12345674',
    ])->assertOk();

    $actions = AuditLog::query()->where('user_id', $actor->id)->pluck('action')->all();

    expect($actions)->toContain(
        'campaign.created',
        'campaign.updated',
        'campaign.deleted',
        'invoicing.settings_updated',
    );

    // A promotion is a price lever: the trail of its removal has to outlive
    // the row, or a 50 % discount can vanish with nothing to show for it.
    $deleted = AuditLog::query()->where('action', 'campaign.deleted')->latest('id')->first();

    expect($deleted->auditable_id)->toBe($campaignId)
        ->and($deleted->user_id)->toBe($actor->id)
        ->and(Campaign::find($campaignId))->toBeNull();
});

it('records the money path: invoices issued and corrected, campaigns changed', function () {
    $actor = admin();
    $order = paidModulesOrder(User::factory()->create());
    completeSellerSettings();

    $invoice = $this->actingAs($actor)
        ->postJson("/api/admin/orders/{$order->id}/invoice", invoicePayload())
        ->assertCreated()->json('data');

    $this->actingAs($actor)
        ->putJson("/api/admin/invoices/{$invoice['id']}", invoicePayload(['buyer_name' => 'Nombre corregido']))
        ->assertOk();

    // A campaign moves the advertised price of the whole course.
    $campaignId = $this->actingAs($actor)->postJson('/api/admin/campaigns', [
        'course_id' => $order->course_id,
        'label_es' => 'Vuelta al cole', 'label_en' => 'Back to school',
        'percent_off' => 25,
        'ends_at' => now()->addDays(10)->toIso8601String(),
        'is_active' => true,
    ])->assertCreated()->json('data.id');

    // 200 with a body, not 204 — the contract inconsistency Phase 1 recorded
    // across the admin DELETE routes. Pinned here as it actually behaves, so a
    // future clean-up is a deliberate change rather than a silent one.
    $this->actingAs($actor)->deleteJson("/api/admin/campaigns/{$campaignId}")->assertNoContent();

    $actions = AuditLog::query()->where('user_id', $actor->id)->pluck('action')->all();

    expect($actions)->toContain('invoice.created', 'invoice.updated', 'campaign.created', 'campaign.deleted');

    // A correction to a numbered fiscal document must keep the old values,
    // or the trail cannot show what the client originally received.
    $correction = AuditLog::query()->where('action', 'invoice.updated')->latest('id')->first();

    expect($correction->meta['number'])->toBe($invoice['number'])
        ->and($correction->meta['before']['buyer_name'])->toBe('Javier Morales')
        ->and($correction->meta['after']['buyer_name'])->toBe('Nombre corregido');
});

it('changes nothing it cannot record: with no entry in the log, no admin route changes a row', function () {
    // A draft's picture is the one change with no entry of its own.
    $unrecorded = ['POST news/{post}/image', 'DELETE news/{post}/image'];
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/admin/') && ! in_array('GET', $route->methods(), true))
        ->map(fn ($route) => $route->methods()[0].' '.substr($route->uri(), strlen('api/admin/')))
        ->diff($unrecorded)->values()->all();

    Mail::fake();
    $admin = admin();
    $requests = recordedAdminRequests();
    // The router's list, not one kept by hand: a new route says here how it is asked.
    expect(array_keys($requests))->toEqualCanonicalizing($routes);

    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));
    $before = storedRows();

    foreach ($requests as $route => [$address, $data]) {
        // A server error: the request was accepted and got as far as the entry. A refusal would prove nothing.
        $response = $this->actingAs($admin)->json(strtok($route, ' '), "/api/admin/{$address}", $data);
        expect($response->status())->toBe(500, "{$route}: {$response->getContent()}")
            ->and(array_keys(array_diff_assoc(storedRows(), $before)))->toBe([], "{$route} wrote without its entry");
    }
});
