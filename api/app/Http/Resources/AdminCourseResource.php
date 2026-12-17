<?php

namespace App\Http\Resources;

use App\Support\Course\CourseTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin representation of a course: raw fields in every language.
 *
 * Counts appear when loaded with withCount()/loadCount(); nested modules
 * appear on the detail endpoint.
 */
class AdminCourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fromPackage = $this->isFromPackage();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            ...$this->resource->only(array_merge(...array_map(
                fn (string $locale) => ["title_{$locale}", "description_{$locale}"],
                config('locales.supported'),
            ))),
            // The languages whose texts come from the translation files (read here, corrected there).
            'locales_from_files' => $fromPackage ? CourseTranslation::available() : [],
            'price_eur' => $this->price_eur,
            'status' => $this->status,
            // Installed from the instructor's package: its modules, lessons, their order
            // and its slug are the package's, not the admin's to change.
            'from_package' => $fromPackage,
            'cover_image' => $this->cover_image,
            'modules_count' => $this->whenCounted('modules'),
            'lessons_count' => $this->whenCounted('lessons'),
            'enrollments_count' => $this->whenCounted('enrollments'),
            'modules' => AdminModuleResource::collection($this->whenLoaded('modules')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
