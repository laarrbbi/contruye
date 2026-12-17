<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LessonProgress;
use App\Models\User;
use App\Support\Account\CourseAccess;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // A search is a line of text: an array in the query string was a 500.
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        $students = User::query()
            ->where('role', 'student')
            // «0» is a search too (a phone number has them): never read as no search.
            ->when($search !== null, function ($query) use ($search) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', Like::contains($search))
                    ->orWhere('email', 'like', Like::contains($search))
                    ->orWhere('phone', 'like', Like::contains($search)));
            })
            ->withCount('enrollments')
            // Newest first; two who signed up in the same second keep one order from page to page.
            ->latest()->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => $students->getCollection()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale,
                'enrollments_count' => $user->enrollments_count,
                'created_at' => $user->created_at?->toISOString(),
            ]),
            'meta' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'per_page' => $students->perPage(),
                'total' => $students->total(),
            ],
        ]);
    }

    public function show(User $user): JsonResponse
    {
        abort_unless($user->role === 'student', 404);

        $user->load(['enrollments.course.modules.lessons', 'orders.course']);

        $completedLessonIds = LessonProgress::query()
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->pluck('lesson_id')
            ->flip();

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'locale' => $user->locale,
            'created_at' => $user->created_at?->toISOString(),
            // One row per course, measured as the student's own dashboard
            // measures it (CourseAccess): the course's own modules, Financials
            // apart as the extra, and only the access still open. Per-module
            // buyers used to get one row per module, each reading "0 / 34
            // lecciones" against the whole course.
            'enrollments' => $user->enrollments->groupBy('course_id')->map(function ($rows) use ($completedLessonIds) {
                $first = $rows->sortBy('created_at')->first();
                $course = $first->course;
                $access = new CourseAccess($course->modules, $rows);
                $active = $rows->filter(fn ($row) => $row->isActive());

                // Progress over what can be watched; once a refund has closed
                // every access, over what could be watched before.
                $measured = $active->isEmpty() ? new CourseAccess($course->modules, $rows, closedToo: true) : $access;
                $lessons = $course->modules->whereIn('id', $measured->ownedIds)->flatMap->lessons;
                $done = $lessons->filter(fn ($lesson) => isset($completedLessonIds[$lesson->id]))->count();

                return [
                    'id' => $first->id,
                    'course' => [
                        'id' => $course->id,
                        'slug' => $course->slug,
                        'title' => $course->localizedTitle(),
                    ],
                    'full_access' => $access->full,
                    'owned_modules_count' => $access->ownedIncludedCount(),
                    'total_modules_count' => $access->includedIds->count(),
                    'extra' => $access->extra,
                    // Null when an open access never ends; otherwise its latest end.
                    'expires_at' => $active->contains(fn ($row) => $row->expires_at === null)
                        ? null
                        : $active->max('expires_at')?->toISOString(),
                    // When the last access closed (a refund), if none is open.
                    'closed_at' => $active->isEmpty() ? $rows->max('expires_at')?->toISOString() : null,
                    'progress_percent' => $lessons->count() > 0 ? (int) round($done / $lessons->count() * 100) : 0,
                    'completed_lessons' => $done,
                    'total_lessons' => $lessons->count(),
                    'created_at' => $first->created_at?->toISOString(),
                ];
            })->values(),
            'orders' => $user->orders->map(fn ($order) => [
                'id' => $order->id,
                'course_title' => $order->course?->localizedTitle(),
                'amount' => $order->amount,
                'currency' => $order->currency,
                'method' => $order->method,
                'status' => $order->status,
                'created_at' => $order->created_at?->toISOString(),
            ])->values(),
        ]]);
    }
}
