<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A legal parameter or a community that a new package no longer has is
 * retired, never deleted (LegalParametersSeeder). The engine refuses a code
 * or a name its package does not hold, so a retired row is no longer sent,
 * shown or edited; it keeps its last value.
 */
return new class extends Migration
{
    private const TABLES = ['legal_parameters', 'legal_region_rates'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('retired_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Without the column a retired rate would be in force again, and the
        // engine, which refuses it, would fail every calculation.
        foreach (self::TABLES as $name) {
            if (DB::table($name)->whereNotNull('retired_at')->exists()) {
                throw new RuntimeException("{$name} holds rates the package no longer has: this migration cannot be rolled back.");
            }
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('retired_at');
            });
        }
    }
};
