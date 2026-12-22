<?php

use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Three modules priced 100, 120 and 150 € bought with the volume tier (10 %),
 * a running campaign (10 %) and a coupon (20 %): 370 → 333 → 300 → 240 €.
 *
 * @return array{0: Order, 1: array<string, mixed>, 2: Collection<int, Module>} the order, its quote and the modules picked
 */
function promotedModulesCheckout(): array
{
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 900, 'module_discount_tiers' => null]);
    $picked = Module::factory()->count(3)
        ->sequence(['order' => 1, 'price_eur' => 100], ['order' => 2, 'price_eur' => 120], ['order' => 3, 'price_eur' => 150])
        ->create(['course_id' => $course->id]);
    // Two more, so that the three picked are not the whole course.
    Module::factory()->count(2)->create(['course_id' => $course->id, 'price_eur' => 120]);
    Campaign::factory()->create(['course_id' => $course->id, 'percent_off' => 10, 'label_es' => 'Oferta de lanzamiento']);
    Coupon::factory()->create(['code' => 'OBRA20', 'percent_off' => 20, 'max_uses' => null]);
    $buyer = User::factory()->create();
    $body = ['course_id' => $course->id, 'scope' => 'modules', 'module_ids' => $picked->pluck('id')->all(), 'coupon_code' => 'OBRA20'];

    $quote = test()->actingAs($buyer)->postJson('/api/checkout/quote', $body)->assertOk()->json('data');
    $orderId = test()->actingAs($buyer)->postJson('/api/checkout', $body + ['method' => 'manual_transfer'])
        ->assertCreated()->json('data.order.id');

    return [Order::query()->findOrFail($orderId), $quote, $picked];
}

it('keeps every term that produced the price, so a paid order can explain itself', function () {
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 100000]);
    $coupon = Coupon::factory()->create(['code' => 'PROV20', 'percent_off' => 20, 'max_uses' => null]);
    $user = User::factory()->create();

    $orderId = $this->actingAs($user)->postJson('/api/checkout', [
        'course_id' => $course->id,
        'method' => 'manual_transfer',
        'coupon_code' => $coupon->code,
    ])->assertCreated()->json('data.order.id');

    $snapshot = Order::find($orderId)->pricing_snapshot;

    expect($snapshot)->not->toBeNull()
        ->and($snapshot['coupon_code'])->toBe('PROV20')
        ->and($snapshot['coupon_percent'])->toBe(20)
        ->and($snapshot['currency'])->toBe('EUR')
        // The terms must actually add up to what was charged.
        ->and($snapshot['total'])->toBe(Order::find($orderId)->amount)
        ->and($snapshot['subtotal'] - $snapshot['tier_discount'] - $snapshot['campaign_discount'] - $snapshot['coupon_discount'])
        ->toBe($snapshot['total']);
});

it('keeps on the order every term of its price: the tier, the campaign and the coupon, adding up to the amount', function () {
    [$order] = promotedModulesCheckout();
    $snapshot = $order->pricing_snapshot;

    expect($snapshot)->toMatchArray([
        'currency' => 'EUR',
        'subtotal' => 370,
        'tier_percent' => 10, 'tier_discount' => 37,
        'campaign_label' => 'Oferta de lanzamiento', 'campaign_percent' => 10, 'campaign_discount' => 33,
        'coupon_code' => 'OBRA20', 'coupon_percent' => 20, 'coupon_discount' => 60,
        'total' => 240,
    ])
        ->and($snapshot['subtotal'] - $snapshot['tier_discount'] - $snapshot['campaign_discount'] - $snapshot['coupon_discount'])
        ->toBe($order->amount);
});

it('charges the quoted total and keeps each module at its price before any discount', function () {
    [$order, $quote, $picked] = promotedModulesCheckout();

    expect($quote['total'])->toBe(240)
        ->and($order->amount)->toBe($quote['total'])
        ->and($order->discount_percent)->toBe(10)
        ->and($order->orderModules()->orderBy('module_id')->get(['module_id', 'unit_price'])->map->only(['module_id', 'unit_price'])->all())
        ->toBe($picked->sortBy('id')->map(fn (Module $m) => ['module_id' => $m->id, 'unit_price' => $m->price_eur])->values()->all());
});

it('survives the coupon being deleted afterwards', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 49900]);
    $coupon = Coupon::factory()->create(['code' => 'GONE20', 'percent_off' => 20, 'max_uses' => null]);

    $orderId = $this->actingAs(User::factory()->create())->postJson('/api/checkout', [
        'course_id' => $course->id,
        'method' => 'manual_transfer',
        'coupon_code' => $coupon->code,
    ])->assertCreated()->json('data.order.id');

    $order = Order::find($orderId);
    $order->markPaidAndEnroll();
    $chargedAmount = $order->fresh()->amount;

    // The admin removes the campaign's coupon months later.
    $this->actingAs($admin)->deleteJson("/api/admin/coupons/{$coupon->id}")->assertNoContent();

    $order = Order::find($orderId);

    // The link is gone — that is what ON DELETE SET NULL does — but the
    // reason the order cost what it cost is still on the order itself.
    expect($order->coupon_id)->toBeNull()
        ->and($order->amount)->toBe($chargedAmount)
        ->and($order->pricing_snapshot['coupon_code'])->toBe('GONE20')
        ->and($order->pricing_snapshot['coupon_percent'])->toBe(20);
});

it('shows the admin how a price was reached', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 90000]);

    // A plain full-access order, no promotions.
    $orderId = $this->actingAs(User::factory()->create())->postJson('/api/checkout', [
        'course_id' => $course->id,
        'method' => 'manual_bizum',
    ])->assertCreated()->json('data.order.id');

    $snapshot = $this->actingAs($admin)->getJson("/api/admin/orders/{$orderId}")
        ->assertOk()->json('data.pricing_snapshot');

    expect($snapshot)->not->toBeNull()
        ->and($snapshot['coupon_code'])->toBeNull()
        ->and($snapshot['total'])->toBe(90000);
});
