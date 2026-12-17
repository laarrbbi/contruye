<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Validation\Rule;

class UpdateCourseRequest extends StoreCourseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $course = $this->route('course');

        $rules['slug'] = [
            'nullable',
            'string',
            'max:255',
            'alpha_dash',
            Rule::unique('courses', 'slug')->ignore($course),
            // The package's course keeps its address: the seeders find it by
            // it, and the sales page, the SEO pages and the template settings
            // name it. A copy would be installed beside it otherwise.
            function (string $attribute, mixed $value, Closure $fail) use ($course) {
                if ($value !== $course->slug && $course->isFromPackage()) {
                    $fail(__('This course\'s address is fixed: the sales page and the instructor\'s package use it.'));
                }
            },
        ];

        return $rules;
    }

    protected function fromPackage(): bool
    {
        return $this->route('course')->isFromPackage();
    }
}
