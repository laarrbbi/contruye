<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:20,1` on a route is that route's limit.
 *
 * Laravel counts every such limit of a person (of an address, signed out) on
 * one counter, whatever the route, and each route compares that one count
 * with its own maximum. So six readings of the provinces (60 a minute) used
 * up the newsletter's five sign-ups, and twenty figures typed in a module's
 * template, each one a calculation (60 a minute), refused its Excel and the
 * professional template (20 a minute): «Demasiados intentos» for someone who
 * had done nothing too many times.
 *
 * Here the counter is the route's (its method and its path as written, so
 * every template of a course shares one) and the person's. Named limiters
 * (`throttle:api`, `throttle:auth`…) say their own key and are not touched.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return sha1(implode('|', [
            $route?->methods()[0] ?? $request->method(),
            $route?->uri() ?? $request->path(),
            parent::resolveRequestSignature($request),
        ]));
    }
}
