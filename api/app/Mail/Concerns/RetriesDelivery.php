<?php

namespace App\Mail\Concerns;

/**
 * A mail that meets a hiccup of the mail server (a timeout, a refused
 * connection) is tried again, later each time, instead of failing at once:
 * a payment confirmation, an invoice or a reset link is not lost to a few
 * seconds of downtime. The policy is the mail's own, so it holds however
 * the worker is started (`queue:work` alone tries once). A mail that has
 * used up its tries is logged at error and counted on the admin dashboard
 * (AppServiceProvider, StatsController).
 */
trait RetriesDelivery
{
    /** Five tries over about six minutes. */
    public int $tries = 5;

    /**
     * @return list<int> seconds before each new try; the last one repeats
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }
}
