<?php

namespace App\Http\Controllers\API;

use App\Enums\TransactionType as TransactionTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccountEntityRequest;
use App\Http\Requests\API\CashBandRequest;
use App\Http\Traits\CurrencyTrait;
use App\Jobs\CalculateAccountMonthlySummary;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
use App\Models\FileImportProfile;
use App\Models\Investment;
use App\Services\BudgetService;
use App\Services\InvestmentService;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

#[Middleware('auth:sanctum')]
#[Middleware('verified')]
#[Middleware('abilities:read', only: [
    'getList', 'getAccountListForInvestments', 'getAccountBalance', 'getItem', 'getInvestmentHoldings',
    'getFormOptions',
])]
#[Middleware('abilities:write', only: [
    'storeAccount', 'updateAccount', 'recalculateMonthlySummary', 'patchCashBand',
])]
class AccountApiController extends Controller
{
    use CurrencyTrait;

    /**
     * List accounts
     *
     * Returns accounts matching an optional search term, transaction-type/direction filter,
     * and currency filter. Falls back to the user's active accounts when no filters match.
     */
    public function getList(Request $request): JsonResponse
    {
        $parameters = [
            'user' => $request->user(),
            'query' => $request->query('q'),
            'limit' => (int) ($request->query('limit') ?? 10),
            'withInactive' => $request->query('withInactive', null),
            'currency_id' => $request->query('currency_id', null),
        ];

        if ($request->has('q')) {
            return response()->json(
                $this->searchAccounts($parameters),
                Response::HTTP_OK
            );
        }

        $type = ($request->query('account_type') === 'to' ? 'to' : 'from');
        $transactionType = $request->query('transaction_type', null);
        if ($transactionType !== null && TransactionTypeEnum::tryFrom($transactionType) === null) {
            // If transaction type is provided but not valid, return a bad request response
            return response()->json(
                [
                    'message' => 'The transaction_type parameter is required and must be valid.',
                ],
                Response::HTTP_BAD_REQUEST
            );
        }

        $accountIds = DB::table('transactions')
            ->join(
                'transaction_details_standard',
                'transaction_details_standard.id',
                '=',
                'transactions.config_id'
            )
            ->join(
                'account_entities',
                'account_entities.id',
                '=',
                "transaction_details_standard.account_{$type}_id"
            )
            ->select('account_entities.id')

            // Optionally include closed accounts
            ->when($request->missing('withInactive'), function ($query) {
                $query->where('account_entities.active', true);
            })
            // Optionally limit the search for specific transaction types
            ->when($transactionType !== null, fn ($query) => $query->where(
                'transaction_type',
                '=',
                $transactionType
            ))
            // Search within account and transactions of the user
            ->where('transactions.user_id', $parameters['user']->id)
            ->where('account_entities.user_id', $parameters['user']->id)
            // Take only accounts
            ->where('account_entities.config_type', 'account')
            ->groupBy("account_entities.id")
            ->orderByRaw('count(*) DESC')
            ->when($parameters['limit'] !== 0, function ($query) use ($parameters) {
                $query->limit($parameters['limit']);
            })
            ->pluck('id');

        if ($accountIds->count() > 0) {
            // Hydrate models and load relation
            $accounts = AccountEntity::with(['config', 'config.accountGroup'])->findMany($accountIds);
            return response()->json($accounts, Response::HTTP_OK);
        }

        // If no results were found, fallback to blank query
        $accounts = $parameters['user']
            ->accounts()
            ->with(['config', 'config.accountGroup'])
            ->active()
            ->orderBy('name')
            ->when(!$parameters['withInactive'], function ($query) {
                $query->active();
            })
            ->when($parameters['limit'] !== 0, function ($query) use ($parameters) {
                $query->take($parameters['limit']);
            })
            ->get();

        return response()->json($accounts, Response::HTTP_OK);
    }

