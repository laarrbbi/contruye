<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The newsletter's links had one token for confirming and for unsubscribing,
 * and every newsletter carries the unsubscribe link: whoever held one could
 * confirm the address again after its owner had left. Now `token` confirms
 * (and dies with an unsubscription) and `unsubscribe_token` only unsubscribes.
 *
 * Existing rows: the unsubscribe links already sent keep working (they carry
 * the old token, now the unsubscribe token); a confirmed address gets a new
 * confirmation token nobody holds, an unsubscribed one none, and a pending
 * one keeps the token of the confirmation e-mail it is waiting on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->string('unsubscribe_token', 64)->nullable()->unique()->after('token');
            $table->string('token', 64)->nullable()->change();
        });

        $this->splitTokens();

        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->string('unsubscribe_token', 64)->nullable(false)->change();
        });
    }

    /** Each row's two tokens, from the one it had (public for its test). */
    public function splitTokens(): void
    {
        DB::table('newsletter_subscribers')->eachById(function (object $row) {
            DB::table('newsletter_subscribers')->where('id', $row->id)->update(match ($row->status) {
                'pending' => ['unsubscribe_token' => Str::random(64)],
                'confirmed' => ['unsubscribe_token' => $row->token, 'token' => Str::random(64)],
                default => ['unsubscribe_token' => $row->token, 'token' => null],
            });
        });
    }

    public function down(): void
    {
        DB::table('newsletter_subscribers')->whereNull('token')->update(['token' => DB::raw('unsubscribe_token')]);

        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->string('token', 64)->nullable(false)->change();
            $table->dropUnique(['unsubscribe_token']);
            $table->dropColumn('unsubscribe_token');
        });
    }
};
