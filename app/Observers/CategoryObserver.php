<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\BudgetService;
use App\Services\CategoryWaterfallCacheService;

class CategoryObserver
{
    /**
     * Handle the Category "created" event.
     */
    public function created(Category $category): void
    {
        CategoryWaterfallCacheService::forgetAllForUser($category->user_id);
    }

    /**
     * Handle the Category "updated" event.
     */
    public function updated(Category $category): void
    {
        CategoryWaterfallCacheService::forgetAllForUser($category->user_id);

        // Spending a subcategory's own budgets don't cover uses up the parent's budgets
        if ($category->wasChanged('parent_id')) {
            app(BudgetService::class)->recalculateBudgetBuckets($category->user);
        }
    }

    /**
     * Handle the Category "deleted" event.
     */
    public function deleted(Category $category): void
    {
        CategoryWaterfallCacheService::forgetAllForUser($category->user_id);

        // The database deletes the category's budgets with it
        app(BudgetService::class)->recalculateBudgetBuckets($category->user);
    }
}
