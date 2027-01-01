<?php

namespace App\Http\Controllers\API;

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Traits\CurrencyTrait;
use App\Http\Traits\ScheduleTrait;
use App\Models\AccountMonthlySummary;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Http\Requests\API\BudgetChartRequest;
use App\Http\Requests\API\BudgetSuggestionsRequest;
use App\Http\Requests\API\CashPlanRequest;
use App\Http\Requests\API\CashflowRequest;
use App\Services\BudgetSuggestionService;
use App\Services\BudgetChartService;
use App\Services\CashflowService;
use App\Services\CashPlanService;
use App\Services\CategoryService;
use App\Services\CategoryWaterfallCacheService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:read', only: [
    'budgetChart', 'budgetSuggestions', 'getCategoryWaterfallData', 'getCashflowData', 'cashPlan',
])]
class ReportApiController extends Controller
{
    use CurrencyTrait;
    use ScheduleTrait;

    private CategoryService $categoryService;

    public function __construct(private BudgetChartService $budgetChartService)
    {
        $this->categoryService = new CategoryService();
    }

    /**
     * Review budgets against recent actuals (read-only; see budget-drift-suggestions spec).
     */
    public function budgetSuggestions(BudgetSuggestionsRequest $request, BudgetSuggestionService $service): JsonResponse
    {
        try {
            $result = $service->run(
                $request->user(),
                $request->boolean('all') ? null : array_map('intval', $request->validated('category_ids')),
                $request->validated('data_through'),
                $request->validated('sensitivity'),
                $request->validated('bias'),
                array_map('intval', $request->validated('ignore_cooldown_ids') ?? []),
            );
        } catch (InvalidArgumentException $e) {
            // The user has no base currency yet.
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $e->getMessage());
        }

