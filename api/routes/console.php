<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The three offers: record new moments, e-mail the windows that just opened.
// Needs the scheduler running (docker compose: `scheduler`; production:
// deploy/supervisor/construye-scheduler.conf).
Schedule::command('offers:send')->everyTenMinutes()->withoutOverlapping();

// Transfer / Bizum orders with no receipt after Order::UNPAID_MANUAL_DAYS close,
// and give their coupon use back.
Schedule::command('orders:expire-unpaid')->dailyAt('03:40')->withoutOverlapping();

// Nicolás: traces older than assistant.trace_days and expired cached answers go.
Schedule::command('assistant:prune')->dailyAt('04:10')->withoutOverlapping();
