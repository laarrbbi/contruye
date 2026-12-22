<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The company directory, for the admin: find companies, and choose which ones
 * students see — one by one, or every company a filter finds.
 */
class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request);
        // By name; two companies of one name keep one order from page to page.
        $page = (clone $query)->with('province:id,code,name_es')->orderBy('name')->orderBy('id')
            ->paginate($this->perPage($request, 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'category' => $company->category,
                'activity_code' => $company->activity_code,
                'city' => $company->city,
                'province' => $company->province?->name_es,
                'phone' => $company->phone,
                'website' => $company->website,
                'email' => $company->email,
                'tax_id' => $company->tax_id,
                'employees' => $company->employees,
                'source' => $company->source,
                'is_visible' => $company->is_visible,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'visible' => (clone $query)->where('is_visible', true)->count(),
                'categories' => array_keys(config('directory.categories')),
            ],
        ]);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $validated = $request->validate(['is_visible' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $company, $validated): void {
            $company->update($validated);
            AuditLog::record($request->user(), $company->is_visible ? 'company.shown' : 'company.hidden', $company);
        });

        return response()->json(['data' => ['id' => $company->id, 'is_visible' => $company->is_visible]]);
    }

    /**
     * POST /admin/companies/visibility — show or hide every company the filter
     * finds. `expected` is how many the admin saw it find and confirmed: a list
     * not yet refreshed after a filter changed asked about «230 companies» while
     * the request carried the new filter, and hid the whole directory.
     */
    public function bulk(Request $request): JsonResponse
    {
        $request->validate([
            'is_visible' => ['required', 'boolean'],
            'expected' => ['required', 'integer', 'min:0'],
        ]);
        $visible = $request->boolean('is_visible');
        $query = $this->filtered($request);
        if ((clone $query)->count() !== $request->integer('expected')) {
            return response()->json([
                'message' => __('The list changed before this was applied. Check what the filter finds now and try again.'),
            ], 409);
        }
        $count = DB::transaction(function () use ($request, $query, $visible): int {
            $count = $query->where('is_visible', '!=', $visible)->update(['is_visible' => $visible, 'updated_at' => now()]);
            AuditLog::record($request->user(), $visible ? 'companies.shown' : 'companies.hidden', null, [
                'count' => $count,
                'filters' => $request->only(['q', 'category', 'province', 'visible']),
            ]);

            return $count;
        });
        Company::forgetCounts();

        return response()->json(['data' => ['updated' => $count]]);
    }

    private function filtered(Request $request): Builder
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(config('directory.categories')))],
            'province' => ['nullable', 'integer'],
            'visible' => ['nullable', 'boolean'],
        ]);

        return Company::query()
            ->search($request->input('q'))
            ->when($request->filled('category'), fn (Builder $q) => $q->where('category', $request->input('category')))
            ->when($request->filled('province'), fn (Builder $q) => $q->where('province_id', $request->integer('province')))
            // A JSON 1 or true is «visible» as much as the query string's '1'.
            ->when($request->filled('visible'), fn (Builder $q) => $q->where('is_visible', $request->boolean('visible')));
    }
}
