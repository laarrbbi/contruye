<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A module's and a lesson's place in the instructor's package, which nothing
 * in the admin can change: `modules.number` is the NN of curso's
 * modulos/NN_*.md (1–12 the phases, 13 Financials) and `lessons.number` the
 * «1.3» or «F.2» of the lesson's heading. Until now `order`, the position a
 * list is shown in, was also the identity every gate, script and seeder read,
 * so one drag in the admin moved paid material from one module's buyers to
 * another's. `order` stays the position, now unique in its course or module.
 * A module or lesson the admin made has no number.
 *
 * The installed course takes its numbers from its lessons' headings, which
 * stay with their rows whatever was done to `order`. Only the package's
 * course is numbered (by its address; by its headings alone if the address
 * was changed): a course the admin built is not the package's.
 */
return new class extends Migration
{
    private const FINANCIALS = 13;

    /** CourseSource::COURSE_SLUG, as it stands today. */
    private const SLUG = 'promocion-inmobiliaria-espana';

    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table) {
            $table->unsignedTinyInteger('number')->nullable()->after('order');
        });
        Schema::table('lessons', function (Blueprint $table) {
            $table->string('number', 8)->nullable()->after('order');
        });

        $this->backfill();

        // The unique indexes first: each also serves its table's foreign key,
        // which the plain index did until now.
        Schema::table('modules', function (Blueprint $table) {
            $table->unique(['course_id', 'order']);
            $table->unique(['course_id', 'number']);
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'order']);
        });
        Schema::table('lessons', function (Blueprint $table) {
            $table->unique(['module_id', 'order']);
            $table->unique(['module_id', 'number']);
        });
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropIndex(['module_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->index(['module_id', 'order']);
        });
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropUnique(['module_id', 'number']);
            $table->dropUnique(['module_id', 'order']);
            $table->dropColumn('number');
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->index(['course_id', 'order']);
        });
        Schema::table('modules', function (Blueprint $table) {
            $table->dropUnique(['course_id', 'number']);
            $table->dropUnique(['course_id', 'order']);
            $table->dropColumn('number');
        });
    }

    /**
     * The numbers of the installed course, and one position per row. Public
     * for PackageStructureTest, which runs it on a course shown in another
     * order than the package's.
     */
    public function backfill(): void
    {
        $package = DB::table('courses')->where('slug', self::SLUG)->value('id');
        $modules = DB::table('modules')
            ->when($package !== null, fn ($query) => $query->where('course_id', $package))
            ->orderBy('course_id')->orderBy('order')->orderBy('id')
            ->get(['id', 'course_id', 'kind']);
        foreach ($modules as $module) {
            $this->number($module);
        }

        $this->renumberRepeatedOrders('modules', 'course_id');
        $this->renumberRepeatedOrders('lessons', 'module_id');
    }

    /**
     * A module is the package's Module N when its lessons are headed
     * «Lección N.x» (F.x for Financials; a phase is 1 to 12); its lessons take
     * their own numbers. One whose lessons say nothing, or disagree, stays
     * without a number, and so does a second module claiming a number
     * already given.
     */
    private function number(object $module): void
    {
        $numbered = [];
        foreach (DB::table('lessons')->where('module_id', $module->id)->orderBy('order')->orderBy('id')->get(['id', 'title_es']) as $lesson) {
            if (preg_match('/^Lección\s+(\d+|F)\.(\d+)\b/u', (string) $lesson->title_es, $m) === 1) {
                $numbered[$lesson->id] = [$m[1], "{$m[1]}.{$m[2]}"];
            }
        }

        $prefixes = array_values(array_unique(array_column($numbered, 0)));
        if (count($prefixes) !== 1) {
            return;
        }

        $number = $prefixes[0] === 'F' ? self::FINANCIALS : (int) $prefixes[0];
        $fits = $module->kind === 'financials' ? $prefixes[0] === 'F' : $number >= 1 && $number < self::FINANCIALS;
        if (! $fits || DB::table('modules')->where('course_id', $module->course_id)->where('number', $number)->exists()) {
            return;
        }

        DB::table('modules')->where('id', $module->id)->update(['number' => $number]);

        $given = [];
        foreach ($numbered as $id => [, $lessonNumber]) {
            if (! isset($given[$lessonNumber])) {
                DB::table('lessons')->where('id', $id)->update(['number' => $lessonNumber]);
                $given[$lessonNumber] = true;
            }
        }
    }

    /**
     * Two rows of one course (or module) at the same position: the list is
     * numbered again in the order it was shown (position, then age).
     */
    private function renumberRepeatedOrders(string $table, string $parent): void
    {
        $parents = DB::table($table)->select($parent)->groupBy($parent, 'order')->havingRaw('COUNT(*) > 1')->distinct()->pluck($parent);

        foreach ($parents as $id) {
            $rows = DB::table($table)->where($parent, $id)->orderBy('order')->orderBy('id')->pluck('id');
            foreach ($rows as $i => $row) {
                DB::table($table)->where('id', $row)->update(['order' => $i + 1]);
            }
        }
    }
};
