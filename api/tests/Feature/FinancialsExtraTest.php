<?php

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\ChecklistItem;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use App\Services\FinancialsExtra;

/*
 * Financials is the extra: outside every plan, sold on its own at its own
 * price, to the students of its course and once the admin puts it on sale.
 */

/**
 * A course whose Financials module (the extra) is on sale at 290 €, and one
 * of its students, who owns Module 1.
 *
 * @return array{0: Course, 1: Module, 2: User}
 */
function extraOnSale(): array
{
    $course = Course::factory()->create(['status' => 'published', 'slug' => 'promocion-inmobiliaria-espana', 'price_eur' => 490]);
    $phase = Module::factory()->create(['course_id' => $course->id, 'order' => 1, 'number' => 1, 'price_eur' => 49]);
    Module::factory()->create(['course_id' => $course->id, 'order' => 2, 'number' => 2, 'price_eur' => 49]);
    $financials = Module::factory()->create([
        'course_id' => $course->id, 'order' => 3, 'number' => Module::FINANCIALS_NUMBER, 'kind' => Module::KIND_FINANCIALS, 'price_eur' => 290,
    ]);
    app(FinancialsExtra::class)->setEnabled(true);

    $student = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $student->id, 'course_id' => $course->id, 'module_id' => $phase->id]);

    return [$course, $financials, $student];
}

it('sells the extra at its own price while a campaign runs on the course, and to no guest', function () {
    [$course, $financials, $student] = extraOnSale();
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 30]);
    $extra = ['course_id' => $course->id, 'scope' => 'extra'];

    $this->postJson('/api/checkout/quote', $extra)->assertUnprocessable()->assertJsonValidationErrors('scope');

    $this->actingAs($student)->postJson('/api/checkout/quote', $extra)->assertOk()
        ->assertJsonPath('data.total', 290)
        ->assertJsonPath('data.campaign', null)
        ->assertJsonPath('data.campaign_percent', 0)
        ->assertJsonPath('data.tier_percent', 0);

    $orderId = $this->actingAs($student)->postJson('/api/checkout', $extra + ['method' => 'manual_transfer'])
        ->assertCreated()->assertJsonPath('data.order.amount', 290)->json('data.order.id');

    $order = Order::query()->findOrFail($orderId);
    expect($order->discount_percent)->toBe(0)
        ->and($order->pricing_snapshot)->toMatchArray(['campaign_label' => null, 'campaign_discount' => 0, 'total' => 290])
        ->and($order->orderModules()->get(['module_id', 'unit_price'])->map->only(['module_id', 'unit_price'])->all())
        ->toBe([['module_id' => $financials->id, 'unit_price' => 290]]);
});

it('never sells the extra as one of the course\'s modules, on sale or not', function () {
    [$course, $financials, $student] = extraOnSale();
    $phases = $course->includedModules()->pluck('id')->all();
    $asModules = ['course_id' => $course->id, 'scope' => 'modules', 'module_ids' => [$phases[1], $financials->id]];

    foreach ([true, false] as $onSale) {
        app(FinancialsExtra::class)->setEnabled($onSale);

        $this->actingAs($student)->postJson('/api/checkout/quote', $asModules)
            ->assertUnprocessable()->assertJsonValidationErrors('module_ids');
        $this->actingAs($student)->postJson('/api/checkout', $asModules + ['method' => 'manual_transfer'])
            ->assertUnprocessable()->assertJsonValidationErrors('module_ids');
    }

    expect(Order::query()->count())->toBe(0);
});

it('tells the extra\'s offer only to the students of its course', function () {
    [$course, $financials, $student] = extraOnSale();

    $this->getJson("/api/courses/{$course->slug}/extra")->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson("/api/courses/{$course->slug}/extra")->assertForbidden();
    $this->actingAs($student)->getJson('/api/courses/no-existe/extra')->assertNotFound();
    $this->actingAs($student)->getJson("/api/courses/{$course->slug}/extra")->assertOk()
        ->assertJsonPath('data', ['on_sale' => true, 'price_eur' => 290, 'owned' => false, 'module_id' => $financials->id]);
});

