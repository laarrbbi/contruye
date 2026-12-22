<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LessonRequest;
use App\Http\Requests\Admin\ReorderLessonsRequest;
use App\Http\Resources\AdminLessonResource;
use App\Models\AuditLog;
use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * A module's lessons. In a module of the instructor's package the lessons are
 * the package's (each has its «1.3»): the admin sets their videos, attachments
 * and free preview, edits their texts, and never moves, deletes or adds one.
 * A correction goes inside an existing lesson, a new lesson comes with a new
 * package.
 */
class LessonController extends Controller
{
    public function store(LessonRequest $request, Module $module): JsonResponse
    {
        if ($module->isFromPackage()) {
            return response()->json([
                'message' => __('This module\'s lessons come from the instructor\'s package: a new lesson comes with a new package.'),
            ], 409);
        }

        $lesson = DB::transaction(function () use ($request, $module) {
            // The module row is the lock: two lessons added at once get two places.
            Module::query()->whereKey($module->id)->lockForUpdate()->first();

            $lesson = $module->lessons()->create([
                ...$request->validated(),
                'order' => ((int) $module->lessons()->max('order')) + 1,
            ])->refresh(); // pick up DB defaults (duration_seconds, is_free_preview)
            AuditLog::record($request->user(), 'lesson.created', $lesson, ['title' => $lesson->title_es, 'module_id' => $module->id]);

            return $lesson;
        });

        return AdminLessonResource::make($lesson)
            ->response()
            ->setStatusCode(201);
    }

    public function update(LessonRequest $request, Lesson $lesson): AdminLessonResource
    {
        DB::transaction(function () use ($request, $lesson): void {
            // Which lessons are open to everyone is worth attributing: one flag publishes a paid lesson.
            $before = $lesson->only(['title_es', 'is_free_preview']);
            $lesson->update($request->validated());

            if ($lesson->wasChanged(array_keys($before))) {
                AuditLog::record($request->user(), 'lesson.updated', $lesson, [
                    'before' => $before,
                    'after' => $lesson->only(array_keys($before)),
                ]);
            }
        });

        return AdminLessonResource::make($lesson);
    }

    public function destroy(Request $request, Lesson $lesson): Response|JsonResponse
    {
        if ($lesson->isFromPackage()) {
            return response()->json([
                'message' => __('This lesson comes from the instructor\'s package and cannot be deleted.'),
            ], 409);
        }

        // Its progress would go with it, and the module's completion with it.
        if (DB::table('lesson_progress')->where('lesson_id', $lesson->id)->exists()) {
            return response()->json([
                'message' => __('Students have worked in this lesson: it cannot be deleted.'),
            ], 409);
        }

        DB::transaction(function () use ($request, $lesson): void {
            AuditLog::record($request->user(), 'lesson.deleted', $lesson, [
                'title' => $lesson->title_es,
                'module_id' => $lesson->module_id,
            ]);
            $lesson->delete();
        });

        return response()->noContent();
    }

    public function reorder(ReorderLessonsRequest $request, Module $module): AnonymousResourceCollection|JsonResponse
    {
        if ($module->isFromPackage()) {
            return response()->json([
                'message' => __('The order of this module\'s lessons is the instructor\'s package\'s.'),
            ], 409);
        }

        $ids = array_map('intval', $request->validated('lesson_ids'));
        $before = $module->lessons()->pluck('id')->all();

        DB::transaction(function () use ($request, $module, $before, $ids): void {
            Module::query()->whereKey($module->id)->lockForUpdate()->first();
            ModuleController::renumber($module->lessons()->getQuery(), $ids);
            AuditLog::record($request->user(), 'lessons.reordered', $module, ['before' => $before, 'after' => $ids]);
        });

        return AdminLessonResource::collection($module->lessons()->get());
    }
}
