<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Module;
use App\Models\Order;
use App\Models\OrderModule;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Stripe\ApiRequestor;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Stripe hosted Checkout, in euros, with the payment methods the owner turns
 * on in the Stripe Dashboard. Some of them (a SEPA debit) settle days after
 * the checkout: ProcessPaymentEvent opens the course only once Stripe says
 * the session is paid.
 */
class StripeService
{
    public function __construct(
        private readonly StripeClient $client,
        private readonly string $webhookSecret,
    ) {}

    public static function fromConfig(): self
    {
        $secret = (string) config('services.stripe.secret');

        // Every Stripe call of the process goes through this client: the SDK's
        // own waits up to 30 s to connect and 80 to answer, holding a worker.
        // No retry: a session is created once (a retry needs an idempotency key).
        ApiRequestor::setHttpClient((new CurlClient)
            ->setConnectTimeout((int) config('services.stripe.connect_timeout'))
            ->setTimeout((int) config('services.stripe.timeout')));

        return new self(
            // The SDK throws on an empty-string key, which turned an
            // unconfigured Stripe into a 500 on the webhook route instead of
            // the 403 below. Verifying a webhook never needs the API key.
            new StripeClient($secret === '' ? [] : $secret),
            (string) config('services.stripe.webhook_secret'),
        );
    }

    /**
     * Stripe takes money only when both halves are set: the API key opens
     * the session, the webhook secret is what settles the order. One
     * without the other is a checkout that can never be paid.
     */
    public static function isConfigured(): bool
    {
        return trim((string) config('services.stripe.secret')) !== ''
            && trim((string) config('services.stripe.webhook_secret')) !== '';
    }

    /**
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(
        Order $order,
        Course $course,
        User $user,
        string $successUrl,
        string $cancelUrl,
    ): array {
        $session = $this->client->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $user->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $order->amount * 100, // EUR cents
                    'product_data' => [
                        'name' => $course->localizedTitle($user->locale),
                        // What this payment buys, on Stripe's page and in the
                        // owner's dashboard: the course alone named a
                        // one-module or an extra order as the whole course.
                        'description' => self::purchased($order, $user->locale ?: config('locales.default')),
                    ],
                ],
            ]],
            'metadata' => ['order_id' => (string) $order->id],
            // The payment the owner sees, and refunds, in the Stripe Dashboard
            // names its order too.
            'payment_intent_data' => ['metadata' => ['order_id' => (string) $order->id]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return ['id' => $session->id, 'url' => (string) $session->url];
    }

    /** The order's modules, by number and title, or the whole course, in a language. */
    private static function purchased(Order $order, string $locale): string
    {
        if ($order->scope !== 'modules') {
            return __('Full access to the course', [], $locale);
        }

        return $order->orderModules()->with('module')->get()
            ->map(fn (OrderModule $line) => $line->module)
            ->filter()
            // Financials, the extra, has no module number in the course.
            ->map(fn (Module $module) => $module->isFinancials()
                ? $module->localizedTitle($locale)
                : __('Module :number — :title', [
                    'number' => $module->number ?? $module->order,
                    'title' => $module->localizedTitle($locale),
                ], $locale))
            ->implode(' · ');
    }

    /**
     * Verify the Stripe-Signature header against the raw payload and
     * return the decoded event, or null if the signature is invalid.
     */
    public function constructEvent(string $rawPayload, ?string $signatureHeader): ?Event
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            return null;
        }

        // Stripe's SDK does not reject an empty secret: it would happily
        // verify hash_hmac(..., ''), which any attacker can produce. The
        // shipped .env.example leaves this blank, so guard it here.
        if ($this->webhookSecret === '') {
            Log::error('Stripe webhook rejected: STRIPE_WEBHOOK_SECRET is not configured.');

            return null;
        }

        try {
            return Webhook::constructEvent($rawPayload, $signatureHeader, $this->webhookSecret);
        } catch (\UnexpectedValueException|SignatureVerificationException) {
            return null;
        }
    }
}
