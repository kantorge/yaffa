<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class InflationRateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'year' => [
                'required',
                'integer',
                'min:1900',
                // Only recorded data: assumptions about the future belong to budgets and schedules
                'max:' . now()->year,
                Rule::unique('inflation_rates')
                    ->where('user_id', $this->user()->id)
                    ->ignore($this->route('inflationRate')),
            ],
            'rate' => [
                'required',
                'numeric',
                'decimal:0,2',
                // At -100% every earlier amount would become zero
                'gt:-100',
                // Fits DECIMAL(6,2), and keeps the compounded factors of every allowed year finite
                'max:1000',
            ],
        ];
    }
}
