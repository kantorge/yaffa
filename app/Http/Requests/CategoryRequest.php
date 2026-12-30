<?php

namespace App\Http\Requests;

use App\Enums\CategoryTagRequirement;
use App\Models\Category;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'min:' . self::DEFAULT_STRING_MIN_LENGTH,
                'max:' . self::DEFAULT_STRING_MAX_LENGTH,
                Rule::unique('categories')->where(function ($query) {
                    $query->where('user_id', $this->user()->id);

                    // If it's a parent category
                    if (empty($this->parent_id)) {
                        return $query->whereNull('parent_id');
                    }

                    // If it's a child category
                    return $query->where('parent_id', $this->parent_id);
                })->ignore($this->route('category')),
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'active' => [
                'boolean',
            ],
            'parent_id' => [
                'nullable',
                Rule::exists('categories', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->whereNull('parent_id'),
            ],
            'default_aggregation' => [
                'required',
                Rule::in(['month', 'quarter', 'year']),
            ],
            // Absent while recharge tags are disabled for the user: the stored value is kept
            'tag_requirement' => [
                'sometimes',
                'required',
                Rule::enum(CategoryTagRequirement::class),
            ],
            // Absent on API creates (DB default: true); the web form always sends it (hidden 0 + checkbox)
            'calculate_budget_suggestions' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure that checkbox values are available
        $this->merge([
            'active' => $this->active ?? 0,
            'parent_id' => $this->parent_id ?? null,
            'description' => is_string($this->description) && mb_trim($this->description) === ''
                ? null
                : $this->description,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Only one level of nesting is supported. The parent_id rule already requires a top level parent
            $category = $this->route('category');
            if (empty($this->input('parent_id')) || ! $category instanceof Category) {
                return;
            }

            if ((int) $this->input('parent_id') === $category->id) {
                $validator->errors()->add('parent_id', __('A category cannot be its own parent.'));
            } elseif ($category->children()->exists()) {
                $validator->errors()->add('parent_id', __('A category with subcategories cannot have a parent category.'));
            }
        });

        // Registered last, so the error notifications include the errors added above
        parent::withValidator($validator);
    }
}
