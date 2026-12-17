<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The printable "ficha de actuación" came with Ebni's course. CONSTRUYE's
 * package has none (its Lesson 7.4 is «Plazo y reporting»), no seeder or
 * admin form ever set the flag, and its route served nothing anyone could
 * reach: the column goes with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('lessons', 'is_reflex_sheet')) {
            Schema::table('lessons', fn (Blueprint $table) => $table->dropColumn('is_reflex_sheet'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('lessons', 'is_reflex_sheet')) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->boolean('is_reflex_sheet')->default(false)->after('is_free_preview');
            });
        }
    }
};
