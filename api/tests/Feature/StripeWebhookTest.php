<?php

use App\Mail\PaymentConfirmedMail;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Post a raw payload to the Stripe webhook with a REAL Stripe-Signature
 * header (t=<ts>,v1=<hmac-sha256 of "<ts>.<payload>">), so
 * \Stripe\Webhook::constructEvent performs genuine verification.
 */
function postStripeWebhook(array|string $payload, ?string $signatureHeader = null)
{
    $raw = is_string($payload) ? $payload : json_encode($payload);

    if ($signatureHeader === null) {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$raw, 'whsec_test');
        $signatureHeader = "t={$timestamp},v1={$signature}";
    }

    return test()->call(
        'POST',
        '/api/webhooks/stripe',
        [],
        [],
        [],
        [
            'HTTP_STRIPE_SIGNATURE' => $signatureHeader,
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ],
        $raw,
    );
}

/**
 * A signed event carrying a checkout session as Stripe sends it: the amount in
 * cents, the currency in lowercase, the payment status and the PaymentIntent.
 *
 * @param  array<string, mixed>  $session  fields that differ from a paid session
 */
function stripeEventPayload(Order $order, string $type, array $session = []): array
{
    return [
        'id' => 'evt_test_1',
        'object' => 'event',
        'type' => $type,
        'data' => [
            'object' => array_merge([
                'id' => $order->stripe_session_id ?? 'cs_test_123',
                'object' => 'checkout.session',
                'amount_total' => $order->amount * 100,
                'currency' => strtolower($order->currency),
                'payment_status' => 'paid',
                'payment_intent' => 'pi_test_123',
                'metadata' => ['order_id' => (string) $order->id],
            ], $session),
        ],
    ];
}

/** A signed Stripe event around a charge or a dispute (`data.object`). */
function stripeObjectEvent(string $type, array $object): array
{
    return [
        'id' => 'evt_'.$type,
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => $object],
    ];
}

