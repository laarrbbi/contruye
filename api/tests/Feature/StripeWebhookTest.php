<?php

use App\Mail\PaymentConfirmedMail;
use App\Models\Coupon;
use App\Models\Order;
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
