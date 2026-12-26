<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use App\Http\Requests\CategoryMergeRequest;
use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Models\CategoryLearning;
use App\Services\AssetOverviewService;
use App\Services\BudgetService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Laracasts\Utilities\JavaScript\JavaScriptFacade;
use Exception;
use Throwable;

class CategoryController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AssetOverviewService $assetOverviewService)
    {
    }

    public static function middleware(): array
    {
        return [
            'auth',
            'verified',
            new Middleware('can:viewAny,' . Category::class, only: ['index']),
            new Middleware('can:view,category', only: ['show']),
            new Middleware('can:create,' . Category::class, only: ['create', 'store']),
            new Middleware('can:update,category', only: ['edit', 'update']),
        ];
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        /**
         * @get("/categories")
         * @name("categories.index")
         * @middlewares("web", "auth", "verified")
         */
        // Show all categories of user from the database and return to view
        $categories = $request->user()
            ->categories()
            ->with(['parent'])
            ->withCount([
                'transaction as transactions_count_regular' => function (Builder $query): void {
                    $query->selectRaw('COUNT(DISTINCT transactions.id)')
                        ->where('transactions.schedule', false);
                },
                'transaction as transactions_count_with_schedule' => function (Builder $query): void {
                    $query->selectRaw('COUNT(DISTINCT transactions.id)')
                        ->where('transactions.schedule', true);
                },
            ])
            ->withCount('children')
            ->withMin([
                'transaction as transactions_min_date' => function (Builder $query): void {
                    $query->where('transactions.schedule', false);
                },
            ], 'date')
            ->withMax([
                'transaction as transactions_max_date' => function (Builder $query): void {
                    $query->where('transactions.schedule', false);
                },
            ], 'date')
            ->withCount('payeesNotPreferring')
            ->withCount('payeesPreferring')
            ->withCount('payeesDefaulting')
            ->withCount('budgets')
            ->get();

        // Pass data for DataTables
        JavaScriptFacade::put([
            'categories' => $categories,
        ]);

        return view('categories.index');
    }

    /**
     * Display the details page of a category.
     */
    public function show(Request $request, Category $category): View
    {
        /**
         * @get("/categories/{category}")
         * @name("categories.show")
         * @middlewares("web", "auth", "verified")
         */
        $category->load([
            'parent',
            'children',
            'payeesDefaulting',
            'payeesPreferring',
            'payeesNotPreferring',
        ]);

        JavaScriptFacade::put([
            'category' => $category,
            'overview' => $this->assetOverviewService->categoryOverview($request->user(), $category),
            'budgets' => $this->assetOverviewService->categoryBudgets($category),
            'learningEntries' => CategoryLearning::query()
                ->where('category_id', $category->id)
                ->orderByDesc('usage_count')
                ->get(['id', 'item_description', 'usage_count', 'active']),
            'baseCurrency' => $request->user()->baseCurrency(),
        ]);

        return view('categories.show', ['category' => $category]);
    }

    /**
     * Display a form for adding new resource.
     */
    public function create(): View
    {
        /**
         * @get("/categories/create")
         * @name("categories.create")
         * @middlewares("web", "auth", "verified")
         */
        return view('categories.form');
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        /**
         * @post("/categories")
         * @name("categories.store")
         * @middlewares("web", "auth", "verified")
         */
        $request->user()->categories()->create($request->validated());

        self::addSimpleSuccessMessage(__('Category added'));

        return to_route('categories.index');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Category $category): View
    {
        /**
         * @get("/categories/{category}/edit")
         * @name("categories.edit")
         * @middlewares("web", "auth", "verified")
         */
        return view(
            'categories.form',
            [
                'category' => $category,
            ]
        );
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        /**
         * @methods("PUT", "PATCH")
         * @uri("/categories/{category}")
         * @name("categories.update")
         * @middlewares("web", "auth", "verified")
         */
        // Retrieve the validated input data
        $validated = $request->validated();

        $category->fill($validated)
            ->save();

        self::addSimpleSuccessMessage(__('Category updated'));

        return to_route('categories.index');
    }

    /**
     * Display a form to merge two categories.
     */
    public function mergeCategoriesForm(?Category $categorySource = null): View
    {
        /**
         * @get("/categories/merge/{categorySource?}")
         * @name("categories.merge.form")
         * @middlewares("web", "auth", "verified")
         */
        if ($categorySource) {
            Gate::authorize('view', $categorySource);

            JavaScriptFacade::put([
                'categorySource' => $categorySource,
            ]);
        }

        return view('categories.merge');
    }

    /*
     * Merge two categories.
     */
    /**
     * @throws Throwable
     */
    public function mergeCategories(CategoryMergeRequest $request): RedirectResponse
    {
        /**
         * @post("/categories/merge")
         * @name("categories.merge.submit")
         * @middlewares("web", "auth", "verified")
         */
        // Retrieve the validated input data
        $validated = $request->validated();
        $categorySource = Category::query()->findOrFail($validated['category_source']);
        $categoryTarget = Category::query()->findOrFail($validated['category_target']);

        Gate::authorize($request->action === 'delete' ? 'delete' : 'update', $categorySource);
        Gate::authorize('update', $categoryTarget);

        // Wrap database transaction
        DB::beginTransaction();
        try {
            // Update all transaction detail items with source category to target category
            DB::table('transaction_items')
                ->where('category_id', $validated['category_source'])
                ->update(['category_id' => $validated['category_target']]);

            // Update all child categories with source parent to target parent
            DB::table('categories')
                ->where('parent_id', $validated['category_source'])
                ->update(['parent_id' => $validated['category_target']]);
            // Delete or set active to false the source category model, based on value of action field
            if ($request->action === 'delete') {
                $categorySource->delete();
            } else {
                $categorySource->active = false;
                $categorySource->push();
            }

            // The items and subcategories moved without model events; runs after the commit
            app(BudgetService::class)->recalculateBudgetBuckets($categorySource->user);

            DB::commit();
            self::addSimpleSuccessMessage(__('Categories merged'));
        } catch (Exception $e) {
            DB::rollback();
            self::addSimpleErrorMessage(__('Database error:') . ' ' . $e->getMessage());
        }

        return to_route('categories.index');
    }
}