/** A whole-course order of 199 € paid by card through the webhook, as it happens. */
function stripePaidOrder(): Order
{
    $course = Course::factory()->create(['status' => 'published']);
    Module::factory()->create(['course_id' => $course->id, 'order' => 1]);

    $order = Order::factory()->create([
        'course_id' => $course->id,
        'method' => 'stripe',
        'scope' => 'full',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed'))->assertOk();

    return $order->fresh();
}

beforeEach(function () {
    config([
        'services.stripe.webhook_secret' => 'whsec_test',
        'services.stripe.secret' => 'sk_test_dummy',
    ]);

    Mail::fake();
});

it('marks the order paid and enrolls on checkout.session.completed', function () {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed'))
        ->assertOk()
        ->assertJson(['received' => true]);

    $order->refresh();

    expect($order->status)->toBe('paid')
        ->and($order->paid_at)->not->toBeNull();

    $this->assertDatabaseHas('enrollments', [
        'user_id' => $order->user_id,
        'course_id' => $order->course_id,
        'order_id' => $order->id,
    ]);

    Mail::assertQueued(PaymentConfirmedMail::class, 1);
});

it('rejects a tampered payload', function () {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    // Sign the legitimate payload, then send a modified body with that header.
    $original = json_encode(stripeEventPayload($order, 'checkout.session.completed'));
    $timestamp = time();
    $header = "t={$timestamp},v1=".hash_hmac('sha256', $timestamp.'.'.$original, 'whsec_test');

    $tampered = stripeEventPayload($order, 'checkout.session.completed');
    $tampered['data']['object']['metadata']['order_id'] = '999999';

    postStripeWebhook(json_encode($tampered), $header)->assertForbidden();

    expect($order->fresh()->status)->toBe('pending');

    $this->assertDatabaseCount('enrollments', 0);
    Mail::assertNotQueued(PaymentConfirmedMail::class);
});

it('marks the order failed on checkout.session.expired', function () {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    postStripeWebhook(stripeEventPayload($order, 'checkout.session.expired', [
        'payment_status' => 'unpaid',
        'payment_intent' => null,
    ]))->assertOk();

    expect($order->fresh()->status)->toBe('failed');
});

it('keeps a paid order paid when checkout.session.expired arrives late', function () {
    $order = Order::factory()->paid()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    postStripeWebhook(stripeEventPayload($order, 'checkout.session.expired', [
        'payment_status' => 'unpaid',
        'payment_intent' => null,
    ]))->assertOk();

    expect($order->fresh()->status)->toBe('paid');
});

it('waits for a delayed payment before it opens the course (C67)', function () {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    // A SEPA debit: the buyer finished the checkout, the money is not there yet.
    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed', ['payment_status' => 'unpaid']))
        ->assertOk();

    expect($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('enrollments', 0);
    Mail::assertNotQueued(PaymentConfirmedMail::class);

    // Days later the bank pays.
    postStripeWebhook(stripeEventPayload($order, 'checkout.session.async_payment_succeeded'))->assertOk();

    expect($order->fresh()->status)->toBe('paid');
    $this->assertDatabaseHas('enrollments', ['user_id' => $order->user_id, 'order_id' => $order->id]);
    Mail::assertQueued(PaymentConfirmedMail::class, 1);
});

it('fails the order and gives its coupon use back when the delayed payment fails (C67)', function () {
    $coupon = Coupon::factory()->create(['percent_off' => 10, 'max_uses' => 5, 'uses' => 1]);
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'coupon_id' => $coupon->id,
        'stripe_session_id' => 'cs_test_123',
    ]);

    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed', ['payment_status' => 'unpaid']))
        ->assertOk();
    postStripeWebhook(stripeEventPayload($order, 'checkout.session.async_payment_failed', ['payment_status' => 'unpaid']))
        ->assertOk();

    expect($order->fresh()->status)->toBe('failed')
        ->and($coupon->fresh()->uses)->toBe(0);
    $this->assertDatabaseCount('enrollments', 0);
    Mail::assertNotQueued(PaymentConfirmedMail::class);
});

it('settles nothing on a session that is not stated paid, in full (C67)', function (array $session) {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    $payload = stripeEventPayload($order, 'checkout.session.completed');
    $payload['data']['object'] = array_filter(
        array_merge($payload['data']['object'], $session),
        fn ($value) => $value !== '__absent',
    );

    postStripeWebhook($payload)->assertOk();

    expect($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('enrollments', 0);
    Mail::assertNotQueued(PaymentConfirmedMail::class);
})->with([
    'no payment required' => [['payment_status' => 'no_payment_required']],
    'no payment status' => [['payment_status' => '__absent']],
    'no amount' => [['amount_total' => '__absent']],
    'no currency' => [['currency' => '__absent']],
    'amount as text' => [['amount_total' => '19900']],
]);

it('keeps the PaymentIntent a refund or a dispute will name (C68)', function () {
    $order = Order::factory()->create([
        'method' => 'stripe',
        'currency' => 'EUR',
        'amount' => 199,
        'stripe_session_id' => 'cs_test_123',
    ]);

    // Already at completion, before a delayed payment settles.
    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed', ['payment_status' => 'unpaid']))
        ->assertOk();

    expect($order->fresh()->stripe_payment_intent)->toBe('pi_test_123');
});

it('refunds the order and closes its access when Stripe refunds it in full (C68)', function () {
    $order = stripePaidOrder();
    $student = $order->user;

    expect($order->status)->toBe('paid')
        ->and($student->isEnrolledIn($order->course))->toBeTrue();

    $refund = stripeObjectEvent('charge.refunded', [
        'id' => 'ch_test_1',
        'object' => 'charge',
        'payment_intent' => 'pi_test_123',
        'amount' => 19900,
        'amount_refunded' => 19900,
        'currency' => 'eur',
        'refunded' => true,
    ]);

    // Stripe re-delivers: once or three times, one refund.
    foreach (range(1, 3) as $delivery) {
        postStripeWebhook($refund)->assertOk();
    }

    $order->refresh();

    expect($order->status)->toBe('refunded')
        ->and($order->refunded_c)->toBe(19900)
        ->and($order->refunded_at)->not->toBeNull()
        ->and($student->fresh()->isEnrolledIn($order->course))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'order.refunded')->count())->toBe(1);

    // Out of the month's revenue.
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/stats')
        ->assertOk()
        ->assertJsonPath('data.revenue_this_month.EUR', 0);

    // A checkout event re-delivered after the refund does not open the course again.
    postStripeWebhook(stripeEventPayload($order, 'checkout.session.completed'))->assertOk();

    expect($order->fresh()->status)->toBe('refunded')
        ->and($student->fresh()->isEnrolledIn($order->course))->toBeFalse();
    Mail::assertQueued(PaymentConfirmedMail::class, 1);
});

