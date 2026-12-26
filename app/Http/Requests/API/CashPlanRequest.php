<?php

namespace App\Http\Requests\API;

use App\Services\CashBandService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'bias' => ['nullable', Rule::in(CashBandService::BIASES)],
        ];
    }
}
