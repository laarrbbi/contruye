<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;

/**
 * Closes the transfer / Bizum orders that never got a receipt within
 * Order::UNPAID_MANUAL_DAYS, through Order::markFailed, which gives back the
 * coupon use each one was holding: a limited code used to stay taken by
 * orders nobody paid, and real buyers were refused it. Nothing is lost for the
 * buyer: a receipt sent later takes the order (and its use) back for review.
 */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Close transfer and Bizum orders left without a receipt, releasing their coupon use';

    public function handle(): int
    {
        $closed = 0;

        Order::query()
            ->where('status', 'pending')
            ->whereIn('method', Order::MANUAL_METHODS)
            ->where('created_at', '<', now()->subDays(Order::UNPAID_MANUAL_DAYS))
            // By id, not by page: each order closed leaves the selection, and
            // pages counted by offset would skip as many as were closed.
            ->eachById(function (Order $order) use (&$closed): void {
                // Re-read under a lock, from `pending` only: a receipt that
                // arrived meanwhile keeps the order open.
                $closed += $order->markFailed(from: ['pending']) ? 1 : 0;
            });

        $this->info("{$closed} unpaid transfer or Bizum orders closed.");

        return self::SUCCESS;
    }
}
