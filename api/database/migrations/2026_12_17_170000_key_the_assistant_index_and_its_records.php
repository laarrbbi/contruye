<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nicolás's tables, made to hold what the code keeps:
 *
 * - The search index (`assistant_postings`) gets the key it never had, one
 *   row per language, word and piece of the course (managed MySQL often
 *   refuses a table without one), and its words compare byte for byte, as
 *   the index writes them: a looser collation took two words of one piece
 *   («платеж», «платёж») for one, and found pieces the search on SQLite did
 *   not. What a reader takes for one letter (Russian «ё» and «е», Ukrainian
 *   «ґ» and «г», French «œ» and «oe», Arabic-Indic digits, vowel signs) the
 *   Tokenizer folds itself, the same on every database.
 * - A trace keeps its answer's message only while the message exists (a
 *   conversation deleted takes its messages), never an id of nothing.
 * - A question's trace is written before the first call to a model, as
 *   «pending» until the question ends.
 * - The credits ledger is not deleted with its student, as the orders are
 *   not: it says what was granted and spent, and an account's erasure has to
 *   decide what to do with it. «refund», a reason no code writes (an answer
 *   that failed is never charged), is no longer allowed.
 *
 * The rows are checked first, and nothing changes while one breaks a rule. A
 * word held twice for one piece (the index writes each once) would stop the
 * key: the index is the course's, rebuilt by `assistant:index` at every
 * deploy right after the migrations, so it is emptied then and rebuilt.
 * SQLite (the preview's database) compares bytes already, and takes no CHECK.
 */
return new class extends Migration
{
    private const KEY = ['locale', 'term', 'chunk_id'];

    /** The values the checks of 2026_12_17_120000 allow, before this one. */
    private const ROUTES = ['small', 'medium', 'large', 'cache', 'blocked', 'refused', 'unavailable', 'escalated', 'error'];

    private const STATUSES = ['ok', 'blocked', 'refusal', 'error'];

    private const REASONS = ['monthly', 'spend', 'grant'];

    public function up(): void
    {
        $refunds = DB::table('assistant_credit_ledger')->where('reason', 'refund')->pluck('id');
        if ($refunds->isNotEmpty()) {
            throw new RuntimeException('Credit ledger lines with the reason «refund», which no code writes: '.$refunds->implode(', ')
                ."\nCorrect them by hand, then run the migration again.");
        }

        if ($this->isMysql()) {
            DB::statement('ALTER TABLE assistant_postings MODIFY term VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        }
        if (DB::table('assistant_postings')->select(self::KEY)->groupBy(self::KEY)->havingRaw('COUNT(*) > 1')->exists()) {
            DB::table('assistant_postings')->delete();
        }
        Schema::table('assistant_postings', function (Blueprint $table) {
            $table->dropIndex(['locale', 'term']);
            $table->primary(self::KEY);
        });

        DB::table('assistant_traces')->whereNotNull('message_id')
            ->whereNotIn('message_id', DB::table('assistant_messages')->select('id'))
            ->update(['message_id' => null]);
        Schema::table('assistant_traces', fn (Blueprint $table) => $table->foreign('message_id')->references('id')->on('assistant_messages')->nullOnDelete());

        Schema::table('assistant_credit_ledger', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        if ($this->takesChecks()) {
            $this->replaceCheck('assistant_traces', 'assistant_traces_route_check', 'route', [...self::ROUTES, 'pending']);
            $this->replaceCheck('assistant_traces', 'assistant_traces_status_check', 'status', [...self::STATUSES, 'pending']);
            $this->replaceCheck('assistant_credit_ledger', 'assistant_credit_ledger_reason_check', 'reason', self::REASONS);
        }
    }

    public function down(): void
    {
        // A question still pending never ended: for the version without «pending», it failed.
        DB::table('assistant_traces')->where('status', 'pending')->update(['status' => 'error']);
        DB::table('assistant_traces')->where('route', 'pending')->update(['route' => 'error']);
        if ($this->takesChecks()) {
            $this->replaceCheck('assistant_traces', 'assistant_traces_route_check', 'route', self::ROUTES);
            $this->replaceCheck('assistant_traces', 'assistant_traces_status_check', 'status', self::STATUSES);
            $this->replaceCheck('assistant_credit_ledger', 'assistant_credit_ledger_reason_check', 'reason', [...self::REASONS, 'refund']);
        }

        Schema::table('assistant_credit_ledger', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('assistant_traces', fn (Blueprint $table) => $table->dropForeign(['message_id']));

        Schema::table('assistant_postings', function (Blueprint $table) {
            $table->dropPrimary();
            $table->index(['locale', 'term']);
        });
        if ($this->isMysql()) {
            DB::statement('ALTER TABLE assistant_postings MODIFY term VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
        }
    }

    /** @param list<string> $values */
    private function replaceCheck(string $table, string $name, string $column, array $values): void
    {
        if ($this->hasCheck($table, $name)) {
            DB::statement($this->isMysql() ? "ALTER TABLE {$table} DROP CHECK {$name}" : "ALTER TABLE {$table} DROP CONSTRAINT {$name}");
        }
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$column} IN ('".implode("', '", $values)."'))");
    }

    private function hasCheck(string $table, string $name): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('table_name', $table)
            ->where('constraint_name', $name)
            ->where('constraint_type', 'CHECK')
            ->where($this->isMysql() ? 'constraint_schema' : 'table_catalog', DB::getDatabaseName())
            ->exists();
    }

    private function takesChecks(): bool
    {
        return $this->isMysql() || DB::getDriverName() === 'pgsql';
    }

    private function isMysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }
};
