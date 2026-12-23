<?php

namespace App\Http\Requests\API;

use Illuminate\Foundation\Http\FormRequest;

class CashBandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Both values or neither: sending both as null clears the band.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'min' => ['present', 'nullable', 'numeric', 'min:0', 'max:999999999999999999999', 'decimal:0,10', 'required_with:max', 'lte:max'],
            'max' => ['present', 'nullable', 'numeric', 'min:0', 'max:999999999999999999999', 'decimal:0,10', 'required_with:min'],
        ];
    }
}
