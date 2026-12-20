<?php

namespace App\Http\Requests\API;

use Illuminate\Foundation\Http\FormRequest;

class CashflowRequest extends FormRequest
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
            'accountEntity' => ['nullable', 'integer'],
        ];
    }
}
