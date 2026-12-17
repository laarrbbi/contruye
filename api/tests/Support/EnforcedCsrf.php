<?php

namespace Tests\Support;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Laravel lets every form through in tests; this one checks, as production
 * does. A test that needs it names it as Sanctum's CSRF middleware
 * (`sanctum.middleware.validate_csrf_token`) and calls from a stateful origin.
 */
class EnforcedCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}