    private function searchAccounts(array $parameters): Collection
    {
        $parameters = array_merge(
            [
                'user' => request()->user(),
                'query' => '',
                'limit' => 10,
                'withInactive' => false,
                'currency_id' => null,
            ],
            $parameters,
        );

        return $parameters['user']
            ->accounts()
            ->with(['config', 'config.accountGroup'])
            ->when(!$parameters['withInactive'], function ($query) {
                $query->active();
            })
            ->where('name', 'LIKE', '%' . $parameters['query'] . '%')
            ->orderBy('name')
            ->when($parameters['limit'] !== 0, function ($query) use ($parameters) {
                $query->take($parameters['limit']);
            })
            ->when($parameters['currency_id'] !== null, function ($query) use ($parameters) {
                // Get account entity with config having the same currency as the one provided
                $query->whereHasMorph(
                    'config',
                    [Account::class],
                    function (Builder $query) use ($parameters) {
                        $query->where('currency_id', $parameters['currency_id']);
                    }
                );
            })
            ->get();
    }

    /**
     * List accounts for investment transactions
     */
    public function getAccountListForInvestments(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->query('q')) {
            $accounts = $user
                ->accounts()
                ->active()
                ->when($request->query('currency_id'), function ($query) use ($request) {
                    // Get account entity with config having the same currency as the one provided
                    $query->whereHasMorph(
                        'config',
                        [Account::class],
                        function (Builder $query) use ($request) {
                            $query->where('currency_id', $request->query('currency_id'));
                        }
                    );
                })
                ->select(['id', 'name AS text'])
                ->where('name', 'LIKE', '%' . $request->query('q') . '%')
                ->where('active', true)
                ->orderBy('name')
                ->take(10)
                ->get();
        } else {
            $accounts = DB::table('transactions')
                ->join(
                    'transaction_details_investment',
                    'transaction_details_investment.id',
                    '=',
                    'transactions.config_id'
                )
                ->join(
                    'account_entities',
                    'account_entities.id',
                    '=',
                    'transaction_details_investment.account_id'
                )
                ->select('account_entities.id', 'account_entities.name AS text')
                ->where('account_entities.active', true)
                ->where('transactions.user_id', $user->id)
                ->where('account_entities.user_id', $user->id)
                ->when($request->query('currency_id'), fn ($query) => $query
                    ->join(
                        'accounts',
                        'accounts.id',
                        '=',
                        'account_entities.config_id'
                    )->where(
                        'accounts.currency_id',
                        '=',
                        $request->query('currency_id')
                    ))
                ->where(
                    'transaction_type',
                    '=',
                    $request->query('transaction_type')
                )
                ->groupBy('transaction_details_investment.account_id')
                ->orderByRaw('count(*) DESC')
                ->limit(10)
                ->get();
        }

