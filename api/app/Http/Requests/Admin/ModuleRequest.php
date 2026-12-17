<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\TranslatedFields;
use App\Models\Module;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by module create and update — a module is its title in each
 * language and its price; ordering is managed by the API.
 */
class ModuleRequest extends FormRequest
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
        $module = $this->route('module');

        return [
            ...$this->translated('title', ['required', 'string', 'max:255'], ['nullable', 'string', 'max:255'], $module instanceof Module && $module->isFromPackage()),
            'price_eur' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}
