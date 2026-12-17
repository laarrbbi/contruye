<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\TranslatedFields;
use Illuminate\Foundation\Http\FormRequest;

class StoreCourseRequest extends FormRequest
{
    use TranslatedFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->translated('title', ['required', 'string', 'max:255'], ['nullable', 'string', 'max:255'], $this->fromPackage()),
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', 'unique:courses,slug'],
            ...$this->translated('description', ['nullable', 'string'], ['nullable', 'string'], $this->fromPackage()),
            'price_eur' => ['required', 'integer', 'min:0'],
            'module_discount_tiers' => ['sometimes', 'nullable', 'array', 'max:8'],
            'module_discount_tiers.*.min_modules' => ['required', 'integer', 'min:2', 'distinct'],
            'module_discount_tiers.*.percent_off' => ['required', 'integer', 'between:1,99'],
            'status' => ['sometimes', 'required', 'in:draft,published'],
            'cover_image' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /** A new course is the admin's: none of its texts comes from the package. */
    protected function fromPackage(): bool
    {
        return false;
    }
}
