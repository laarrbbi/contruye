<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::fromRequest($request));

        return $next($request);
    }

    /**
     * The reader's language. Accept any standards-compliant header ('es-ES',
     * 'en-GB,es;q=0.8', …): keep only the primary subtag of the first
     * (highest-priority) tag, and the default when it is not one we speak.
     *
     * The error rendering reads it too: a route that does not exist, an
     * expired form or maintenance mode refuse the request before this
     * middleware runs.
     */
    public static function fromRequest(Request $request): string
    {
        $header = (string) $request->header('Accept-Language', '');
        $primary = strtolower(substr(trim(explode(',', $header)[0]), 0, 2));

        $supported = config('locales.supported', []);

        return in_array($primary, $supported, true) ? $primary : (string) config('locales.default');
    }
}
