<?php

namespace App\Http\Requests\API;

use Illuminate\Foundation\Http\FormRequest;

class CashPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'months' => ['nullable', 'integer', 'min:1', 'max:24'],
        ];
    }
}
