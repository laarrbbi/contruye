<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A reference value's template is its key: «profesional», a small template's
 * number, or the id of one of the professional's with a calculator, such as
 * «numeros_gordos_solar» (20 characters, and an id may be as long as its route
 * allows: 41). Twelve characters held only the first two kinds.
 */
return new class extends Migration
{
    private const TABLES = ['template_reference_values', 'template_reference_changes'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('template', 64)->change();
            });
        }
    }

    public function down(): void
    {
        // Back to 12 only while no key is longer: a longer one would be cut.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->whereRaw('LENGTH(template) > 12')->exists()) {
                throw new RuntimeException("{$table} holds a template key longer than 12 characters.");
            }
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('template', 12)->change();
            });
        }
    }
};
