<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Each job runs one at a time. Its lock is released when the run ends; a run
// killed outright (the scheduler's supervisor stopped mid-run) holds the next
// ones back only until the lock expires, minutes after the run should have
// ended, never the day Laravel's default would. A run that fails says so in
// the log.
$failed = fn (string $command) => fn () => Log::error("Scheduled command failed: {$command}", ['command' => $command]);

// The three offers: record new moments, e-mail the windows that just opened.
// Needs the scheduler running (docker compose: `scheduler`; production:
// deploy/supervisor/construye-scheduler.conf).
Schedule::command('offers:send')->everyTenMinutes()->withoutOverlapping(15)->onFailure($failed('offers:send'));

// Transfer / Bizum orders with no receipt after Order::UNPAID_MANUAL_DAYS close,
// and give their coupon use back.
Schedule::command('orders:expire-unpaid')->dailyAt('03:40')->withoutOverlapping(60)->onFailure($failed('orders:expire-unpaid'));

// Nicolás: traces older than assistant.trace_days and expired cached answers go.
Schedule::command('assistant:prune')->dailyAt('04:10')->withoutOverlapping(60)->onFailure($failed('assistant:prune'));