it('keeps the access open on a partial refund and says how much went back (C68)', function () {
    $order = stripePaidOrder();

    $partial = stripeObjectEvent('charge.refunded', [
        'id' => 'ch_test_1',
        'object' => 'charge',
        'payment_intent' => 'pi_test_123',
        'amount' => 19900,
        'amount_refunded' => 5060,
        'currency' => 'eur',
        'refunded' => false,
    ]);

    postStripeWebhook($partial)->assertOk();
    postStripeWebhook($partial)->assertOk();

    $order->refresh();

    expect($order->status)->toBe('paid')
        ->and($order->refunded_c)->toBe(5060)
        ->and($order->user->isEnrolledIn($order->course))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'order.partially_refunded')->count())->toBe(1);

    // 199 € less 50,60 € is 148,40 €: 148 to the euro.
    $this->actingAs(User::factory()->admin()->create())
        ->getJson('/api/admin/stats')
        ->assertJsonPath('data.revenue_this_month.EUR', 148);
});

it('changes nothing for a refund or a dispute of a payment no order holds (C68)', function (string $type) {
    $order = stripePaidOrder();

    postStripeWebhook(stripeObjectEvent($type, [
        'id' => 'ch_or_dp_other',
        'payment_intent' => 'pi_someone_else',
        'amount' => 19900,
        'amount_refunded' => 19900,
        'currency' => 'eur',
        'refunded' => true,
        'status' => 'lost',
    ]))->assertOk();

    $order->refresh();

    expect($order->status)->toBe('paid')
        ->and($order->disputed_at)->toBeNull()
        ->and($order->user->isEnrolledIn($order->course))->toBeTrue();
})->with(['charge.refunded', 'charge.dispute.created', 'charge.dispute.closed']);

it('flags a disputed payment for the admin and keeps the access until it is decided (C68)', function () {
    $order = stripePaidOrder();
    $admin = User::factory()->admin()->create();

    $dispute = fn (string $type, string $status) => stripeObjectEvent($type, [
        'id' => 'dp_test_1',
        'object' => 'dispute',
        'charge' => 'ch_test_1',
        'payment_intent' => 'pi_test_123',
        'amount' => 19900,
        'currency' => 'eur',
        'reason' => 'fraudulent',
        'status' => $status,
    ]);

    postStripeWebhook($dispute('charge.dispute.created', 'needs_response'))->assertOk();

    $order->refresh();

    expect($order->disputed_at)->not->toBeNull()
        ->and($order->status)->toBe('paid')
        ->and($order->user->isEnrolledIn($order->course))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'order.disputed')->count())->toBe(1);

    $this->actingAs($admin)->getJson('/api/admin/stats')->assertJsonPath('data.orders_disputed', 1);
    $this->actingAs($admin)->getJson('/api/admin/orders?status=disputed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $order->id);

    // Won: the money stays, so does the access.
    postStripeWebhook($dispute('charge.dispute.closed', 'won'))->assertOk();

    $order->refresh();

    expect($order->disputed_at)->toBeNull()
        ->and($order->status)->toBe('paid')
        ->and($order->user->isEnrolledIn($order->course))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'order.dispute_closed')->count())->toBe(1);

    $this->actingAs($admin)->getJson('/api/admin/stats')->assertJsonPath('data.orders_disputed', 0);
});

it('refunds the order and closes its access when the dispute is lost (C68)', function () {
    $order = stripePaidOrder();

    foreach (['charge.dispute.created' => 'needs_response', 'charge.dispute.closed' => 'lost'] as $type => $status) {
        postStripeWebhook(stripeObjectEvent($type, [
            'id' => 'dp_test_1',
            'object' => 'dispute',
            'payment_intent' => 'pi_test_123',
            'amount' => 19900,
            'currency' => 'eur',
            'status' => $status,
        ]))->assertOk();
    }

    $order->refresh();

    expect($order->status)->toBe('refunded')
        ->and($order->refunded_c)->toBe(19900)
        ->and($order->disputed_at)->toBeNull()
        ->and($order->user->isEnrolledIn($order->course))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'order.refunded')->value('meta'))
        ->toMatchArray(['dispute' => 'dp_test_1', 'status' => 'lost']);
});
