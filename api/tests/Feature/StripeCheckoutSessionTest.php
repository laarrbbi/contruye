<?php

use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use App\Services\StripeService;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;

/*
 * What the checkout asks Stripe for, read off the wire by a fake HTTP client:
 * no network. The owner refunds a payment from the Stripe Dashboard, so the
 * payment must name its order as the session does (C68).
 */

afterEach(fn () => ApiRequestor::setHttpClient(null));

it('names the order on the session and on its payment', function () {
    $sent = new ArrayObject;

    ApiRequestor::setHttpClient(new class($sent) implements ClientInterface
    {
        public function __construct(private ArrayObject $sent) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->sent->append(['method' => $method, 'url' => $absUrl, 'params' => $params]);

            return [json_encode(['id' => 'cs_test_9', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_9']), 200, []];
        }
    });

    $order = Order::factory()->create(['method' => 'stripe', 'amount' => 490, 'currency' => 'EUR']);

    $session = (new StripeService(new StripeClient('sk_test_dummy'), 'whsec_test'))->createCheckoutSession(
        $order,
        Course::factory()->create(),
        User::factory()->create(),
        'https://example.es/checkout/success',
        'https://example.es/checkout/failure',
    );

    expect($session)->toBe(['id' => 'cs_test_9', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_9'])
        ->and($sent)->toHaveCount(1);

    $params = $sent[0]['params'];

    expect($sent[0]['url'])->toEndWith('/v1/checkout/sessions')
        ->and($params['mode'])->toBe('payment')
        ->and($params['line_items'][0]['price_data']['unit_amount'])->toBe(49000)
        ->and($params['metadata'])->toBe(['order_id' => (string) $order->id])
        ->and($params['payment_intent_data']['metadata'])->toBe(['order_id' => (string) $order->id]);
});
