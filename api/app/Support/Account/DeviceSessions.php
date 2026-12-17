<?php

namespace App\Support\Account;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The devices a user is signed in on: the rows of the database session store
 * that carry their id. A session's id is the cookie that signs in, so it never
 * leaves the server; each row goes out under a keyed hash of it instead, which
 * names the row and cannot be turned back into the cookie.
 *
 * Only the database store keeps a list to read. With another driver (the
 * tests' array store) there is nothing to list and nothing to close.
 */
final class DeviceSessions
{
    public static function supported(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @return Collection<int, array{id: string, browser: string|null, os: string|null, ip: string|null, last_active_at: string, current: bool}>
     */
    public static function list(User $user, ?string $currentId): Collection
    {
        if (! self::supported()) {
            return collect();
        }

        return self::rows($user)
            ->map(fn (object $row) => [
                'id' => self::publicId($row->id),
                'browser' => UserAgent::browser($row->user_agent),
                'os' => UserAgent::os($row->user_agent),
                'ip' => $row->ip_address,
                'last_active_at' => Carbon::createFromTimestamp($row->last_activity)->toISOString(),
                'current' => $currentId !== null && hash_equals($row->id, $currentId),
            ])
            ->values();
    }

    /** Close one session by its public id; never the current one. */
    public static function close(User $user, string $publicId, ?string $currentId): bool
    {
        if (! self::supported()) {
            return false;
        }

        $row = self::rows($user)->first(fn (object $row) => hash_equals(self::publicId($row->id), $publicId));

        if ($row === null || ($currentId !== null && hash_equals($row->id, $currentId))) {
            return false;
        }

        return self::table()->where('id', $row->id)->delete() > 0;
    }

    /** Close every session but the current one. */
    public static function closeOthers(User $user, ?string $currentId): int
    {
        if (! self::supported()) {
            return 0;
        }

        return self::table()
            ->where('user_id', $user->id)
            ->when($currentId !== null, fn ($query) => $query->where('id', '!=', $currentId))
            ->delete();
    }

    /**
     * Keep at most $max sessions: the oldest by last activity are closed, the
     * current one never. Run after a sign-in, so one account cannot be read on
     * many screens at once.
     *
     * The account's sign-ins serialize on its row, and the current session's
     * row is written here rather than when the request ends (the session
     * store then updates it): two sign-ins at the same moment each counted
     * only the older sessions, and three stayed open at a limit of two. A
     * limit below one is a mistake in the settings, never «no limit».
     */
    public static function keepNewest(User $user, int $max, ?string $currentId): int
    {
        if (! self::supported()) {
            return 0;
        }

        $max = max(1, $max);

        return DB::transaction(function () use ($user, $max, $currentId): int {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            if ($currentId !== null) {
                self::table()->insertOrIgnore([
                    'id' => $currentId,
                    'user_id' => $user->id,
                    'ip_address' => request()->ip(),
                    'user_agent' => substr((string) request()->userAgent(), 0, 500),
                    'payload' => base64_encode(serialize([])),
                    'last_activity' => now()->getTimestamp(),
                ]);
            }

            // Sessions idle past their lifetime sign no one in: they take no
            // place, and go.
            self::table()
                ->where('user_id', $user->id)
                ->where('last_activity', '<', self::openSince())
                ->when($currentId !== null, fn ($query) => $query->where('id', '!=', $currentId))
                ->delete();

            $others = self::rows($user)
                ->reject(fn (object $row) => $currentId !== null && hash_equals($row->id, $currentId))
                ->values();

            // The current session takes one of the places.
            $excess = $others->slice($max - 1);

            if ($excess->isEmpty()) {
                return 0;
            }

            return self::table()->whereIn('id', $excess->pluck('id'))->delete();
        });
    }

    public static function publicId(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 24);
    }

    /**
     * The sessions still open: one idle past the session lifetime no longer
     * signs anyone in, so it is neither listed nor counted.
     *
     * @return Collection<int, object> newest first
     */
    private static function rows(User $user): Collection
    {
        return self::table()
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', self::openSince())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    /** The last activity of a session still open (Laravel's own test of an expired one). */
    private static function openSince(): int
    {
        return now()->subMinutes((int) config('session.lifetime'))->getTimestamp();
    }

    private static function table(): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }
}
