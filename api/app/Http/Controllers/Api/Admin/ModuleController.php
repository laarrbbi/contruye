<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModuleRequest;
use App\Http\Requests\Admin\ReorderModulesRequest;
use App\Http\Resources\AdminModuleResource;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A course's modules. Those of the instructor's package (a `number`) are the
 * package's: the admin edits their titles and prices, never their place, and
 * cannot delete them or add one beside them. A new module comes with a new
 * package (CurriculumV2Seeder). Gates, scripts and templates find a package
 * module by its number, so even a moved one would keep its material.
 */
class ModuleController extends Controller
{
    public function store(ModuleRequest $request, Course $course): JsonResponse
    {
        $module = DB::transaction(function () use ($request, $course) {
            // The course row is the lock: two admins adding at once get two places.
            Course::query()->whereKey($course->id)->lockForUpdate()->first();

            if ($course->isFromPackage()) {
                return null;
            }

            $module = $course->modules()->create([
                ...$request->validated(),
                'order' => ((int) $course->modules()->max('order')) + 1,
            ]);
            AuditLog::record($request->user(), 'module.created', $module, ['title' => $module->title_es]);

            return $module;
        });

        if ($module === null) {
            return response()->json([
                'message' => __('This course\'s modules come from the instructor\'s package: a new module comes with a new package.'),
            ], 409);
        }

        return AdminModuleResource::make($module)
            ->response()
            ->setStatusCode(201);
    }

    public function update(ModuleRequest $request, Module $module): AdminModuleResource
    {
        DB::transaction(function () use ($request, $module): void {
            // Per-module prices feed every à-la-carte quote.
            $before = $module->only(['title_es', 'price_eur']);
            $module->update($request->validated());
            AuditLog::record($request->user(), 'module.updated', $module, [
                'before' => $before,
                'after' => $module->only(array_keys($before)),
            ]);
        });

        return AdminModuleResource::make($module);
    }

    public function destroy(Request $request, Module $module): Response|JsonResponse
    {
        if ($module->isFromPackage()) {
            return response()->json([
                'message' => __('This module comes from the instructor\'s package and cannot be deleted.'),
            ], 409);
        }

        // Deleting a module takes its lessons, quiz, checklist and every
        // student's progress, attempts, ticks and tasks with it, and an issued
        // invoice could no longer describe what was sold: a module someone
        // bought (on its own, or with the whole course) or worked in stays.
        if (self::hasSalesOrWork($module)) {
            return response()->json([
                'message' => __('This module has been sold or has students\' work in it: it cannot be deleted.'),
            ], 409);
        }

        DB::transaction(function () use ($request, $module): void {
            AuditLog::record($request->user(), 'module.deleted', $module, ['title' => $module->title_es]);
            $module->delete();
        });

        return response()->noContent();
    }

    public function reorder(ReorderModulesRequest $request, Course $course): AnonymousResourceCollection|JsonResponse
    {
        if ($course->isFromPackage()) {
            return response()->json([
                'message' => __('The order of this course\'s modules is the instructor\'s package\'s.'),
            ], 409);
        }

        $ids = array_map('intval', $request->validated('module_ids'));
        $before = $course->modules()->pluck('id')->all();

        DB::transaction(function () use ($request, $course, $before, $ids): void {
            Course::query()->whereKey($course->id)->lockForUpdate()->first();
            self::renumber($course->modules()->getQuery(), $ids);
            AuditLog::record($request->user(), 'modules.reordered', $course, ['before' => $before, 'after' => $ids]);
        });

        return AdminModuleResource::collection($course->modules()->get());
    }

    /**
     * Rows given positions 1, 2… in the order of $ids. A position is unique,
     * so every row first steps past the highest one, then into its place.
     *
     * @param  Builder<Model>  $rows
     * @param  list<int>  $ids
     */
    public static function renumber($rows, array $ids): void
    {
        $top = (int) (clone $rows)->max('order') + 1;
        foreach ($ids as $index => $id) {
            (clone $rows)->whereKey($id)->update(['order' => $top + $index]);
        }
        foreach ($ids as $index => $id) {
            (clone $rows)->whereKey($id)->update(['order' => $index + 1]);
        }
    }

    /**
     * Someone bought the module (its own order line, whatever became of the
     * order: the line keeps it; or an order for the whole course, which has
     * no lines and is a sale unless it failed) or learned in it.
     */
    private static function hasSalesOrWork(Module $module): bool
    {
        $lessons = DB::table('lessons')->where('module_id', $module->id)->select('id');
        $quizzes = DB::table('quizzes')->where('module_id', $module->id)->select('id');
        $items = DB::table('checklist_items')->where('module_id', $module->id)->select('id');

        return DB::table('order_modules')->where('module_id', $module->id)->exists()
            || DB::table('orders')->where('course_id', $module->course_id)->where('scope', 'full')->where('status', '!=', 'failed')->exists()
            || DB::table('enrollments')->where('module_id', $module->id)->exists()
            || DB::table('lesson_progress')->whereIn('lesson_id', $lessons)->exists()
            || DB::table('quiz_attempts')->whereIn('quiz_id', $quizzes)->exists()
            || DB::table('checklist_item_user')->whereIn('checklist_item_id', $items)->exists()
            || DB::table('custom_tasks')->where('module_id', $module->id)->exists();
    }
}
