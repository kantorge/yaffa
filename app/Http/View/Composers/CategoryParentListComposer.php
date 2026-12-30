<?php

namespace App\Http\View\Composers;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CategoryParentListComposer
{
    /**
     * Bind list of all accounts to the view.
     */
    public function compose(View $view)
    {
        // Set only when editing
        $category = $view->getData()['category'] ?? null;

        // Get all possible parents: any top level category, except the edited one. A current parent that is not top
        // level (legacy data) is listed too, so saving the form unchanged is rejected instead of silently clearing it
        $parents = Auth::user()
            ->categories()
            ->where(fn ($query) => $query
                ->whereNull('parent_id')
                ->when($category?->parent_id, fn ($query, $parentId) => $query->orWhereKey($parentId)))
            ->when($category, fn ($query) => $query->whereKeyNot($category->id))
            ->orderBy('name')
            ->pluck('name', 'id');

        $view->with('parents', $parents);
        // Only one level of nesting is supported. A category that already breaks this (has both) stays editable
        $view->with('parentLocked', $category && $category->parent_id === null && $category->children()->exists());
        // Parents that switched budget suggestions off exclude their children as well
        $view->with('parentsSuggestionsOff', Auth::user()
            ->categories()
            ->whereNull('parent_id')
            ->where('calculate_budget_suggestions', false)
            ->pluck('id')
            ->all());
    }
}
