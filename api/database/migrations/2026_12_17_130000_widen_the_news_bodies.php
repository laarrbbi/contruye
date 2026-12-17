<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A piece of news may be 50 000 characters long in every language (the admin's
 * rule), but its body was a TEXT column: 65 535 bytes, which a Russian,
 * Ukrainian or Arabic text of 40 000 letters passes (two bytes a letter). Such
 * a piece was refused with a server error instead of being saved. MEDIUMTEXT
 * holds 16 MB.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->bodies(fn (Blueprint $table, string $column) => $table->mediumText($column)->nullable()->change());
    }

    /** Back to TEXT: a body over 65 535 bytes has to be shortened by hand first. */
    public function down(): void
    {
        $this->bodies(fn (Blueprint $table, string $column) => $table->text($column)->nullable()->change());
    }

    private function bodies(callable $define): void
    {
        $columns = array_values(array_filter(
            // The languages news_posts was created with, not config/locales.php's of the day.
            array_map(fn (string $locale) => "body_{$locale}", ['es', 'en', 'fr', 'ar', 'ru', 'uk']),
            fn (string $column) => Schema::hasColumn('news_posts', $column),
        ));
        if ($columns === []) {
            return;
        }

        Schema::table('news_posts', function (Blueprint $table) use ($columns, $define) {
            foreach ($columns as $column) {
                $define($table, $column);
            }
        });
    }
};
