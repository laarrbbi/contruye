<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * The meter on every route that serves course material (a lesson, a
 * module's texts, a document, a province's guide, a quiz, a download).
 *
 * - A ceiling per minute and per hour, per student: reading never comes near
 *   it, a script walking the whole course does, and gets a 429 that says why.
 * - Distinct pages read in 24 hours: above the alert line the owner gets one
 *   audit entry per day ("content.unusual_reading"), with the count, so an
 *   account being emptied is seen. Nothing is blocked for that alone.
 * - Every answer is marked private and not to be stored: the material does
 *   not stay in a shared cache or on the disk of a borrowed computer.
 *
 * Admins are not metered: they write the material.
 */
class MeterCourseContent
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null && ! $user->isAdmin()) {
            $minute = 'content:m:'.$user->id;
            $hour = 'content:h:'.$user->id;

            // Counted first, decided on the count it returns: a check made
            // before counting let requests that came together all pass it
            // (11 served at a ceiling of 10). The hour counts what the minute
            // let through.
            $over = match (true) {
                RateLimiter::hit($minute, 60) > config('protection.per_minute') => $minute,
                RateLimiter::hit($hour, 3600) > config('protection.per_hour') => $hour,
                default => null,
            };

            if ($over !== null) {
                $this->recordOnce($user, 'content.rate_limited', 'hour', ['path' => $request->path()]);

                return response()->json([
                    'message' => __('You have opened a lot of course pages in a short time. Wait a few minutes and carry on.'),
                ], 429, ['Retry-After' => (string) RateLimiter::availableIn($over)]);
            }

            $this->countDistinct($user, $request);
        }

        $response = $next($request);

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** One entry per student and kind per window, never a flood. */
    private function recordOnce(User $user, string $action, string $window, array $meta): void
    {
        $ttl = $window === 'hour' ? 3600 : 86400;

        if (Cache::add("content:audit:{$action}:{$user->id}", true, $ttl)) {
            AuditLog::record($user, $action, $user, $meta);
        }
    }

    /**
     * Each page counts once a day, and the count is kept by the store itself.
     * A list read, changed and written back lost the pages of the requests
     * that ran beside it (20 of 30 recorded): a script reading in parallel
     * stayed under the alert line.
     */
    private function countDistinct(User $user, Request $request): void
    {
        $day = now()->format('Y-m-d');
        $ttl = now()->addDay();

        if (! Cache::add("content:page:{$user->id}:{$day}:".sha1($request->path()), true, $ttl)) {
            return; // read already today
        }

        $counter = "content:distinct:{$user->id}:{$day}";
        Cache::add($counter, 0, $ttl);
        $pages = (int) Cache::increment($counter);

        if ($pages > config('protection.daily_alert')) {
            $this->recordOnce($user, 'content.unusual_reading', 'day', ['pages_today' => $pages]);
        }
    }
}
