<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rules the code already keeps, stated by the schema, so that a write that
 * forgets one is refused instead of stored:
 *
 * - a status-like column takes only the values the code writes (one CHECK
 *   each; a value only an earlier version wrote stays allowed, as its rows);
 * - a content block belongs to a module or to a lesson, exactly one;
 * - one order per Stripe checkout session;
 * - one final exam per course;
 * - every piece of news has its title in Spanish.
 *
 * The plain unique key of `enrollments` goes: the functional one (one access
 * per student, course and module, one full access per course) holds it, and
 * serves the foreign key on the student.
 *
 * The rows already stored are checked first, and nothing changes while one
 * breaks a rule: which one to correct is a person's decision, never one a
 * migration makes on its own. SQLite (the preview's database) cannot add a
 * CHECK to a table: there the code and its tests keep those rules.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> name => [table, column, values] */
    private const VALUES = [
        'reviews_status_check' => ['reviews', 'status', ['pending', 'approved', 'rejected']],
        'modules_kind_check' => ['modules', 'kind', ['phase', 'financials']],
        'quizzes_kind_check' => ['quizzes', 'kind', ['module', 'final']],
        'content_blocks_type_check' => ['content_blocks', 'type', ['text', 'legal', 'partner_slot', 'expert_tip', 'overview', 'section']],
        'course_documents_access_check' => ['course_documents', 'access', ['enrolled', 'full']],
        'partners_category_check' => ['partners', 'category', ['notario', 'asesor_fiscal', 'banco', 'arquitectura', 'aseguradora', 'constructora', 'abogado', 'marketing', 'inmobiliaria', 'otro']],
        'offers_stage_check' => ['offers', 'stage', ['after_purchase', 'milestone', 'course_end']],
        'user_offers_stage_check' => ['user_offers', 'stage', ['after_purchase', 'milestone', 'course_end']],
        // `refund` was planned when the ledger was made and is never written.
        'assistant_credit_ledger_reason_check' => ['assistant_credit_ledger', 'reason', ['monthly', 'spend', 'grant', 'refund']],
        'assistant_messages_role_check' => ['assistant_messages', 'role', ['user', 'assistant']],
        // `escalated` and `error` are routes of the assistant's first version.
        'assistant_traces_route_check' => ['assistant_traces', 'route', ['small', 'medium', 'large', 'cache', 'blocked', 'refused', 'unavailable', 'escalated', 'error']],
        'assistant_traces_status_check' => ['assistant_traces', 'status', ['ok', 'blocked', 'refusal', 'error']],
    ];

    private const ONE_OWNER = 'content_blocks_one_owner_check';

    private const ONE_FINAL = 'quizzes_one_final_per_course';

    private const PLAIN_ENROLLMENT_UNIQUE = 'enrollments_user_id_course_id_module_id_unique';

    public function up(): void
    {
        $this->refuseRowsThatBreakARule();

        if ($this->takesChecks()) {
            foreach (self::VALUES as $name => [$table, $column, $values]) {
                $this->addCheck($table, $name, $column." IN ('".implode("', '", $values)."')");
            }
            $this->addCheck('content_blocks', self::ONE_OWNER, '(module_id IS NULL) <> (lesson_id IS NULL)');
        }

        if (Schema::hasIndex('orders', 'orders_stripe_session_id_index')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropIndex('orders_stripe_session_id_index'));
        }
        if (! Schema::hasIndex('orders', 'orders_stripe_session_id_unique')) {
            Schema::table('orders', fn (Blueprint $table) => $table->unique('stripe_session_id'));
        }

        if (! Schema::hasIndex('quizzes', self::ONE_FINAL)) {
            DB::statement($this->isMysql()
                ? 'ALTER TABLE quizzes ADD UNIQUE INDEX '.self::ONE_FINAL." ((CASE WHEN kind = 'final' THEN course_id END))"
                : 'CREATE UNIQUE INDEX '.self::ONE_FINAL." ON quizzes (course_id) WHERE kind = 'final'");
        }

        Schema::table('news_posts', fn (Blueprint $table) => $table->string('title_es', 160)->nullable(false)->change());

        if (Schema::hasIndex('enrollments', self::PLAIN_ENROLLMENT_UNIQUE)) {
            Schema::table('enrollments', fn (Blueprint $table) => $table->dropUnique(self::PLAIN_ENROLLMENT_UNIQUE));
        }
    }

    public function down(): void
    {
        if (! Schema::hasIndex('enrollments', self::PLAIN_ENROLLMENT_UNIQUE)) {
            Schema::table('enrollments', fn (Blueprint $table) => $table->unique(['user_id', 'course_id', 'module_id']));
        }

        Schema::table('news_posts', fn (Blueprint $table) => $table->string('title_es', 160)->nullable()->change());

        if (Schema::hasIndex('quizzes', self::ONE_FINAL)) {
            DB::statement($this->isMysql()
                ? 'ALTER TABLE quizzes DROP INDEX '.self::ONE_FINAL
                : 'DROP INDEX '.self::ONE_FINAL);
        }

        if (Schema::hasIndex('orders', 'orders_stripe_session_id_unique')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropUnique('orders_stripe_session_id_unique'));
        }
        if (! Schema::hasIndex('orders', 'orders_stripe_session_id_index')) {
            Schema::table('orders', fn (Blueprint $table) => $table->index('stripe_session_id'));
        }

        if ($this->takesChecks()) {
            foreach ([...array_keys(self::VALUES), self::ONE_OWNER] as $name) {
                $table = $name === self::ONE_OWNER ? 'content_blocks' : self::VALUES[$name][0];
                if ($this->hasCheck($table, $name)) {
                    DB::statement($this->isMysql()
                        ? "ALTER TABLE {$table} DROP CHECK {$name}"
                        : "ALTER TABLE {$table} DROP CONSTRAINT {$name}");
                }
            }
        }
    }

    /** Every row that would break a rule, named before anything is changed. */
    private function refuseRowsThatBreakARule(): void
    {
        $problems = [];

        foreach (self::VALUES as [$table, $column, $values]) {
            $outside = DB::table($table)->whereNotNull($column)->whereNotIn($column, $values)->distinct()->pluck($column);
            if ($outside->isNotEmpty()) {
                $problems[] = "{$table}.{$column} holds ".$outside->map(fn ($value) => "«{$value}»")->implode(', ');
            }
        }

        $owners = DB::table('content_blocks')
            ->where(fn ($query) => $query->whereNull('module_id')->whereNull('lesson_id'))
            ->orWhere(fn ($query) => $query->whereNotNull('module_id')->whereNotNull('lesson_id'))
            ->pluck('id');
        if ($owners->isNotEmpty()) {
            $problems[] = 'content blocks with no owner or two: '.$owners->implode(', ');
        }

        $sessions = DB::table('orders')->whereNotNull('stripe_session_id')
            ->groupBy('stripe_session_id')->havingRaw('COUNT(*) > 1')->pluck('stripe_session_id');
        if ($sessions->isNotEmpty()) {
            $problems[] = 'Stripe sessions shared by several orders: '.$sessions->implode(', ');
        }

        $courses = DB::table('quizzes')->where('kind', 'final')
            ->groupBy('course_id')->havingRaw('COUNT(*) > 1')->pluck('course_id');
        if ($courses->isNotEmpty()) {
            $problems[] = 'courses with more than one final exam: '.$courses->implode(', ');
        }

        $news = DB::table('news_posts')->whereNull('title_es')->pluck('id');
        if ($news->isNotEmpty()) {
            $problems[] = 'news with no Spanish title: '.$news->implode(', ');
        }

        if ($problems !== []) {
            throw new RuntimeException(implode("\n", $problems)."\nCorrect them by hand, then run the migration again.");
        }
    }

    private function addCheck(string $table, string $name, string $condition): void
    {
        if (! $this->hasCheck($table, $name)) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
        }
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