        return response()->json($result);
    }

    /**
     * Get budget vs actual chart data
     *
     * Collects actual and budgeted cost for selected categories, and returns it aggregated by month.
     */
    public function budgetChart(BudgetChartRequest $request): JsonResponse
    {
        // Get list of requested categories
        // This also ensures that child categories are loaded for all parents
        $categories = $this->categoryService->getChildCategories($request->validated('categories') ?? []);

        $data = $this->budgetChartService->chart(
            $request->user(),
            $categories,
            $request->validated('accountSelection'),
            $request->validated('accountEntity'),
        );

        // Return fetched and prepared data
        return response()->json(
            [
                'chartData' => $data['chartData'],
                'warnings' => [
                    'currenciesWithoutRates' => $data['currenciesWithoutRates'],
                ],
            ],
            Response::HTTP_OK
        );
    }

    /**
     * Get category waterfall data
     *
     * Collects actual transactions for the given interval and groups them by category.
     *
     * @param string $dataType Planned feature for budget. Currently actual transactions are supported.
     */
    public function getCategoryWaterfallData(
        Request $request,
        string $transactionType,
        string $dataType,
        int $year,
        int|null $month = null
    ): JsonResponse {
        // The optional `include` query parameter selects any combination of waterfall groups;
        // without it, the legacy {transactionType} segment maps to a fixed set of groups.
        $request->validate([
            'include' => ['sometimes', 'array', 'min:1'],
            'include.*' => ['string', Rule::in(CategoryWaterfallCacheService::GROUPS)],
        ]);
        $groups = CategoryWaterfallCacheService::normalizeGroups(
            $request->has('include')
                ? $request->query('include')
                : CategoryWaterfallCacheService::LEGACY_TYPE_GROUPS[$transactionType]
        );

        $cacheKey = CategoryWaterfallCacheService::key($request->user()->id, $groups, $dataType, $year, $month);

        $payload = Cache::remember($cacheKey, CategoryWaterfallCacheService::ttl(), fn () => $this->buildCategoryWaterfallPayload($request, $groups, $year, $month));

        return response()->json(
            ['result' => 'success', ...$payload],
            Response::HTTP_OK
        );
    }

    /**
     * @return array{chartData: array, warnings: array}
     */
    private function buildCategoryWaterfallPayload(
        Request $request,
        string $groups,
        int $year,
        int|null $month
    ): array {
        $groups = explode(',', $groups);
        // Get monthly average currency rate for all currencies against base currency
        $baseCurrency = $this->getBaseCurrency();
        $allRatesMap = $this->allCurrencyRatesByMonth();
        [$rangeStart, $rangeEnd] = $this->resolveDateRangeForYearMonth($year, $month);

        // Final result placeholder
        $dataByCategory = [];
        $currenciesWithMissingRates = [];
        // Top-level category id backing each standard bucket, keyed by bucket label (null for investment buckets)
        $categoryIdByBucket = [];
        // Transaction type values that contributed to each bucket, keyed by bucket label
        $transactionTypesByBucket = [];
        // Display label for buckets whose key differs from it (trade buckets)
        $labelByBucket = [];
        $standardBucketTypes = [TransactionTypeEnum::WITHDRAWAL->value, TransactionTypeEnum::DEPOSIT->value];
        $investmentBucketTypes = TransactionTypeEnum::investmentTypesWithAmountValues();
        $tradeBucketTypes = [
            TransactionTypeEnum::BUY->value => __('Investment purchases'),
            TransactionTypeEnum::SELL->value => __('Investment sales'),
        ];

        if (in_array('standard', $groups, true)) {
            // Get all standard transactions with related categories
            $standardTransactions = TransactionItem::with([
                'category.parent',
                'transaction',
                'transaction.currency',
            ])
                ->whereHas('transaction', function ($query) use ($request, $rangeStart, $rangeEnd) {
                    $query->where('user_id', $request->user()->id)
                        ->whereBetween('date', [$rangeStart, $rangeEnd])
                        ->where('schedule', false)
                        ->where('config_type', 'standard')
                        ->where('transaction_type', '!=', TransactionTypeEnum::TRANSFER);
                })
                ->get();

            $standardTransactions->each(function ($item) use (&$dataByCategory, &$categoryIdByBucket, &$transactionTypesByBucket, $standardBucketTypes, &$currenciesWithMissingRates, $baseCurrency, $allRatesMap) {
                // Determine the category group. This should be the top level category ideally.
                // Category ID is mandatory on a database level, but we add an untranlated fallback name for safety in case of data issues
                $topCategory = $item->category->parent ?: $item->category;
                $category = $topCategory->name;

                // Ensure that we have an array element for the category
                if (!array_key_exists($category, $dataByCategory)) {
                    $dataByCategory[$category] = BigDecimal::zero();
                    $categoryIdByBucket[$category] = $topCategory->id;
                    $transactionTypesByBucket[$category] = $standardBucketTypes;
                }

                // Get the currency (from the transaction's cached value) and determine currency rate
                $currency_id = $item->transaction->currency_id;

                $rate = $this->getLatestRateFromMap(
                    $currency_id,
                    $item->transaction->date,
                    $allRatesMap,
                    $baseCurrency->id
                );

                if ($rate === null && $currency_id !== $baseCurrency->id) {
                    $currenciesWithMissingRates[$currency_id] = true;
                }

                // Accumulated exactly (BigDecimal) rather than via float +=, since this sums
                // across every transaction in the category - the same repeated-summation
                // drift pattern AMOUNT_COMPARISON_EPSILON was invented to tolerate (FR-1).
                // $rate is already an inexact monthly average (AVG() over daily rates), so
                // multiplying by it doesn't need to be exact - only the summation does.
                $dataByCategory[$category] = $dataByCategory[$category]->plus(
                    $item->amount->getAmount()
                        ->multipliedBy($item->transaction->transaction_type === TransactionTypeEnum::WITHDRAWAL ? -1 : 1)
                        ->multipliedBy((string) ($rate ?? 1))
                );
            });
        }

        if (in_array('income', $groups, true)) {
            // Add investment transaction results
            $investmentTransactions = Transaction::with([
                'currency',
            ])
                ->byType('investment')
                ->whereIn('transaction_type', TransactionTypeEnum::investmentTypesWithAmountValues())
                ->where('user_id', $request->user()->id)
                ->whereBetween('date', [$rangeStart, $rangeEnd])
                ->get();

            $investmentTransactions->each(function ($transaction) use (&$dataByCategory, &$categoryIdByBucket, &$transactionTypesByBucket, $investmentBucketTypes, &$currenciesWithMissingRates, $baseCurrency, $allRatesMap) {
                // Determine the category group. This should be the top level category ideally.
                $category = __('Investment income');

                // Ensure that we have an array element for the category
                if (!array_key_exists($category, $dataByCategory)) {
                    $dataByCategory[$category] = BigDecimal::zero();
                    $categoryIdByBucket[$category] = null;
                    $transactionTypesByBucket[$category] = $investmentBucketTypes;
                }

                // Get the currency (from the cached column) and determine currency rate
                $rate = $this->getLatestRateFromMap(
                    $transaction->currency_id,
                    $transaction->date,
                    $allRatesMap,
                    $baseCurrency->id
                );

                if ($rate === null && $transaction->currency_id !== $baseCurrency->id) {
                    $currenciesWithMissingRates[$transaction->currency_id] = true;
                }

                // As above: $rate is an inexact AVG() over daily rates, so multiplying by it
                // doesn't need to be exact - only the summation into $dataByCategory does.
                $dataByCategory[$category] = $dataByCategory[$category]->plus(
                    ($transaction->cashflow_value?->getAmount() ?? BigDecimal::zero())->multipliedBy((string) ($rate ?? 1))
                );
            });
        }

        if (in_array('trades', $groups, true)) {
            // Buys and sells are asset conversions rather than income or expense, so they get
            // their own two buckets (purchases and sales), shown only when explicitly requested.
            $tradeTransactions = Transaction::with(['currency'])
                ->byType('investment')
                ->whereIn('transaction_type', array_keys($tradeBucketTypes))
                ->where('user_id', $request->user()->id)
                ->whereBetween('date', [$rangeStart, $rangeEnd])
                ->get();

            $tradeTransactions->each(function ($transaction) use (&$dataByCategory, &$categoryIdByBucket, &$transactionTypesByBucket, &$labelByBucket, $tradeBucketTypes, &$currenciesWithMissingRates, $baseCurrency, $allRatesMap) {
                // Keyed separately from the displayed label, so a user category with the same
                // name can never merge into (or take over the metadata of) a trade bucket.
                $category = 'trade:' . $transaction->transaction_type->value;

                if (!array_key_exists($category, $dataByCategory)) {
                    $dataByCategory[$category] = BigDecimal::zero();
                    $categoryIdByBucket[$category] = null;
                    $transactionTypesByBucket[$category] = [$transaction->transaction_type->value];
                    $labelByBucket[$category] = $tradeBucketTypes[$transaction->transaction_type->value];
                }

                $rate = $this->getLatestRateFromMap(
                    $transaction->currency_id,
                    $transaction->date,
                    $allRatesMap,
                    $baseCurrency->id
                );

                if ($rate === null && $transaction->currency_id !== $baseCurrency->id) {
                    $currenciesWithMissingRates[$transaction->currency_id] = true;
                }

                $dataByCategory[$category] = $dataByCategory[$category]->plus(
                    ($transaction->cashflow_value?->getAmount() ?? BigDecimal::zero())->multipliedBy((string) ($rate ?? 1))
                );
            });
        }

        $result = [];
        foreach ($dataByCategory as $category => $value) {
            // The find-transactions endpoint already expands a top-level category into
            // itself plus its children (see CategoryService::getChildCategories()), so
            // only the top-level category id needs to be passed through here.
            // Collapse to float only here, at the chart-response boundary: waterfall.js
            // does plain JS `+` on this value (amCharts consumption), which requires a
            // real JSON number, not a decimal string - the same chart-boundary rule Phase 3
            // established for the frontend (Decimal -> Number only at the amCharts feed).
            $result[] = [
                'category' => (string) $category,
                'label' => $labelByBucket[$category] ?? (string) $category,
                'value' => $value->toFloat(),
                'category_id' => $categoryIdByBucket[$category],
                'transaction_types' => $transactionTypesByBucket[$category],
            ];
        }

        $missingRateCurrencies = $this->getMissingRateCurrencies($currenciesWithMissingRates);

        return [
            'chartData' => $result,
            'warnings' => [
                'currenciesWithoutRates' => $missingRateCurrencies,
            ],
        ];
    }

    /**
     * Resolve inclusive date range boundaries for a year or a specific year-month period.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveDateRangeForYearMonth(int $year, ?int $month): array
    {
        if ($month === null) {
            $start = CarbonImmutable::create($year, 1, 1)->startOfDay();
            $end = CarbonImmutable::create($year, 12, 31)->endOfDay();

            return [$start, $end];
        }

        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth()->startOfDay();
        $end = $start->endOfMonth()->endOfDay();

        return [$start, $end];
    }

    /**
     * Get monthly cashflow data
     *
     * Returns monthly cashflow data, with optional forecast values. When one account is requested
     * and it has a cash band, `band` holds its limits in the base currency.
     */
    public function getCashflowData(CashflowRequest $request, CashflowService $cashflowService): JsonResponse
    {
        $user = $request->user();

        // Check if forecast is required
        $withForecast = $request->query('withForecast') ?? false;

        // Before proceeding with any calculation, check if the data this request reads is still
        // being (re)calculated for this user. A fact-only request only needs to wait on fact
        // batches; a forecast-inclusive request also reads forecast/budget rows, so it must wait
        // on any task.
        $tasksToCheck = $withForecast ? [] : ['account_balance-fact', 'investment_value-fact'];

        if (AccountMonthlySummary::isCalculationInProgress($user->id, $tasksToCheck)) {
            return response()
                ->json(
                    [
                        'result' => 'busy',
                        'message' => __('Account summary calculations are in progress.'),
                    ],
                    Response::HTTP_OK
                );
        }

        $accountEntityId = $request->validated('accountEntity');

        try {
            $rows = $cashflowService->monthlyRows(
                $user,
                $accountEntityId,
                (bool) $withForecast
            );
            $band = $accountEntityId ? $cashflowService->cashBand($user, (int) $accountEntityId) : null;
        } catch (InvalidArgumentException $e) {
            // The user has no base currency yet.
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, $e->getMessage());
        }

        // Collapse to float only here, at the chart-response boundary: cashflow.js feeds
        // these fields straight to amCharts as valueY series, which needs real JSON numbers,
        // not decimal strings.
        $chartData = array_map(
            fn (array $row) => [
                ...$row,
                'account_balance' => $row['account_balance']->toFloat(),
                'account_balance_running_total' => $row['account_balance_running_total']->toFloat(),
                'investment_value' => $row['investment_value']->toFloat(),
            ],
            array_values($rows['months'])
        );

        return response()->json(
            [
                'chartData' => $chartData,
                ...($band === null ? [] : ['band' => array_map(fn (BigDecimal $limit) => $limit->toFloat(), $band)]),
                'warnings' => [
                    'currenciesWithoutRates' => $rows['currenciesWithoutRates'],
                ],
                'debug' => $rows['debug'],
            ],
            Response::HTTP_OK
        );
    }

    /**
     * Per-account cash plan for the coming months (read-only; see the cash-plan spec). Reads the
     * forecast summaries, so it waits for every summary task, like the cash flow forecast.
     */
    public function cashPlan(CashPlanRequest $request, CashPlanService $service): JsonResponse
    {
        // One snapshot for the busy check and every read (InnoDB's REPEATABLE READ), so an account
        // edited meanwhile can't give its old amounts a new currency or band
        return DB::transaction(function () use ($request, $service): JsonResponse {
            if (AccountMonthlySummary::isCalculationInProgress($request->user()->id)) {
                return response()->json([
                    'result' => 'busy',
                    'message' => __('Account summary calculations are in progress.'),
                ]);
            }

            try {
                $result = $service->run($request->user(), (int) ($request->validated('months') ?? 12), $request->validated('bias') ?? 'neutral');
            } catch (InvalidArgumentException $e) {
                // The user has no base currency yet.
                abort(Response::HTTP_UNPROCESSABLE_ENTITY, $e->getMessage());
            }

            return response()->json($result);
        });
    }
}
