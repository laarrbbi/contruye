<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCourseAccess;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Support\Course\LessonResources;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The company directory, for students.
 *
 * A module's companies are those of the categories its lessons send the
 * promoter to (config/directory.php), and they follow the module's gate:
 * contact details are part of what a module sells. The Partners page lists
 * the companies of every module the student owns, with the others named and
 * locked. Only companies the admin left visible are listed.
 */
class CompanyDirectoryController extends Controller
{
    use AuthorizesCourseAccess;

    private const PER_PAGE = 24;

    /** GET /courses/{course}/modules/{module}/companies */
    public function module(Request $request, Course $course, Module $module): JsonResponse
    {
        abort_unless($module->course_id === $course->id && $module->kind === 'phase' && $module->number !== null, 404);
        $this->authorizeModuleAccess($request->user(), $module);

        // The kinds of company a phase calls on, by its number in the package.
        return $this->listing($request, Company::categoriesForPhase($module->number));
    }

    /**
     * GET /courses/{course}/lessons/{lesson}/companies — the kinds of company
     * a lesson calls on (config/lesson_resources.php), under its text, behind
     * its module's gate.
     */
    public function lesson(Request $request, Course $course, Lesson $lesson): JsonResponse
    {
        $module = $lesson->module;
        abort_unless($module !== null && $module->course_id === $course->id, 404);
        $this->authorizeModuleAccess($request->user(), $module);

        $categories = LessonResources::entry($lesson)['companies'];
        abort_if($categories === [], 404);

        return $this->listing($request, $categories);
    }

    /** GET /courses/{course}/companies — the Partners page */
    public function index(Request $request, Course $course): JsonResponse
    {
        $user = $request->user();
        $this->authorizeCourseAccess($user, $course);

        $accessible = $user->isAdmin() ? $course->modules()->pluck('id') : $user->accessibleModuleIds($course);
        $phases = $course->modules()->where('kind', 'phase')->whereNotNull('number')->orderBy('order')->get()
            ->map(fn (Module $module) => [
                'module_id' => $module->id,
                'phase' => $module->number,
                'title' => $module->localizedTitle(),
                'is_locked' => ! $accessible->contains($module->id),
            ]);

        $open = $phases->where('is_locked', false);
        $chosen = $request->integer('module');
        if ($chosen) {
            $open = $open->where('module_id', $chosen);
        }
        $categories = $open->flatMap(fn (array $phase) => Company::categoriesForPhase($phase['phase']))->unique()->values()->all();

        return $this->listing($request, $categories, ['phases' => $phases->values()]);
    }

    /**
     * One page of companies. What a route adds about the listing itself (the
     * Partners page's phases) goes under `meta`, beside the page and the
     * categories: `data` is the companies and nothing else.
     *
     * @param  list<string>  $categories
     * @param  array<string, mixed>  $meta
     */
    private function listing(Request $request, array $categories, array $meta = []): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:40'],
            'province' => ['nullable', 'integer'],
        ]);
        // Never more than a page of contacts at a time: the directory's size is its maximum.
        $perPage = $this->perPage($request, self::PER_PAGE, self::PER_PAGE);
        $base = fn (): Builder => Company::query()->visible()->whereIn('category', $categories)
            ->when($request->filled('province'), fn (Builder $q) => $q->where('province_id', $request->integer('province')))
            ->search($request->input('q'));

        // How many in each category, for the filter: before the category itself is applied.
        $counts = $base()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');
        $category = $request->input('category');
        $category = $category !== null && in_array($category, $categories, true) ? $category : null;
        $query = $base()->when($category !== null, fn (Builder $q) => $q->where('category', $category))
            ->with('province:id,code,name_es,name_en,name_fr,name_ar,name_ru,name_uk')
            // Larger firms first: a promoter's first calls, then the alphabet,
            // then the id, so two of one name and size keep one order from page
            // to page. MySQL puts an unknown size (NULL) last in a descending
            // sort, and companies_listing_order_index holds exactly this order
            // (InnoDB ends every index with the primary key).
            ->orderByDesc('employees')->orderBy('name')->orderBy('id');
        // The counts already give the total: no second count over the table.
        $total = (int) ($category !== null ? ($counts[$category] ?? 0) : $counts->sum());
        $page = $query->paginate($perPage, total: $total);

        return response()->json([
            'data' => collect($page->items())->map(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'category' => $company->category,
                'legal_form' => $company->legal_form,
                'address' => $company->address,
                'postal_code' => $company->postal_code,
                'city' => $company->city,
                'province' => $company->province?->localizedName(),
                'phone' => $company->phone,
                'email' => $company->email,
                'website' => $company->website,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'categories' => collect($categories)->map(fn (string $key) => ['key' => $key, 'count' => (int) ($counts[$key] ?? 0)])->values(),
                ...$meta,
            ],
        ]);
    }
}
