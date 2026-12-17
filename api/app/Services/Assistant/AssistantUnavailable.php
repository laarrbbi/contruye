<?php

namespace App\Services\Assistant;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * The assistant does not take this question: not configured, not open yet,
 * not enrolled, the day's budget spent, no credits left, a question already
 * running. The reason is a code the API and the page translate.
 */
final class AssistantUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    /**
     * Seconds until time alone lets the question through, or null: only the
     * day's budget comes back by itself, at midnight in Madrid. Not configured
     * or not open yet waits for the owner; no credits is the month's (402).
     */
    public function retryAfter(): ?int
    {
        if ($this->reason !== 'paused') {
            return null;
        }

        return max(1, (int) ceil(CarbonImmutable::now()->diffInSeconds(Availability::today()->addDay())));
    }

    /** The HTTP status the API answers with. */
    public function status(): int
    {
        return match ($this->reason) {
            'no_credits' => 402,
            'busy' => 409,
            'not_enrolled' => 403,
            default => 503,
        };
    }
}
