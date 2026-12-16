<?php

use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A coupon's last day was stored as that day's UTC midnight, so a code «valid
 * until 31/12» was refused from 01:00 Madrid on the 31st. The admin's form only
 * ever wrote days, so a stored midnight is a typed day: it is now that whole
 * day in Madrid (BusinessCalendar::endOfDay), as the form saves it from now on.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('coupons')->whereNotNull('expires_at')->eachById(function (object $coupon) {
            $at = CarbonImmutable::parse($coupon->expires_at, 'UTC');
            if ($at->format('H:i:s') === '00:00:00') {
                DB::table('coupons')->where('id', $coupon->id)->update(['expires_at' => BusinessCalendar::endOfDay($at->toDateString())]);
            }
        });
    }

    public function down(): void
    {
        // Each last day is read as the admin meant it; there is nothing to put back.
    }
};
