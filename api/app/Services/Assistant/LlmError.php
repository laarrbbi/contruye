<?php

namespace App\Services\Assistant;

use RuntimeException;

/**
 * The model could not answer: rate limit, overload, network, a bad request. Never carries the key.
 *
 * `retryable`: another model may answer instead (the cascade's fallback).
 * `again`: the same request may succeed if it is sent again (the model busy or out of reach, a
 * fault on its side), after `wait` seconds when the API said how long.
 */
final class LlmError extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable = false,
        public readonly string $kind = 'error',
        public readonly bool $again = false,
        public readonly ?float $wait = null,
    ) {
        parent::__construct($message);
    }
}
