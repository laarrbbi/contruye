<?php

namespace App\Jobs;

use App\Mail\PaymentConfirmedMail;
use App\Models\AuditLog;
use App\Models\Order;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Processes a signature-verified payment webhook payload (Stripe). Safe to
 * run multiple times for the same event: enrollment is granted through
 * Order::markPaidAndEnroll(), which is idempotent, and the confirmation mail is only queued when that call actually transitions the
 * order to paid — in the same transaction, so a retry after a failed queue
 * write still sends it. Refunds and disputes are idempotent the same way.
 */
class ProcessPaymentEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Stripe has its 200 already and will not send the event again: a buyer
     * who paid has no access until this runs. So it keeps trying for hours
     * (a database restart, a deadlock), waiting longer each time, instead of
     * giving up after the worker's few tries.
     *
     * @return list<int> seconds before each new try; the last one repeats
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    /**
     * @param  'stripe'  $provider
     * @param  array<string, mixed>  $payload  decoded webhook payload / event
     */
    public function __construct(
        public readonly string $provider,
        public readonly array $payload,
    ) {}

    public function handle(): void
    {
        $type = $this->payload['type'] ?? null;

        // Stripe nests the checkout session under `data.object`.
        $object = $this->payload['data']['object'] ?? [];

        if (! is_array($object)) {
            $object = [];
        }

        match ($type) {
            // The buyer finished the checkout. A card is paid by then; a method
            // that settles later (a SEPA debit) is not, and Stripe sends the
            // outcome days after as async_payment_succeeded or _failed.
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded' => $this->markPaid($object),
            'checkout.session.async_payment_failed',
            'checkout.session.expired' => $this->markFailed($object),
            // The money went back, in full or in part (`data.object` is the charge).
            'charge.refunded' => $this->refund($object),
            // The buyer's bank disputes the payment (`data.object` is the dispute).
            'charge.dispute.created' => $this->dispute($object),
            'charge.dispute.closed' => $this->closeDispute($object),
            default => Log::info('Ignoring unhandled payment webhook event', [
                'provider' => $this->provider,
                'type' => $type,
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function markPaid(array $object): void
    {
        $order = $this->findOrder($object);

        if ($order === null) {
            Log::warning('Payment webhook references an unknown order', [
                'provider' => $this->provider,
                'object_id' => $object['id'] ?? null,
            ]);

            return;
        }

        // A refund or a dispute names the payment by its PaymentIntent, which
        // the session carries once the buyer has paid or authorised a debit.
        $this->recordPaymentIntent($order, $object);

        // Only money Stripe has collected opens the course. A session paid with
        // a method that settles later completes "unpaid": its course opened on
        // the promise of a debit that could still bounce.
        $paymentStatus = $object['payment_status'] ?? null;

        if ($paymentStatus !== 'paid') {
            Log::info('Checkout session not paid yet; the order waits for Stripe', [
                'provider' => $this->provider,
                'order_id' => $order->id,
                'payment_status' => $paymentStatus,
            ]);

            return;
        }

        if (! $this->amountMatches($order, $object)) {
            Log::warning('Payment webhook amount does not match the order; ignored', [
                'provider' => $this->provider,
                'order_id' => $order->id,
                'order_amount' => $order->amount,
                'order_currency' => $order->currency,
            ]);

            return;
        }

        // One transaction for the transition and the queued mail. Queued
        // after the commit, a failure to queue left the order paid, the
        // retried job saw "already paid", and the buyer was never told.
        DB::transaction(function () use ($order): void {
            if ($order->markPaidAndEnroll()) {
                Mail::to($order->user)->queue(new PaymentConfirmedMail($order));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function recordPaymentIntent(Order $order, array $session): void
    {
        $intent = $session['payment_intent'] ?? null;

        if (! is_string($intent) || $intent === '' || $order->stripe_payment_intent !== null) {
            return;
        }

        try {
            Order::query()->whereKey($order->id)->whereNull('stripe_payment_intent')
                ->update(['stripe_payment_intent' => $intent]);
        } catch (UniqueConstraintViolationException) {
            // One PaymentIntent pays one session: another order holding it is
            // a fault to look at, never a reason to take it from that order.
            Log::error('Payment webhook names a PaymentIntent another order holds', [
                'provider' => $this->provider,
                'order_id' => $order->id,
                'payment_intent' => $intent,
            ]);
        }

        $order->refresh();
    }

    /**
     * `charge.refunded`: a full refund refunds the order and closes its
     * access; a partial one is recorded and leaves the access open.
     *
     * @param  array<string, mixed>  $charge
     */
    private function refund(array $charge): void
    {
        $order = $this->orderPaidWith($charge);
        $refunded = $charge['amount_refunded'] ?? null;

        if ($order === null || ! is_int($refunded)) {
            return;
        }

        // `refunded` is Stripe's word that the charge was refunded in full.
        $full = ($charge['refunded'] ?? false) === true;

        // One transaction for the change and its entry: with the change alone
        // committed, the retried job found it made and never recorded it.
        DB::transaction(function () use ($order, $charge, $refunded, $full): void {
            if ($full ? $order->markRefunded($refunded) : $order->recordPartialRefund($refunded)) {
                AuditLog::record(null, $full ? 'order.refunded' : 'order.partially_refunded', $order, [
                    'source' => $this->provider,
                    'refunded_c' => $refunded,
                    'charge' => $charge['id'] ?? null,
                ]);
            }
        });
    }

    /**
     * `charge.dispute.created`: the order is flagged for the admin. The access
     * stays open until the dispute is decided.
     *
     * @param  array<string, mixed>  $dispute
     */
    private function dispute(array $dispute): void
    {
        $order = $this->orderPaidWith($dispute);

        if ($order === null) {
            return;
        }

        DB::transaction(function () use ($order, $dispute): void {
            if ($order->markDisputed()) {
                AuditLog::record(null, 'order.disputed', $order, [
                    'source' => $this->provider,
                    'dispute' => $dispute['id'] ?? null,
                    'reason' => $dispute['reason'] ?? null,
                    'amount_c' => $dispute['amount'] ?? null,
                ]);
            }
        });
    }

    /**
     * `charge.dispute.closed`: lost, the bank gave the money back to the buyer
     * and the order is refunded like any other. Any other ending (won, an
     * inquiry closed, a dispute prevented) leaves the money with the seller;
     * a refund that went with it arrives as its own `charge.refunded`. Either
     * way the dispute is no longer open: the audit log keeps how it ended.
     *
     * @param  array<string, mixed>  $dispute
     */
    private function closeDispute(array $dispute): void
    {
        $order = $this->orderPaidWith($dispute);

        if ($order === null) {
            return;
        }

        $status = $dispute['status'] ?? null;
        $amount = $dispute['amount'] ?? null;

        DB::transaction(function () use ($order, $dispute, $status, $amount): void {
            $refunded = $status === 'lost'
                && $order->markRefunded(is_int($amount) ? $amount : $order->amount * 100);

            if ($order->clearDispute() || $refunded) {
                AuditLog::record(null, $refunded ? 'order.refunded' : 'order.dispute_closed', $order, [
                    'source' => $this->provider,
                    'dispute' => $dispute['id'] ?? null,
                    'status' => $status,
                    'refunded_c' => $refunded ? $order->refunded_c : null,
                ]);
            }
        });
    }

    /**
     * The order a charge or a dispute belongs to: the one whose checkout the
     * PaymentIntent paid. Nothing else identifies it: an event for a payment
     * no order holds changes nothing.
     *
     * @param  array<string, mixed>  $object
     */
    private function orderPaidWith(array $object): ?Order
    {
        $intent = $object['payment_intent'] ?? null;

        $order = is_string($intent) && $intent !== ''
            ? Order::query()
                ->where('stripe_payment_intent', $intent)
                ->where('method', $this->provider)
                ->first()
            : null;

        if ($order === null) {
            Log::warning('Payment webhook names a payment no order holds', [
                'provider' => $this->provider,
                'type' => $this->payload['type'] ?? null,
                'object_id' => $object['id'] ?? null,
                'payment_intent' => is_string($intent) ? $intent : null,
            ]);
        }

        return $order;
    }

    /** The gateway that signed this event must be the one the order was placed with. */
    private function belongsToProvider(Order $order): bool
    {
        return $order->method === $this->provider;
    }

    /**
     * The amount actually collected must equal what was owed, in the same
     * currency. Without this, a signed event for a 1 € checkout would settle
     * a 490 € order. A checkout session always states both: one that does
     * not settles nothing.
     *
     * @param  array<string, mixed>  $object
     */
    private function amountMatches(Order $order, array $object): bool
    {
        $paid = $object['amount_total'] ?? null;
        $currency = $object['currency'] ?? null;

        if (! is_int($paid) || ! is_string($currency)) {
            return false;
        }

        // Stripe quotes minor units (cents) in lowercase currency codes;
        // orders hold whole euros.
        return strtoupper($currency) === strtoupper((string) $order->currency)
            && $paid === $order->amount * 100;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function markFailed(array $object): void
    {
        $order = $this->findOrder($object);

        if ($order !== null && $order->status !== 'paid') {
            $order->markFailed();
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function findOrder(array $object): ?Order
    {
        $orderId = $object['metadata']['order_id'] ?? null;

        if ($orderId !== null) {
            $order = Order::query()->find($orderId);

            // The order id travels in attacker-influenced metadata, so it must
            // also belong to the provider that signed this event — otherwise a
            // Stripe webhook could settle a cash or bank-transfer order.
            if ($order !== null && $this->belongsToProvider($order)) {
                return $order;
            }
        }

        // Fallback: match on the provider's checkout/session id.
        $externalId = $object['id'] ?? null;

        if ($externalId === null) {
            return null;
        }

        return Order::query()->where('stripe_session_id', $externalId)->first();
    }
}