        //return data
        return response()->json($accounts, Response::HTTP_OK);
    }

    /**
     * Get an account
     *
     * @throws AuthorizationException
     */
    #[Authorize('view', 'accountEntity')]
    public function getItem(AccountEntity $accountEntity): JsonResponse
    {
        $accountEntity->load(['config', 'config.currency']);

        return response()
            ->json(
                $accountEntity,
                Response::HTTP_OK
            );
    }

    /**
     * Get the choices of the account form
     *
     * Returns the account groups, currencies and file import profiles an account can be saved with.
     */
    public function getFormOptions(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'account_groups' => $user->accountGroups()->orderBy('name')->get(['id', 'name']),
            'currencies' => $user->currencies()->get(['id', 'name']),
            'file_import_profiles' => FileImportProfile::query()
                ->selectableForUser($user)
                ->orderBy('file_type')
                ->orderByDesc('type')
                ->orderBy('name')
                ->get(['id', 'name', 'file_type']),
        ]);
    }

    /**
     * Create an account
     *
     * @throws AuthorizationException
     */
    #[Authorize('create', AccountEntity::class)]
    public function storeAccount(AccountEntityRequest $request): JsonResponse
    {
        // AccountEntityRequest also accepts payees, and then validates the config as a payee's
        $request->validate(['config_type' => 'in:account']);
        $validated = $request->validated();

        $accountEntity = DB::transaction(function () use ($request, $validated): AccountEntity {
            $accountEntity = new AccountEntity($validated);
            $accountEntity->user_id = $request->user()->id;
            $accountEntity->config()->associate(Account::create($validated['config']));
            $accountEntity->push();

            return $accountEntity;
        });

        // Stores the opening balance row; a new transaction's partial rebuild doesn't add it
        CalculateAccountMonthlySummary::dispatchNamed($accountEntity->user, 'account_balance-fact', $accountEntity);

        return response()->json($this->loadAccountRelations($accountEntity), Response::HTTP_CREATED);
    }

    /**
     * Update an account
     *
     * @throws AuthorizationException
     */
    #[Authorize('update', 'accountEntity')]
    public function updateAccount(AccountEntityRequest $request, AccountEntity $accountEntity, BudgetService $budgetService): JsonResponse
    {
        if (! $accountEntity->config instanceof Account) {
            return response()->json(['message' => __('This account entity is not an account.')], Response::HTTP_BAD_REQUEST);
        }

        // AccountEntityRequest also accepts payees, and then validates the config as a payee's
        $request->validate(['config_type' => 'in:account']);
        $validated = $request->validated();

        $accountEntity->fill($validated);
        $accountEntity->config->fill($validated['config']);
        $accountEntity->push();

        // The stored budget remainders were converted from the account's previous currency
        if ($accountEntity->config->wasChanged('currency_id')) {
            $budgetService->recalculateBudgetBuckets($accountEntity->user);
        }

        // The opening balance is stored as a summary row, written only by a full fact rebuild
        if ($accountEntity->config->wasChanged('opening_balance')) {
            CalculateAccountMonthlySummary::dispatchNamed($accountEntity->user, 'account_balance-fact', $accountEntity);
        }

        return response()->json($this->loadAccountRelations($accountEntity));
    }

    private function loadAccountRelations(AccountEntity $accountEntity): AccountEntity
    {
        return $accountEntity->load(['config', 'config.accountGroup', 'config.currency']);
    }

    /**
     * Investment holdings of an account
     *
     * Returns the investments with a positive quantity in the account, with their latest price
     * and current value (computed live), sorted by value descending. Price and value are null
     * if no price is available.
     */
    #[Authorize('view', 'accountEntity')]
    public function getInvestmentHoldings(AccountEntity $accountEntity, InvestmentService $investmentService): JsonResponse
    {
        if ($accountEntity->config_type !== 'account') {
            return response()->json(['message' => __('This account entity is not an account.')], Response::HTTP_BAD_REQUEST);
        }

        /** @var Account $account */
        $account = $accountEntity->config;

        $quantities = $account->getAssociatedInvestmentsAndQuantity()
            ->filter(fn ($item) => BigDecimal::of($item->quantity)->isPositive())
            ->keyBy('investment_id');

        $investments = Investment::with('currency')->whereIn('id', $quantities->keys())->get();

        $prices = $investmentService->getLatestPricesExact($investments);

        $rows = $investments->map(function (Investment $investment) use ($quantities, $prices) {
            $quantity = BigDecimal::of($quantities[$investment->id]->quantity);
            $price = $prices[$investment->id] ?? null;

            return [
                'investment_id' => $investment->id,
                'name' => $investment->name,
                'quantity' => (string) $quantity,
                'price' => $price === null ? null : (string) $price,
                'value' => $price === null ? null : (string) $quantity->multipliedBy($price),
            ];
        });

        // Ordering only, so float precision is irrelevant; missing prices go last
        return response()->json($rows->sortByDesc(fn ($row) => (float) ($row['value'] ?? -1))->values());
    }

    /**
     * Get account balance
     *
     * Returns the current balance of a selected account, or all accounts when none is given.
     * The balance is calculated using AccountMonthlySummary, which is regularly updated.
     *
     * @throws AuthorizationException
     */
    public function getAccountBalance(Request $request, AccountEntity|null $accountEntity = null): JsonResponse
    {
        $user = $request->user();

        // Validate the account entity and the user
        if ($accountEntity !== null && $accountEntity->user_id !== $user->id) {
            throw new AuthorizationException('You do not have permission to access this account entity.');
        }

        // Before proceeding with any calculation, check if the fact data this endpoint reads is
        // still being (re)calculated for this user.
        if (AccountMonthlySummary::isCalculationInProgress($user->id, ['account_balance-fact', 'investment_value-fact'])) {
            return response()
                ->json(
                    [
                        'result' => 'busy',
                        'message' => __('Account summary calculations are in progress.'),
                    ],
                    Response::HTTP_OK
                );
        }

        $baseCurrency = $this->getBaseCurrency();

        // Get the cached monthly average rates for all currencies, to avoid a per-account rate query
        $allRatesMap = $this->allCurrencyRatesByMonth();

        // Load all accounts or the selected one
        /** @var \Illuminate\Database\Eloquent\Collection<int, AccountEntity> $accounts */
        $accounts = $user
            ->accounts()
            ->when($accountEntity, fn ($query) => $query->where('id', $accountEntity->id))
            ->with(['config', 'config.accountGroup', 'config.currency'])
            ->get()
            ->makeHidden([
                'created_at',
                'updated_at',
                'user_id',
            ]);

        // Get the calculated summary for all or the selected account
        // We need only the fact data_type, not the forecast or budget data
        // We need the sum of all standard transactions and the latest value for investments
        $standardSummary = DB::table('account_monthly_summaries')
            ->select('account_entity_id')
            ->selectRaw('sum(amount) as total_amount')
            ->where('transaction_type', 'account_balance')
            ->where('data_type', 'fact')
            ->when(
                $accountEntity !== null,
                fn ($query) => $query->where('account_entity_id', $accountEntity->id)
            )
            ->when(
                $accountEntity === null,
                fn ($query) => $query->whereIn('account_entity_id', $user->accounts()->pluck('id'))
            )
            ->groupBy('account_entity_id')
            ->get();

        // For the investments, we need to determine the latest date for each account
        $latestDates = DB::table('account_monthly_summaries')
            ->select('account_entity_id')
            ->selectRaw('MAX(date) as max_date')
            ->where('transaction_type', 'investment_value')
            ->where('data_type', 'fact')
            ->where('user_id', $user->id)
            ->when(
                $accountEntity !== null,
                fn ($query) => $query->where('account_entity_id', $accountEntity->id),
            )
            ->groupBy('account_entity_id');

        $investmentSummary = DB::table('account_monthly_summaries')
            ->select('account_monthly_summaries.account_entity_id')
            ->selectRaw('sum(amount) as total_amount')
            ->where('transaction_type', 'investment_value')
            ->where('data_type', 'fact')
            ->where('account_monthly_summaries.user_id', $user->id)
            ->when(
                $accountEntity !== null,
                fn ($query) => $query->where('account_monthly_summaries.account_entity_id', $accountEntity->id)
            )
            ->joinSub($latestDates, 'latest_dates', function ($join) {
                $join->on('account_monthly_summaries.account_entity_id', '=', 'latest_dates.account_entity_id')
                    ->on('account_monthly_summaries.date', '=', 'latest_dates.max_date');
            })
            ->groupBy('account_monthly_summaries.account_entity_id')
            ->get();

        $accounts
            ->map(function (AccountEntity $account) use ($allRatesMap, $baseCurrency, $standardSummary, $investmentSummary) {
                if (! $account->config instanceof Account) {
                    return $account;
                }

                // Get the account group name for later grouping
                $account['account_group_name'] = $account->config->accountGroup->name;
                $account['account_group_id'] = $account->config->accountGroup->id;

                // Summarize the standard value and investment value for this account
                $account['cash'] = ($standardSummary->where('account_entity_id', $account->id)
                    ->first()
                    ->total_amount ?? 0) * 1;

                $account['investments'] = ($investmentSummary->where('account_entity_id', $account->id)
                    ->first()
                    ->total_amount ?? 0) * 1;

                $account['sum'] = $account['cash'] + $account['investments'];

                $account['currency'] = $account->config->currency;

                // Apply currency exchange, only if necesary
                if ($account->config->currency_id === $baseCurrency->id) {
                    return $account;
                }

                $rate = $this->getLatestRateFromMap(
                    $account->config->currency_id,
                    Carbon::now(),
                    $allRatesMap,
                    $baseCurrency->id
                ) ?? 1;

                $account['sum_foreign'] = $account['sum'];
                $account['sum'] *= $rate;

                $account['cash_foreign'] = $account['cash'];
                $account['cash'] *= $rate;

                $account['investments_foreign'] = $account['investments'];
                $account['investments'] *= $rate;

                return $account;
            });

        return response()
            ->json(
                [
                    'result' => 'success',
                    'accountBalanceData' => $accounts,
                    'account' => $accountEntity,
                ],
                Response::HTTP_OK
            );
    }

    /**
     * Recalculate an account's monthly summary
     *
     * Triggers the background job that updates the monthly summary for the given account entity.
     *
     * @throws AuthorizationException
     */
    #[Authorize('update', 'accountEntity')]
    public function recalculateMonthlySummary(AccountEntity $accountEntity): JsonResponse
    {
        // Check if the account entity is an account
        if ($accountEntity->config_type !== 'account') {
            return response()
                ->json(
                    [
                        'message' => __('This account entity is not an account.'),
                    ],
                    Response::HTTP_BAD_REQUEST
                );
        }

        // TODO: prevent the job from running if there is already a job running for this account entity

        // Dispatch the job to update all types of monthly summaries using the related command
        Artisan::call('app:cache:account-monthly-summaries', [
            'accountEntityId' => $accountEntity->id,
        ]);

        return response()
            ->json(
                [
                    'message' => __('The monthly summary for this account is being updated.'),
                ],
                Response::HTTP_ACCEPTED
            );
    }

    /**
     * Set or clear an account's cash band
     *
     * Stores the minimum (buffer to keep) and maximum (level above which money can be invested) balance
     * the cash plan checks the account against, in the account's currency. Both null clears it.
     * Setting a band also needs the `currency_id` and `credit_line` mode it was entered for, and
     * gives a 409 if the account has changed since.
     *
     * @throws AuthorizationException
     */
    #[Authorize('update', 'accountEntity')]
    public function patchCashBand(CashBandRequest $request, AccountEntity $accountEntity): JsonResponse
    {
        if ($accountEntity->config_type !== 'account') {
            return response()->json(['message' => __('This account entity is not an account.')], Response::HTTP_BAD_REQUEST);
        }

        // Locked, so the account's currency and mode can't change between the check and the write
        $account = DB::transaction(function () use ($request, $accountEntity): ?Account {
            $account = Account::query()->lockForUpdate()->findOrFail($accountEntity->config_id);

            if ($request->validated('min') !== null && (
                !$account->isCashPlanIncluded()
                || $account->isCashPlanCreditLine() !== $request->boolean('credit_line')
                || $account->currency_id !== (int) $request->validated('currency_id')
            )) {
                return null;
            }

            $account->update([
                'cash_band_min' => $request->validated('min'),
                'cash_band_max' => $request->validated('max'),
            ]);

            return $account;
        });

        if ($account === null) {
            return response()->json([
                'message' => __('The currency or the cash plan settings of the account have changed. Reload the cash plan and try again.'),
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'min' => $account->cash_band_min?->getAmount()->toFloat(),
            'max' => $account->cash_band_max?->getAmount()->toFloat(),
        ]);
    }
}
