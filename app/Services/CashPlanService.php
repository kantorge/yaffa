<?php

namespace App\Services;

use App\Http\Traits\CurrencyTrait;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\Budget;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * The cash plan: per active account and month, the forecast split into recorded, income, expense,
 * investment, transfers and a share of the budgets without an account, with the projected balance
 * and a gap or safe-to-invest verdict. Read-only; returns plain arrays.
 *
 * Every figure comes from CashflowService, so it never contradicts the cash flow report: the
 * `total` block is the cash flow report's own all-accounts figures, and an account's `net` minus
 * `allocated` is the cash flow report's figure for that account.
 * See .ai/docs/specifications/cash-plan/specification.md.
 */
class CashPlanService
{
    use CurrencyTrait;

    /** Months of history the allocation shares are taken from */
    private const int SHARE_WINDOW_MONTHS = 12;

    private const array LINES = ['recorded', 'income', 'expense', 'investment', 'transfers'];

    public function __construct(
        private readonly CashflowService $cashflowService,
        private readonly BudgetService $budgetService,
        private readonly CashBandService $cashBandService,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the user has no base currency
     */
    public function run(User $user, int $months): array
    {
        $baseCurrency = $this->getBaseCurrency($user->id)
            ?? throw new InvalidArgumentException('The user has no base currency.');
        $ratesMap = $this->allCurrencyRatesByMonth($user->id);

        $from = Carbon::now()->startOfMonth();
        $to = $from->copy()->addMonths($months - 1)->endOfMonth();
        if ($user->end_date->lt($to)) {
            $to = Carbon::parse($user->end_date)->endOfMonth();
        }
        $monthKeys = $to->lt($from) ? [] : array_map(
            fn ($month) => $month->format('Y-m-d'),
            iterator_to_array(CarbonPeriod::create($from, '1 month', $to->copy()->startOfMonth()))
        );

        $cashflow = $this->cashflowService->monthlyRows($user, null, true, true);

        /** @var \Illuminate\Database\Eloquent\Collection<int, AccountEntity> $accounts */
        $accounts = $user->accounts()->active()->with('config.currency')->orderBy('name')->get()->keyBy('id');

        // Latest rate of each account's currency to the base currency (1 when missing, as in cash flow)
        $missingRates = [];
        $latestRate = [];
        foreach ($accounts as $id => $account) {
            $rate = $this->getLatestRateFromMap($this->currencyOf($account)->id, Carbon::now(), $ratesMap, $baseCurrency->id);
            if ($rate === null && $this->currencyOf($account)->id !== $baseCurrency->id) {
                $missingRates[$this->currencyOf($account)->id] = true;
            }
            $latestRate[$id] = BigDecimal::of($rate ?? '1');
        }

        [$allocatedBase, $notAssigned, $allocation] = $this->allocate($user, $from, $to, $monthKeys, $accounts);

        $lines = $this->linesByAccount($cashflow['rows'], $accounts, $monthKeys);

        $totalSafe = BigDecimal::zero();
        $totalGap = BigDecimal::zero();
        $accountsOutput = [];
        foreach ($accounts as $id => $account) {
            $balance = $lines[$id]['opening'];
            $low = null;
            $monthsOutput = [];
            foreach ($monthKeys as $month) {
                $line = $lines[$id]['months'][$month];
                $allocBase = $allocatedBase[$id][$month] ?? BigDecimal::zero();
                $allocated = $allocBase->dividedBy($latestRate[$id], 10, RoundingMode::HalfUp);
                $netOperating = $line['income']->plus($line['expense'])->plus($line['investment'])->plus($allocated);
                $net = $line['recorded']->plus($netOperating)->plus($line['transfers']);
                $balance = $balance->plus($net);
                if ($low === null || $balance->isLessThan($low['amount'])) {
                    $low = ['amount' => $balance, 'month' => $month];
                }

                $monthsOutput[] = [
                    'month' => $month,
                    ...array_map($this->round(...), array_intersect_key($line, array_flip(self::LINES))),
                    'allocated' => $this->round($allocated),
                    'net_operating' => $this->round($netOperating),
                    'net' => $this->round($net),
                    'balance_end' => $this->round($balance),
                    'net_base' => $this->round($line['base']->plus($allocBase)),
                    'allocated_base' => $this->round($allocBase),
                ];
            }

            $band = $this->band($account, $lines[$id]['opening'], $from);
            $verdict = null;
            if ($low !== null) {
                $buffer = $band['min'] ?? $band['proposed_min'] ?? BigDecimal::zero();
                $max = $band['max'] ?? $band['proposed_max'];
                $isGap = $low['amount']->isLessThan($buffer);
                $amount = $isGap ? $buffer->minus($low['amount']) : $low['amount']->minus($buffer);
                $idle = $max !== null && $lines[$id]['opening']->isGreaterThan($max);
                $verdict = [
                    'type' => $isGap ? 'gap' : 'safe_to_invest',
                    'amount' => $this->round($amount),
                    'month' => $low['month'],
                    'idle' => $idle,
                    'provisional' => $band['min'] === null,
                ];
                $amountBase = $amount->multipliedBy($latestRate[$id]);
                $isGap ? $totalGap = $totalGap->plus($amountBase) : $totalSafe = $totalSafe->plus($amountBase);
            }

            $currency = $this->currencyOf($account);
            $accountsOutput[] = [
                'id' => $id,
                'name' => $account->name,
                'currency' => ['id' => $currency->id, 'iso_code' => $currency->iso_code],
                'current_balance' => $this->round($lines[$id]['opening']),
                'months' => $monthsOutput,
                'band' => array_map(fn ($value) => $value instanceof BigDecimal ? $this->round($value) : $value, [
                    'min' => $band['min'],
                    'max' => $band['max'],
                    'proposed_min' => $band['proposed_min'],
                    'proposed_max' => $band['proposed_max'],
                    'outdated' => $band['outdated'],
                    'proposal_reason' => $band['proposal_reason'],
                ]),
                'verdict' => $verdict,
            ];
        }

        $knownMissing = array_column($cashflow['currenciesWithoutRates'], 'id');
        $extraMissing = array_diff(array_keys($missingRates), $knownMissing);

        return [
            'run' => [
                'computed_at' => Carbon::now()->toIso8601String(),
                'horizon' => ['from' => $monthKeys[0] ?? null, 'to' => $monthKeys[count($monthKeys) - 1] ?? null],
                'base_currency' => ['id' => $baseCurrency->id, 'iso_code' => $baseCurrency->iso_code],
                'currencies_without_rates' => [
                    ...$cashflow['currenciesWithoutRates'],
                    ...$this->getMissingRateCurrencies(array_values($extraMissing)),
                ],
            ],
            'accounts' => $accountsOutput,
            'not_assigned' => [
                'months' => array_map(fn (string $month) => ['month' => $month, 'amount' => $this->round($notAssigned[$month])], $monthKeys),
            ],
            'allocation' => $allocation,
            'total' => [
                'months' => $this->totalMonths($cashflow['months'], $monthKeys),
                'safe_to_invest' => $this->round($totalSafe),
                'gap' => $this->round($totalGap),
            ],
        ];
    }

    /**
     * The account's stored band and the band proposed from its history.
     *
     * @return array{min: ?BigDecimal, max: ?BigDecimal, proposed_min: ?BigDecimal, proposed_max: ?BigDecimal, outdated: bool, proposal_reason: ?string}
     */
    private function band(AccountEntity $account, BigDecimal $balanceAtMonthStart, Carbon $currentMonth): array
    {
        /** @var Account $config */
        $config = $account->config;
        $min = $config->cash_band_min?->getAmount();
        $max = $config->cash_band_max?->getAmount();
        $proposal = $this->cashBandService->proposal($account, $balanceAtMonthStart, $currentMonth);

        $tolerance = (string) config('yaffa.cash_plan.tolerance');
        $differs = fn (BigDecimal $stored, BigDecimal $proposed) => $stored->minus($proposed)->abs()
            ->isGreaterThan($proposed->abs()->multipliedBy($tolerance));

        return [
            'min' => $min,
            'max' => $max,
            'proposed_min' => $proposal['min'],
            'proposed_max' => $proposal['max'],
            'outdated' => $min !== null && $max !== null && $proposal['min'] !== null
                && ($differs($min, $proposal['min']) || $differs($max, $proposal['max'])),
            'proposal_reason' => $proposal['reason'],
        ];
    }

    /**
     * Each account's rows of the cash flow report, in its own currency: what was recorded before
     * the horizon (`opening`) and the horizon's months by line, plus their base-currency sum.
     *
     * @param array<int, array<string, mixed>> $rows CashflowService::monthlyRows(..., true)['rows']
     * @param iterable<int, AccountEntity> $accounts
     * @param string[] $monthKeys
     * @return array<int, array{opening: BigDecimal, months: array<string, array<string, BigDecimal>>}>
     */
    private function linesByAccount(array $rows, iterable $accounts, array $monthKeys): array
    {
        $emptyMonth = array_fill_keys([...self::LINES, 'base'], BigDecimal::zero());
        $lines = [];
        foreach ($accounts as $id => $account) {
            $lines[$id] = ['opening' => BigDecimal::zero(), 'months' => array_fill_keys($monthKeys, $emptyMonth)];
        }

        $horizonStart = $monthKeys[0] ?? null;
        foreach ($rows as $row) {
            $id = $row['account_entity_id'];
            if ($row['transaction_type'] !== 'account_balance' || !isset($lines[$id])) {
                continue;
            }

            if ($horizonStart === null || $row['month'] < $horizonStart) {
                $lines[$id]['opening'] = $lines[$id]['opening']->plus($row['amount']);
                continue;
            }
            if (!isset($lines[$id]['months'][$row['month']])) {
                // Beyond the horizon
                continue;
            }

            $line = match (true) {
                $row['data_type'] === 'fact' => 'recorded',
                $row['flow'] === 'transfer' => 'transfers',
                // Rows stored before the flow column existed, until the summaries are rebuilt
                $row['flow'] === null => $row['amount']->isNegative() ? 'expense' : 'income',
                default => $row['flow'],
            };
            $month = &$lines[$id]['months'][$row['month']];
            $month[$line] = $month[$line]->plus($row['amount']);
            $month['base'] = $month['base']->plus($row['amount_base']);
            unset($month);
        }

        return $lines;
    }

    /**
     * Split each category's budgets without an account across accounts by the accounts' share of
     * the actuals those budgets covered over the last complete months. A category without such
     * actuals goes to "not assigned". The split is exact: the last account takes the rounding
     * remainder, so allocated plus not assigned equals the budget rows without an account.
     *
     * @param string[] $monthKeys
     * @param \Illuminate\Database\Eloquent\Collection<int, AccountEntity> $accounts
     * @return array{0: array<int, array<string, BigDecimal>>, 1: array<string, BigDecimal>, 2: array<int, array<string, mixed>>}
     */
    private function allocate(User $user, Carbon $from, Carbon $to, array $monthKeys, $accounts): array
    {
        $notAssigned = array_fill_keys($monthKeys, BigDecimal::zero());
        $budgetsByCategory = Budget::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->whereNull('account_id')
            ->with('category')
            ->get()
            ->groupBy('category_id');
        if ($budgetsByCategory->isEmpty() || $monthKeys === []) {
            return [[], $notAssigned, []];
        }

        $consumption = $this->budgetService->currentMonthConsumption($user);
        $windowStart = $from->copy()->subMonths(self::SHARE_WINDOW_MONTHS);
        $covered = $this->budgetService->coveredActuals($user, $windowStart, $from->copy()->subDay(), $accounts->keys()->all());

        $allocatedBase = [];
        $allocation = [];
        foreach ($budgetsByCategory as $categoryId => $budgets) {
            $amounts = array_fill_keys($monthKeys, BigDecimal::zero());
            foreach ($budgets as $budget) {
                foreach ($this->budgetService->monthlyAmounts($budget, $from, $to, $consumption) as $month => $amount) {
                    if (isset($amounts[$month])) {
                        $amounts[$month] = $amounts[$month]->plus($amount);
                    }
                }
            }

            $categoryName = $budgets->first()->category->full_name;
            $pool = array_filter($covered[$categoryId] ?? [], fn (BigDecimal $amount) => $amount->isPositive());
            ksort($pool);
            $poolTotal = BigDecimal::sum(BigDecimal::zero(), ...array_values($pool));

            if ($poolTotal->isZero()) {
                foreach ($amounts as $month => $amount) {
                    $notAssigned[$month] = $notAssigned[$month]->plus($amount);
                }
                $allocation[] = ['category_id' => $categoryId, 'category_name' => $categoryName, 'account_id' => null, 'share' => 1.0];
                continue;
            }

            $lastAccountId = array_key_last($pool);
            foreach ($amounts as $month => $amount) {
                $remaining = $amount;
                foreach ($pool as $accountId => $accountActuals) {
                    $part = $accountId === $lastAccountId
                        ? $remaining
                        : $amount->multipliedBy($accountActuals)->dividedBy($poolTotal, 10, RoundingMode::HalfUp);
                    $remaining = $remaining->minus($part);
                    $allocatedBase[$accountId][$month] = ($allocatedBase[$accountId][$month] ?? BigDecimal::zero())->plus($part);
                }
            }

            foreach ($pool as $accountId => $accountActuals) {
                $allocation[] = [
                    'category_id' => $categoryId,
                    'category_name' => $categoryName,
                    'account_id' => $accountId,
                    'share' => $accountActuals->dividedBy($poolTotal, 4, RoundingMode::HalfUp)->toFloat(),
                ];
            }
        }

        return [$allocatedBase, $notAssigned, $allocation];
    }

    /**
     * The cash flow report's all-accounts figures for the horizon. Months after its last row
     * keep its last running total.
     *
     * @param array<string, array<string, mixed>> $cashflowMonths
     * @param string[] $monthKeys
     */
    private function totalMonths(array $cashflowMonths, array $monthKeys): array
    {
        $last = BigDecimal::zero();
        foreach ($cashflowMonths as $month => $row) {
            if ($month >= ($monthKeys[0] ?? '')) {
                break;
            }
            $last = $row['account_balance_running_total'];
        }

        return array_map(function (string $month) use ($cashflowMonths, &$last) {
            $row = $cashflowMonths[$month] ?? null;
            $last = $row['account_balance_running_total'] ?? $last;

            return [
                'month' => $month,
                'net' => $this->round($row['account_balance'] ?? BigDecimal::zero()),
                'balance_end' => $this->round($last),
            ];
        }, $monthKeys);
    }

    private function currencyOf(AccountEntity $account): \App\Models\Currency
    {
        /** @var Account $config */
        $config = $account->config;

        return $config->currency;
    }

    private function round(BigDecimal $amount): float
    {
        return $amount->toScale(2, RoundingMode::HalfUp)->toFloat();
    }
}
