<?php

use App\Models\Coupon;
use App\Models\Course;
use App\Models\Module;
use App\Models\Order;
use App\Models\User;
use App\Services\StripeService;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;

/*
 * What the checkout asks Stripe for, read off the wire by a fake HTTP client:
 * no network. The owner refunds a payment from the Stripe Dashboard, so the
 * payment must name its order as the session does.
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

it('asks Stripe for the quoted total in euro cents', function () {
    $sent = new ArrayObject;
    ApiRequestor::setHttpClient(new class($sent) implements ClientInterface
    {
        public function __construct(private ArrayObject $sent) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->sent->append($params);

            return [json_encode(['id' => 'cs_test_11', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_11']), 200, []];
        }
    });
    app()->instance(StripeService::class, new StripeService(new StripeClient('sk_test_dummy'), 'whsec_dummy'));

    $course = Course::factory()->create(['status' => 'published', 'price_eur' => 490]);
    Coupon::factory()->create(['code' => 'CARD20', 'percent_off' => 20, 'max_uses' => null]);

    $this->actingAs(User::factory()->create())->postJson('/api/checkout', [
        'course_id' => $course->id, 'method' => 'stripe', 'coupon_code' => 'CARD20',
    ])->assertCreated()->assertJsonPath('data.order.amount', 392);

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['line_items'][0]['price_data']['currency'])->toBe('eur')
        ->and($sent[0]['line_items'][0]['price_data']['unit_amount'])->toBe(39200);
});

it('says on Stripe\'s page what the payment buys, in the buyer\'s language', function (string $locale, string $scope, array $numbers, string $expected) {
    $sent = new ArrayObject;

    ApiRequestor::setHttpClient(new class($sent) implements ClientInterface
    {
        public function __construct(private ArrayObject $sent) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->sent->append($params);

            return [json_encode(['id' => 'cs_test_10', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_10']), 200, []];
        }
    });

    $course = Course::factory()->create(['title_es' => 'CONSTRUYE', 'title_ru' => 'CONSTRUYE']);
    $order = Order::factory()->create(['course_id' => $course->id, 'method' => 'stripe', 'amount' => 98, 'currency' => 'EUR', 'scope' => $scope]);
    foreach ($numbers as $number) {
        $module = Module::factory()->create([
            'course_id' => $course->id, 'number' => $number, 'order' => $number,
            'kind' => $number === Module::FINANCIALS_NUMBER ? Module::KIND_FINANCIALS : 'phase',
            'title_es' => "Fase {$number}", 'title_ru' => "Этап {$number}",
        ]);
        $order->orderModules()->create(['module_id' => $module->id, 'unit_price' => 49]);
    }

    (new StripeService(new StripeClient('sk_test_dummy'), 'whsec_test'))->createCheckoutSession(
        $order,
        $course,
        User::factory()->create(['locale' => $locale]),
        'https://example.es/checkout/success',
        'https://example.es/checkout/failure',
    );

    $product = $sent[0]['line_items'][0]['price_data']['product_data'];

    // The course stays the product's name; what of it is bought is said under it.
    expect($product['name'])->toBe('CONSTRUYE')
        ->and($product['description'])->toBe($expected);
})->with([
    'the whole course' => ['es', 'full', [], 'Acceso completo al curso'],
    'two modules, by their numbers' => ['es', 'modules', [3, 5], 'Módulo 3 — Fase 3 · Módulo 5 — Fase 5'],
    'in Russian' => ['ru', 'modules', [3], 'Модуль 3 — Этап 3'],
    // Financials has no module number in the course: its title alone.
    'the extra' => ['es', 'modules', [13], 'Fase 13'],
]);