it('keeps the extra closed to a whole-course buyer in the player: its lessons, its sections and its checklist', function () {
    $course = Course::factory()->create(['status' => 'published']);
    $phase = Module::factory()->for($course)->create(['order' => 1, 'number' => 1, 'kind' => 'phase']);
    $financials = Module::factory()->for($course)->create(['order' => 2, 'number' => Module::FINANCIALS_NUMBER, 'kind' => 'financials']);
    $lesson = Lesson::factory()->for($financials)->create(['content_es' => 'El flujo de caja de la promoción, mes a mes.']);
    $financials->contentBlocks()->create(['order' => 1, 'type' => 'overview', 'body_es' => "## Dónde ir\n\nA la oficina de tu banco."]);
    ChecklistItem::factory()->create(['module_id' => $financials->id, 'text_es' => 'Cuadrar el flujo de caja']);
    $full = User::factory()->create();
    Enrollment::factory()->create(['user_id' => $full->id, 'course_id' => $course->id, 'module_id' => null]);

    $outline = collect($this->actingAs($full)->getJson("/api/courses/{$course->slug}/learn")->assertOk()->json('data.modules'))->keyBy('id');
    expect($outline[$phase->id]['is_locked'])->toBeFalse()
        ->and($outline[$financials->id]['is_locked'])->toBeTrue()
        ->and($outline[$financials->id]['lessons'][0]['is_locked'])->toBeTrue();

    $this->actingAs($full)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")
        ->assertForbidden()->assertDontSee('flujo de caja de la promoción');
    $this->actingAs($full)->getJson("/api/courses/{$course->slug}/modules/{$financials->id}/content")
        ->assertOk()->assertJsonPath('data.blocks', []);
    $checklists = collect($this->actingAs($full)->getJson("/api/courses/{$course->slug}/checklists")->assertOk()->json('data.modules'))->keyBy('id');
    expect($checklists[$financials->id]['items'])->toBe([]);

    // Bought on its own, the extra opens.
    Enrollment::factory()->create(['user_id' => $full->id, 'course_id' => $course->id, 'module_id' => $financials->id]);
    $this->actingAs($full)->getJson("/api/courses/{$course->slug}/lessons/{$lesson->id}/content")->assertOk();
});

it('lets only an admin put the extra on sale, at 1 to 100 000 €, and records each change', function () {
    [, $financials] = extraOnSale();
    $admin = User::factory()->admin()->create();

    $this->actingAs(User::factory()->create())->putJson('/api/admin/templates/extra', ['enabled' => true, 'price_eur' => 1])->assertForbidden();
    // Nothing, a negative, cents, Spanish thousands sent as text, too much, a word: refused, and nothing moves.
    foreach ([0, -5, 1.5, '1.250', 100001, 'gratis'] as $price) {
        $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => false, 'price_eur' => $price])
            ->assertUnprocessable()->assertJsonValidationErrors('price_eur');
    }
    expect($financials->fresh()->price_eur)->toBe(290)
        ->and(app(FinancialsExtra::class)->enabled())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'financials_extra.updated')->count())->toBe(0);

    foreach ([1, 100000] as $price) {
        $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => true, 'price_eur' => $price])->assertOk()
            ->assertJsonPath('data.extra.price_eur', $price);
    }

    $entries = AuditLog::query()->where('action', 'financials_extra.updated')->orderBy('id')->get();
    expect($entries->pluck('meta')->all())->toBe([['enabled' => true, 'price_eur' => 1], ['enabled' => true, 'price_eur' => 100000]])
        ->and($entries->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($entries->pluck('auditable_id')->unique()->all())->toBe([$financials->id]);
});

it('changes neither the extra\'s price nor its sale without the entry that records it', function () {
    [, $financials] = extraOnSale();
    $admin = User::factory()->admin()->create();

    // The audit log cannot be written: the change it would record is not made.
    AuditLog::creating(fn () => throw new RuntimeException('The audit log is unavailable.'));

    $this->actingAs($admin)->putJson('/api/admin/templates/extra', ['enabled' => false, 'price_eur' => 990])->assertServerError();

    expect($financials->fresh()->price_eur)->toBe(290)
        ->and(app(FinancialsExtra::class)->enabled())->toBeTrue();
});
