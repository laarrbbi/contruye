<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * What `/up` checks before it answers 200: the deploy's last step and any
 * uptime monitor rely on it. Each check throws, and Laravel's health route
 * then answers 500 and logs why; the page itself never says why.
 *
 * - The database answers.
 * - The cache keeps what is put in it (every request limit lives there).
 * - The directories the app writes to are writable: the private disk (the
 *   buyers' receipts, the news pictures), the logs, the compiled views (every
 *   e-mail and invoice is a view).
 * - A queue worker is running: on the database queue, no job due for longer
 *   than QUEUE_MAX_WAIT_MINUTES is still waiting. Without a worker, payments
 *   still arrive and no one gets access, no mail leaves.
 */
final class Health
{
    public const QUEUE_MAX_WAIT_MINUTES = 10;

    public static function check(): void
    {
        self::database();
        self::cache();
        self::storage();
        self::queue();
    }

    private static function database(): void
    {
        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            throw new RuntimeException('Health: the database does not answer.', previous: $e);
        }
    }

    private static function cache(): void
    {
        $key = 'health:'.Str::random(20);

        try {
            Cache::put($key, 'ok', 60);
            $kept = Cache::get($key);
            Cache::forget($key);
        } catch (Throwable $e) {
            throw new RuntimeException('Health: the cache does not answer.', previous: $e);
        }

        if ($kept !== 'ok') {
            throw new RuntimeException('Health: the cache does not keep what is put in it.');
        }
    }

    private static function storage(): void
    {
        foreach ([config('filesystems.disks.local.root'), storage_path('logs'), config('view.compiled')] as $directory) {
            if (! is_string($directory) || ! is_dir($directory) || ! is_writable($directory)) {
                throw new RuntimeException("Health: the app cannot write to {$directory}.");
            }
        }
    }

    private static function queue(): void
    {
        if (config('queue.default') !== 'database') {
            return;
        }

        $queue = config('queue.connections.database');
        $waiting = DB::connection($queue['connection'] ?? null)
            ->table($queue['table'] ?? 'jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subMinutes(self::QUEUE_MAX_WAIT_MINUTES)->getTimestamp())
            ->exists();

        if ($waiting) {
            throw new RuntimeException('Health: a job has waited more than '.self::QUEUE_MAX_WAIT_MINUTES.' minutes: no queue worker is running.');
        }
    }
}
