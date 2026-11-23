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
                })->ignore($this->category),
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
            // Validate selected parent hierarchy to prevent self-references and loops.
            $parentId = $this->input('parent_id');
            if (empty($parentId)) {
                return;
            }

            $routeCategory = $this->route('category');
            $currentCategoryId = $routeCategory instanceof Category ? $routeCategory->getKey() : null;

            if ($currentCategoryId && (int) $parentId === (int) $currentCategoryId) {
                $validator->errors()->add('parent_id', __('A category cannot be its own parent.'));

                return;
            }

            // Build an in-memory map once to avoid querying inside the traversal loop.
            $allCategories = Category::query()
                ->where('user_id', $this->user()->id)
                ->get(['id', 'parent_id'])
                ->keyBy('id');

            // Track visited nodes (and current category when updating) to detect loops.
            $visited = [];
            if ($currentCategoryId) {
                $visited[(int) $currentCategoryId] = true;
            }

            $nextParentId = (int) $parentId;
            while ($nextParentId > 0) {
                if (isset($visited[$nextParentId])) {
                    $validator->errors()->add('parent_id', __('Invalid category hierarchy: parent loop detected.'));

                    return;
                }
                $visited[$nextParentId] = true;

                // Move one level up in the tree; stop when parent is null/missing.
                $nextParent = $allCategories->get($nextParentId);
                $nextParentId = (int) ($nextParent->parent_id ?? 0);
            }
        });
    }
}
