<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\MeterCourseContent;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottlePerRoute;
use App\Support\ErrorMessages;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Public pages for search engines and link previews, without the
        // session middleware the web group would add.
        then: function () {
            Route::middleware([])->group(base_path('routes/seo.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a TLS terminator, PHP sees plain HTTP: url() then builds
        // http:// links for invoices and receipts, which the browser blocks as
        // mixed content. Private ranges only — never '*', which would let a
        // caller forge its own scheme and client IP.
        $middleware->trustProxies(
            at: ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->statefulApi();

        // The offer e-mail's pages post to their own signed address, which is
        // what says whose they are: served by the API, they have no session to
        // hold a form token, and a mail client's one-click unsubscribe has none.
        $middleware->validateCsrfTokens(except: ['api/offers/*']);

        // A browser following a link to a protected file (an invoice PDF, a
        // receipt) after its session expired was sent to route('login'), which
        // an API-only app does not have: a 500. It now lands on the SPA's sign-in
        // page; JSON callers still get their 401.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->expectsJson()
            ? null
            : rtrim((string) config('app.frontend_url'), '/').'/login');

        // The language is read first. Laravel runs signing in, the request
        // limits and the route's records ahead of anything it does not know,
        // so «too many attempts» and «not found» were worded before the
        // reader's language was known: Spanish on an English page.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetLocale::class);

        $middleware->api(append: [
            SetLocale::class,
            // The 'api' limiter (120/min, per user or IP) was defined in
            // AppServiceProvider but attached to no route — every endpoint
            // without its own throttle was unlimited.
            'throttle:api',
        ]);

        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'content' => MeterCourseContent::class,
            // A route's «throttle:20,1» counts that route's requests only.
            'throttle' => ThrottlePerRoute::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // What Laravel words itself reaches an API caller in the caller's
        // language (App\Support\ErrorMessages). The language is read again
        // here: a route that does not exist, a method it does not take, an
        // expired form or maintenance refuse the request before SetLocale.

        // A guest on a route behind auth:sanctum read «Unauthenticated.» in
        // English on every page, although its translations were written.
        // A browser following a link is still sent to the SPA's sign-in page.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            app()->setLocale(SetLocale::fromRequest($request));

            return response()->json(['message' => __('Unauthenticated.')], 401);
        });

        // A bare abort(403) / abort(404) sent {"message": ""} in production, a
        // missing route model leaked "No query results for model
        // [App\Models\Order] 5", and the router's 404 and 405, an expired
        // form (419) and maintenance (503) answered in English. The app's own
        // messages pass untouched.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->expectsJson()) {
                return null;
            }

            app()->setLocale(SetLocale::fromRequest($request));

            $message = ErrorMessages::forHttpException($e);

            return $message === null ? null : response()->json(['message' => $message], $e->getStatusCode(), $e->getHeaders());
        });

        // Laravel's built-in 429 body is hardcoded English ("Too Many
        // Attempts."); render it localized for API consumers instead.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            return response()->json([
                'message' => __('Too many attempts. Please try again in a moment.'),
            ], 429, $e->getHeaders());
        });

        // An error the code did not expect: {"message": "Server Error"}.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->expectsJson()) {
                app()->setLocale(SetLocale::fromRequest($request));
            }

            return ErrorMessages::forUnexpected($response);
        });
    })
    ->create();
