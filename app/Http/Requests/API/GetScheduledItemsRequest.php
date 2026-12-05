<?php

namespace App\Http\Requests\API;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetScheduledItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type'              => ['nullable', 'string'],
            'category_required' => ['nullable', 'boolean'],
            'categories'        => ['nullable', 'array'],
            'categories.*'      => ['integer'],
            'accountSelection'  => ['nullable', 'string', Rule::in(['any', 'selected', 'none'])],
            'accountEntity'     => ['nullable', 'integer', 'required_if:accountSelection,selected'],
            'includeBudgets'    => ['nullable', 'boolean'],
            'includeItemDetails' => ['nullable', 'boolean'],
        ];
    }
}
