<?php

namespace App\Http\Requests\Admin;

use App\Models\Coupon;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;

class StoreCouponRequest extends FormRequest
{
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
            'code' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:coupons,code'],
            'percent_off' => ['required', 'integer', 'between:1,100'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            // The last day the code is valid, as the form's date field writes it.
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** Checked free, and stored, as every code is (Coupon::normalizeCode). */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Coupon::normalizeCode($this->input('code'))]);
        }
    }

    /**
     * The coupon's fields, its last day read as that whole day in Madrid: a
     * code «valid until 31/12» is accepted until 23:59:59 there, not refused
     * from 01:00 on the 31st as a UTC midnight was.
     *
     * @return array<string, mixed>
     */
    public function coupon(): array
    {
        $data = $this->validated();
        if (($data['expires_at'] ?? null) !== null) {
            $data['expires_at'] = BusinessCalendar::endOfDay($data['expires_at']);
        }

        return $data;
    }
}
