<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    /**
     * How long a transfer / Bizum receipt may wait for an admin before the
     * dashboard flags it. The buyer has already sent the money.
     */
    public const RECEIPT_REVIEW_HOURS = 48;

    /** Every state an order can be in (the column's enum). */
    public const STATUSES = ['pending', 'awaiting_review', 'paid', 'failed', 'refunded'];

    /** Every way an order is paid (the column's enum): the site's methods and the admin's cash. */
    public const METHODS = ['stripe', 'manual_transfer', 'manual_bizum', 'cash'];

    /** Paid outside the site: access opens once an admin has checked the receipt. */
    public const MANUAL_METHODS = ['manual_transfer', 'manual_bizum'];

    /** The states a receipt can still be sent in: not paid, not refunded. */
    public const RECEIPT_STATES = ['pending', 'awaiting_review', 'failed'];

    /**
     * A transfer / Bizum order with no receipt after this many days is closed
     * (`orders:expire-unpaid`), giving its coupon use back: an abandoned order
     * used to hold a limited coupon for ever. A receipt sent later reopens it.
     */
    public const UNPAID_MANUAL_DAYS = 7;

    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'coupon_id',
        'amount',
        'discount_percent',
        'pricing_snapshot',
        'currency',
        'method',
        'scope',
        'status',
        'stripe_session_id',
        'stripe_payment_intent',
        'receipt_path',
        'receipt_uploaded_at',
        'admin_note',
        'paid_at',
        'refunded_c',
        'refunded_at',
        'disputed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'pricing_snapshot' => 'array',
            'paid_at' => 'datetime',
            'receipt_uploaded_at' => 'datetime',
            'refunded_c' => 'integer',
            'refunded_at' => 'datetime',
            'disputed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function orderModules(): HasMany
    {
        return $this->hasMany(OrderModule::class);
    }

    /**
     * The concept the buyer writes on a bank transfer or a Bizum, so the
     * money that lands on the account can be matched to this order.
     */
    public function paymentReference(): string
    {
        return 'CONSTRUYE-'.$this->id;
    }

    /**
     * Store a transfer / Bizum receipt and put the order in the review queue.
     * A receipt re-sent after a rejection takes the order out of `failed`.
     *
     * The state is read again under the row lock: an approval that paid the
     * order while the file was uploading used to be turned back into
     * `awaiting_review`, paid and with its access open.
     *
     * @return bool whether the receipt was attached (false: the order left
     *              those states in the meantime, and nothing was changed)
     */
    public function attachReceipt(string $path): bool
    {
        $attached = DB::transaction(function () use ($path): bool {
            $fresh = self::query()->lockForUpdate()->findOrFail($this->id);

            if (! in_array($fresh->status, self::RECEIPT_STATES, true)) {
                return false;
            }

            if ($fresh->status === 'failed') {
                $fresh->reclaimCouponUse();
            }

            $fresh->update([
                'receipt_path' => $path,
                'receipt_uploaded_at' => now(),
                'status' => 'awaiting_review',
                'admin_note' => null,
            ]);

            return true;
        });

        $this->refresh();

        return $attached;
    }

    /**
     * A failed order gave its coupon use back. Leaving `failed` (a receipt
     * re-sent, a late gateway confirmation, an admin grant) means it holds
     * the use again — unconditionally: the buyer transferred the discounted
     * amount, and a cap reached in the meantime cannot undo that.
     */
    private function reclaimCouponUse(): void
    {
        if ($this->coupon_id !== null) {
            Coupon::query()->whereKey($this->coupon_id)->increment('uses');
        }
    }

    /**
     * Mark the order failed and hand its reserved coupon use back, so an
     * abandoned or refused payment does not consume a limited coupon.
     *
     * @param  list<string>  $from  the states it may leave; closing an unpaid
     *                              order leaves `pending` only, so a receipt
     *                              that arrived in the meantime keeps it open
     * @return bool whether the order was failed now
     */
    public function markFailed(array $from = ['pending', 'awaiting_review']): bool
    {
        $failed = DB::transaction(function () use ($from): bool {
            // Under a row lock, and only from a state that still holds a use:
            // a gateway re-delivers its "failed" event, and every repeat used
            // to hand the coupon use back again — a capped coupon gained one
            // extra use per replay.
            $fresh = self::query()->lockForUpdate()->find($this->id);

            if ($fresh === null || ! in_array($fresh->status, array_intersect($from, ['pending', 'awaiting_review']), true)) {
                return false;
            }

            $fresh->update(['status' => 'failed']);
            $fresh->coupon?->releaseUse();

            return true;
        });

        $this->refresh();

        return $failed;
    }

    /**
     * Transition the order to paid and grant the enrollment, atomically and
     * idempotently. This is the ONLY code path that creates enrollments —
     * used by both the Stripe webhook and manual admin approval, either of
     * which may fire more than once for the same order.
     *
     * A refunded order stays refunded: Stripe re-delivers a checkout event
     * days later, and it used to settle again an order whose money had gone
     * back. A buyer who wants the course again places a new order.
     *
     * @param  list<string>|null  $from  the states it may leave; null: any but
     *                                   paid and refunded. An approval leaves
     *                                   `awaiting_review` only, so one that
     *                                   crosses a rejection does not undo it.
     * @return bool true if the transition happened, false if it was already paid or refunded
     */
    public function markPaidAndEnroll(?array $from = null): bool
    {
        return DB::transaction(function () use ($from): bool {
            // Re-read under a row lock so two concurrent deliveries serialize.
            $fresh = self::query()->lockForUpdate()->find($this->id);

            if ($fresh === null || in_array($fresh->status, ['paid', 'refunded'], true)
                || ($from !== null && ! in_array($fresh->status, $from, true))) {
                return false;
            }

            if ($fresh->status === 'failed') {
                $fresh->reclaimCouponUse();
            }

            $fresh->forceFill([
                'status' => 'paid',
                'paid_at' => $fresh->paid_at ?? now(),
            ])->save();

            if ($fresh->scope === 'modules') {
                // One enrollment per purchased module; skip anything the user
                // already owns (repeat webhooks, overlapping orders).
                foreach ($fresh->orderModules()->pluck('module_id') as $moduleId) {
                    $fresh->openAccess($moduleId);
                }
            } else {
                $fresh->openAccess(null);
            }

            $this->refresh();

            return true;
        });
    }

    /**
     * Open one access (a module, or the whole course when null). Insert first
     * and fall back to the existing row on the unique index, so two orders
     * settling at once cannot both insert. A row a refund closed is this
     * order's now, and open again.
     */
    private function openAccess(?int $moduleId): void
    {
        $enrollment = Enrollment::query()->createOrFirst(
            [
                'user_id' => $this->user_id,
                'course_id' => $this->course_id,
                'module_id' => $moduleId,
            ],
            ['order_id' => $this->id],
        );

        if (! $enrollment->wasRecentlyCreated && ! $enrollment->isActive()) {
            $enrollment->forceFill(['order_id' => $this->id, 'expires_at' => null])->save();
        }
    }

    /**
     * The money went back in full (a refund, a chargeback the seller lost):
     * the order is refunded and closes the access it opened. An access that
     * another paid order of the buyer also paid for (two orders for the same
     * module) passes to that order and stays open. Idempotent, like
     * markPaidAndEnroll: a gateway re-delivers its events.
     *
     * @param  int  $refundedCents  what went back, in cents
     * @return bool true if the order was refunded now
     */
    public function markRefunded(int $refundedCents): bool
    {
        return DB::transaction(function () use ($refundedCents): bool {
            $fresh = self::query()->lockForUpdate()->find($this->id);

            if ($fresh === null || $fresh->status !== 'paid') {
                return false;
            }

            $fresh->forceFill([
                'status' => 'refunded',
                'refunded_c' => max($fresh->refunded_c, $refundedCents),
                'refunded_at' => now(),
            ])->save();

            $enrollments = Enrollment::query()->where('order_id', $fresh->id)->lockForUpdate()->get();

            foreach ($enrollments as $enrollment) {
                $other = $fresh->otherOrderPayingFor($enrollment->module_id);

                if ($other !== null) {
                    $enrollment->forceFill(['order_id' => $other->id])->save();
                } elseif ($enrollment->isActive()) {
                    $enrollment->forceFill(['expires_at' => now()])->save();
                }
            }

            $this->refresh();

            return true;
        });
    }

    /**
     * Part of a paid order went back: the order stays paid and its access
     * open, and it says how much was returned. Stripe states the running
     * total, so a re-delivered event changes nothing.
     *
     * @return bool true if the amount refunded changed
     */
    public function recordPartialRefund(int $refundedCents): bool
    {
        $changed = self::query()
            ->whereKey($this->id)
            ->where('status', 'paid')
            ->where('refunded_c', '<', $refundedCents)
            ->update(['refunded_c' => $refundedCents]);

        $this->refresh();

        return $changed > 0;
    }

    /** The buyer's bank disputes the payment. @return bool true if it was not flagged yet */
    public function markDisputed(): bool
    {
        $changed = self::query()->whereKey($this->id)->whereNull('disputed_at')->update(['disputed_at' => now()]);

        $this->refresh();

        return $changed > 0;
    }

    /** The dispute ended and the money stayed. @return bool true if it was flagged */
    public function clearDispute(): bool
    {
        $changed = self::query()->whereKey($this->id)->whereNotNull('disputed_at')->update(['disputed_at' => null]);

        $this->refresh();

        return $changed > 0;
    }

    /** Another paid order of this buyer that pays for the same access (a module, or the whole course when null). */
    private function otherOrderPayingFor(?int $moduleId): ?self
    {
        $query = self::query()
            ->whereKeyNot($this->id)
            ->where('user_id', $this->user_id)
            ->where('course_id', $this->course_id)
            ->where('status', 'paid');

        if ($moduleId === null) {
            $query->where('scope', 'full');
        } else {
            $query->where('scope', 'modules')
                ->whereHas('orderModules', fn ($orderModules) => $orderModules->where('module_id', $moduleId));
        }

        return $query->orderBy('paid_at')->orderBy('id')->first();
    }
}
