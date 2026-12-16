<?php

namespace App\Support\Account;

use App\Models\Enrollment;
use App\Models\Module;
use Illuminate\Support\Collection;

/**
 * What a student's enrollment rows open in one course, over rows already
 * loaded: the rule of User::hasAccessToModule() and User::hasFullAccessTo().
 * A whole-course row opens every included module; Financials, the extra, is in
 * no plan and opens only with its own purchase. Only active rows count: a
 * refund closes the access it opened (Order::markRefunded). The student's
 * dashboard and the admin's student file both read it, so they agree.
 */
final class CourseAccess
{
    /** @var Collection<int, int> the course's own modules, the extra left out */
    public readonly Collection $includedIds;

    /** @var Collection<int, int> every module the rows open, the extra included */
    public readonly Collection $ownedIds;

    /** Every included module can be watched, however it was bought. */
    public readonly bool $full;

    /** Financials, the extra, was bought. */
    public readonly bool $extra;

    /**
     * @param  Collection<int, Module>  $modules  the course's modules
     * @param  Collection<int, Enrollment>  $rows  the student's rows in that course
     * @param  bool  $closedToo  count the rows a refund closed as well: what
     *                           the student could watch before
     */
    public function __construct(Collection $modules, Collection $rows, bool $closedToo = false)
    {
        $active = $closedToo ? $rows : $rows->filter(fn (Enrollment $row) => $row->isActive());
        $financialsIds = $modules->filter(fn (Module $module) => $module->isFinancials())->pluck('id');

        $this->includedIds = $modules->reject(fn (Module $module) => $module->isFinancials())->pluck('id')->values();

        $bought = $active->pluck('module_id')->filter()->unique()->intersect($modules->pluck('id'));
        $wholeCourse = $active->contains(fn (Enrollment $row) => $row->module_id === null);

        $this->ownedIds = ($wholeCourse ? $this->includedIds->merge($bought) : $bought)->unique()->values();
        $this->full = $this->includedIds->isNotEmpty()
            && $this->ownedIds->intersect($this->includedIds)->count() >= $this->includedIds->count();
        $this->extra = $this->ownedIds->intersect($financialsIds)->isNotEmpty();
    }

    /** How many of the course's own modules can be watched. */
    public function ownedIncludedCount(): int
    {
        return $this->ownedIds->intersect($this->includedIds)->count();
    }
}
