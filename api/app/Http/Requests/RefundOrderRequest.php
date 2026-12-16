<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RefundOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already behind the auth + admin middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // How the money went back: the order's internal note.
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
