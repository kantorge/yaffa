<?php

namespace App\Services;

use App\Http\Traits\CurrencyTrait;
use App\Models\Account;
use App\Models\AccountEntity;
use App\Models\AccountMonthlySummary;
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
 * and a verdict: below, within or above the band. Read-only; returns plain arrays.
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
    public function run(User $user, int $months, string $bias = 'neutral'): array
    {
        $baseCurrency = $this->getBaseCurrency($user->id)
            ?? throw new InvalidArgumentException('The user has no base currency.');
        // Read once for the whole plan, so every conversion uses the same rates
        $ratesMap = $this->allCurrencyRatesByMonth($user->id);

        $from = Carbon::now()->startOfMonth();
        $to = $from->copy()->addMonths($months - 1)->endOfMonth();
        // The exact date, as in the summary job: a budget due later that month is not in the summaries
        if ($user->end_date->lt($to)) {
            $to = Carbon::parse($user->end_date);
        }
        $monthKeys = $to->lt($from) ? [] : array_map(
            fn ($month) => $month->format('Y-m-d'),
            iterator_to_array(CarbonPeriod::create($from, '1 month', $to->copy()->startOfMonth()))
        );

        $cashflow = $this->cashflowService->monthlyRows($user, null, true, true, $ratesMap);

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

        [$allocatedBase, $notAssigned, $allocation] = $this->allocate($user, $from, $to, $monthKeys, $accounts, $cashflow['rows'], $ratesMap);
        $allocatedOutput = $this->roundedAllocation($allocatedBase, $notAssigned);

        $historyKeys = array_map(
            fn (int $i) => $from->copy()->subMonths(self::SHARE_WINDOW_MONTHS - $i)->format('Y-m-d'),
            range(0, self::SHARE_WINDOW_MONTHS - 1)
        );
        $lines = $this->linesByAccount($cashflow['rows'], $accounts, $from->format('Y-m-d'), $monthKeys, $historyKeys);

        // One month of an account, the same shape for past and forecast months. $balance is advanced
        // by the month's net.
        $monthRow = function (string $month, array $line, float $allocBase, BigDecimal $allocated, BigDecimal &$balance): array {
            $netOperating = $line['income']->plus($line['expense'])->plus($line['investment'])->plus($allocated);
            $net = $netOperating->plus($line['transfers']);
            $balance = $balance->plus($net);

            return [
                'month' => $month,
                ...array_map($this->round(...), array_intersect_key($line, array_flip(self::LINES))),
                'allocated' => $this->round($allocated),
                'net_operating' => $this->round($netOperating),
                'net' => $this->round($net),
                'balance_end' => $this->round($balance),
                'net_base' => round($this->round($line['base']) + $allocBase, 2),
                'allocated_base' => $allocBase,
            ];
        };

        $totalSafe = BigDecimal::zero();
        $totalGap = BigDecimal::zero();
        $accountsOutput = [];
        foreach ($accounts as $id => $account) {
            // The recorded months before this one, from the first month with activity. Allocation is
            // forecast-only: past spending is in the recorded lines.
            $pastKeys = array_values(array_filter(
                $historyKeys,
                fn (string $month) => $lines[$id]['first_month'] !== null && $month >= $lines[$id]['first_month']
            ));
            $pastNet = BigDecimal::zero();
            foreach ($pastKeys as $month) {
                $line = $lines[$id]['history'][$month];
                $pastNet = $pastNet->plus($line['income'])->plus($line['expense'])->plus($line['investment'])->plus($line['transfers']);
            }
            $pastBalance = $lines[$id]['opening']->minus($pastNet);
            $historyOutput = [];
            foreach ($pastKeys as $month) {
                $historyOutput[] = $monthRow($month, $lines[$id]['history'][$month], 0.0, BigDecimal::zero(), $pastBalance);
            }

            $balance = $lines[$id]['opening'];
            $low = null;
            $endBalances = [];
            $monthsOutput = [];
            foreach ($monthKeys as $month) {
                $allocBase = $allocatedBase[$id][$month] ?? BigDecimal::zero();
                $allocated = $allocBase->dividedBy($latestRate[$id], 10, RoundingMode::HalfUp);
                $monthsOutput[] = $monthRow($month, $lines[$id]['months'][$month], $allocatedOutput[$id][$month] ?? 0.0, $allocated, $balance);
                $endBalances[$month] = $balance;
                if ($low === null || $balance->isLessThan($low['amount'])) {
                    $low = ['amount' => $balance, 'month' => $month];
                }
            }

            /** @var Account $config */
            $config = $account->config;
            $included = $config->isCashPlanIncluded();
            $creditLine = $config->isCashPlanCreditLine();
            // Not reviewed: no band, no verdict, nothing in the totals. The account stays in the
            // months, the history, the chart and the allocation shares.
            $band = $included ? $this->band($account, $lines[$id]['opening'], $from, $bias) : null;
            $verdict = null;
            if ($band !== null && $low !== null) {
                // For a credit line the buffer is the (negative) limit
                $buffer = $band['min'] ?? $band['proposed_min'] ?? BigDecimal::zero();
                // Without a band or a proposal, everything above the buffer is above the band
                $max = $band['max'] ?? $band['proposed_max'] ?? $buffer;
                $isGap = $low['amount']->isLessThan($buffer);
                // A credit line holds no money to invest
                $isSafe = !$creditLine && $low['amount']->isGreaterThan($max);
                // Shortfall below the buffer, excess above the maximum, or the headroom above the buffer
                $amount = match (true) {
                    $isGap => $buffer->minus($low['amount']),
                    $isSafe => $low['amount']->minus($max),
                    default => $low['amount']->minus($buffer),
                };
                // The deadline is the first month below the buffer; the amount is the deepest shortfall
                $first = null;
                $belowZero = null;
                if ($isGap) {
                    foreach ($endBalances as $month => $end) {
                        if ($first === null && $end->isLessThan($buffer)) {
                            $first = ['month' => $month, 'amount' => $buffer->minus($end)];
                        }
                        if ($belowZero === null && $end->isNegative()) {
                            $belowZero = $month;
                        }
                    }
                }
                // How far each month is below the buffer (< 0) or what is free in it (> 0). Money is only free
                // if no later month needs it, so the excess is that of the lowest balance from this month on.
                $lowFromHere = null;
                $levels = [];
                foreach (array_reverse($endBalances, true) as $month => $end) {
                    $lowFromHere = $lowFromHere === null ? $end : BigDecimal::min($lowFromHere, $end);
                    $levels[$month] = (match (true) {
                        $end->isLessThan($buffer) => $end->minus($buffer),
                        !$creditLine && $lowFromHere->isGreaterThan($max) => $lowFromHere->minus($max),
                        default => BigDecimal::zero(),
                    })->toScale(2, RoundingMode::HalfUp);
                }
                // Only what each month adds to the months before it, so the amounts can be summed: a top-up
                // or an investment also moves every later month. The excess never falls, and is 0 while a
                // gap is still ahead, so all top-ups come before the first investment. On purpose, a top-up
                // is not offered back once the account recovers: the suggestion errs on the safe side.
                $toppedUp = BigDecimal::zero();
                $invested = BigDecimal::zero();
                $gapOrInvest = [];
                foreach (array_reverse($levels, true) as $month => $level) {
                    $gapOrInvest[$month] = $this->round($level->isNegative()
                        ? BigDecimal::min(BigDecimal::zero(), $level->minus($toppedUp))
                        : $level->minus($invested));
                    $toppedUp = BigDecimal::min($toppedUp, $level);
                    $invested = BigDecimal::max($invested, $level);
                }
                $provisional = $band['min'] === null;
                $verdict = [
                    'type' => match (true) {
                        $isGap => 'gap',
                        $isSafe => 'safe_to_invest',
                        $creditLine => 'within_limit',
                        default => 'within_band',
                    },
                    'amount' => $this->round($amount),
                    'month' => $low['month'],
                    'first_month' => $first['month'] ?? null,
                    'first_amount' => $first !== null ? $this->round($first['amount']) : null,
                    'below_zero_month' => $belowZero,
                    'buffer' => $this->round($buffer),
                    'provisional' => $provisional,
                    'gap_or_invest' => $gapOrInvest,
                ];

                if ($isGap) {
                    // A shortfall against a proposed buffer is a guess, so only the part below zero
                    // counts until a band is stored. A credit line is normally below zero, so a
                    // proposed limit counts nothing.
                    $counted = match (true) {
                        !$provisional => $amount,
                        $creditLine => BigDecimal::zero(),
                        default => BigDecimal::max(BigDecimal::zero(), $low['amount']->negated()),
                    };
                    $totalGap = $totalGap->plus($counted->multipliedBy($latestRate[$id]));
                } elseif ($isSafe) {
                    $totalSafe = $totalSafe->plus($amount->multipliedBy($latestRate[$id]));
                }
            }

            $currency = $this->currencyOf($account);
            $accountsOutput[] = [
                'id' => $id,
                'name' => $account->name,
                'currency' => $this->currencyPayload($currency),
                'current_balance' => $this->round($lines[$id]['opening']),
                'months' => $monthsOutput,
                'history' => $historyOutput,
                'plan' => ['included' => $included, 'credit_line' => $creditLine],
                'band' => $band === null ? null : array_map(fn ($value) => $value instanceof BigDecimal ? $this->round($value) : $value, $band),
                'verdict' => $verdict,
            ];
        }

        $knownMissing = array_column($cashflow['currenciesWithoutRates'], 'id');
        $extraMissing = array_diff(array_keys($missingRates), $knownMissing);

        return [
            'run' => [
                'computed_at' => Carbon::now()->toIso8601String(),
                'horizon' => ['from' => $monthKeys[0] ?? null, 'to' => $monthKeys[count($monthKeys) - 1] ?? null],
                'base_currency' => $this->currencyPayload($baseCurrency),
                'bias' => $bias,
                'summaries_outdated' => $this->summariesOutdated($user),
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
     * @return array{min: ?BigDecimal, max: ?BigDecimal, proposed_min: ?BigDecimal, proposed_max: ?BigDecimal, proposal_reason: ?string}
     */
    private function band(AccountEntity $account, BigDecimal $balanceAtMonthStart, Carbon $currentMonth, string $bias): array
    {
        /** @var Account $config */
        $config = $account->config;
        $min = $config->cash_band_min?->getAmount();
        $max = $config->cash_band_max?->getAmount();
        $proposal = $this->cashBandService->proposal($account, $balanceAtMonthStart, $currentMonth, $bias);

        return [
            'min' => $min,
            'max' => $max,
            'proposed_min' => $proposal['min'],
            'proposed_max' => $proposal['max'],
            'proposal_reason' => $proposal['reason'],
        ];
    }

    /**
     * Each account's rows of the cash flow report, in its own currency: what was recorded before
     * the horizon (`opening`), the horizon's months by line, the months of the history window by
     * line (recorded only), the first month with recorded activity and the base-currency sum of
     * every month's rows. `recorded` is informational: the part of a month that is already
     * recorded as transactions. It is included in the flow lines, not added to them.
     *
     * @param array<int, array<string, mixed>> $rows CashflowService::monthlyRows(..., true)['rows']
     * @param iterable<int, AccountEntity> $accounts
     * @param string $currentMonth the first month that is not past, also when the horizon is empty
     * @param string[] $monthKeys
     * @param string[] $historyKeys
     * @return array<int, array{opening: BigDecimal, first_month: ?string, months: array<string, array<string, BigDecimal>>, history: array<string, array<string, BigDecimal>>}>
     */
    private function linesByAccount(array $rows, iterable $accounts, string $currentMonth, array $monthKeys, array $historyKeys): array
    {
        $emptyMonth = array_fill_keys([...self::LINES, 'base'], BigDecimal::zero());
        $lines = [];
        foreach ($accounts as $id => $account) {
            $lines[$id] = [
                'opening' => BigDecimal::zero(),
                'first_month' => null,
                'months' => array_fill_keys($monthKeys, $emptyMonth),
                'history' => array_fill_keys($historyKeys, $emptyMonth),
            ];
        }

        foreach ($rows as $row) {
            $id = $row['account_entity_id'];
            if ($row['transaction_type'] !== 'account_balance' || !isset($lines[$id])) {
                continue;
            }

            $isFact = $row['data_type'] === 'fact';
            $isPast = $row['month'] < $currentMonth;
            if ($isPast) {
                $lines[$id]['opening'] = $lines[$id]['opening']->plus($row['amount']);
            }
            // Fact rows without a flow: the opening balance, or rows stored before the flow column existed
            if ($isFact && $row['flow'] !== null && ($lines[$id]['first_month'] === null || $row['month'] < $lines[$id]['first_month'])) {
                $lines[$id]['first_month'] = $row['month'];
            }

            if ($isPast) {
                if (!$isFact || $row['flow'] === null || !isset($lines[$id]['history'][$row['month']])) {
                    continue;
                }
                $bucket = &$lines[$id]['history'][$row['month']];
            } elseif (isset($lines[$id]['months'][$row['month']])) {
                $bucket = &$lines[$id]['months'][$row['month']];
            } else {
                // Beyond the horizon
                continue;
            }

            $line = match (true) {
                $row['flow'] === 'transfer' => 'transfers',
                // Rows stored before the flow column existed, until the summaries are rebuilt
                $row['flow'] === null => $row['amount']->isNegative() ? 'expense' : 'income',
                default => $row['flow'],
            };
            $bucket[$line] = $bucket[$line]->plus($row['amount']);
            $bucket['base'] = $bucket['base']->plus($row['amount_base']);
            if ($isFact) {
                $bucket['recorded'] = $bucket['recorded']->plus($row['amount']);
            }
            unset($bucket);
        }

        return $lines;
    }

    /**
     * True when stored summary rows predate the flow split: the cash plan would then have to
     * guess income or expense from the sign, and transfers would show up as income or expense.
     * The opening balance row legitimately has no flow, so an account counts only with more than one.
     */
    private function summariesOutdated(User $user): bool
    {
        $base = AccountMonthlySummary::query()->where('user_id', $user->id)->where('transaction_type', 'account_balance')->whereNull('flow');

        return (clone $base)->whereIn('data_type', ['forecast', 'budget'])->exists()
            || (clone $base)->where('data_type', 'fact')->whereNotNull('account_entity_id')
                ->select('account_entity_id')->groupBy('account_entity_id')->havingRaw('COUNT(*) > 1')->first() !== null;
    }

    /**
     * Split each category's budgets without an account across accounts by the accounts' share of
     * the actuals those budgets covered over the last complete months. A category without such
     * actuals goes to "not assigned".
     *
     * The amounts are those of the stored summary rows without an account, the same rows the total
     * comes from; the live budgets only say how they divide over the categories. So a budget edited
     * since the summaries were calculated can't make the accounts contradict the total. "Not
     * assigned" is what is left of the stored rows, so the split is exact.
     *
     * @param string[] $monthKeys
     * @param \Illuminate\Database\Eloquent\Collection<int, AccountEntity> $accounts
     * @param array<int, array<string, mixed>> $rows CashflowService::monthlyRows(..., true)['rows']
     * @param array<int, array<string, string>> $ratesMap
     * @return array{0: array<int, array<string, BigDecimal>>, 1: array<string, BigDecimal>, 2: array<int, array<string, mixed>>}
     */
    private function allocate(User $user, Carbon $from, Carbon $to, array $monthKeys, $accounts, array $rows, array $ratesMap): array
    {
        $notAssigned = array_fill_keys($monthKeys, BigDecimal::zero());
        $stored = [];
        foreach ($rows as $row) {
            if ($row['account_entity_id'] !== null || $row['data_type'] !== 'budget' || !isset($notAssigned[$row['month']])) {
                continue;
            }
            // Rows stored before the flow column existed go by sign, as in linesByAccount()
            $flow = $row['flow'] ?? ($row['amount']->isNegative() ? 'expense' : 'income');
            $stored[$flow][$row['month']] = ($stored[$flow][$row['month']] ?? BigDecimal::zero())->plus($row['amount_base']);
            $notAssigned[$row['month']] = $notAssigned[$row['month']]->plus($row['amount_base']);
        }

        $budgetsByCategory = Budget::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->whereNull('account_id')
            ->with('category.parent')
            ->get()
            ->groupBy('category_id');
        if ($budgetsByCategory->isEmpty() || $monthKeys === []) {
            return [[], $notAssigned, []];
        }

        $consumption = $this->budgetService->currentMonthConsumption($user, $ratesMap);
        $windowStart = $from->copy()->subMonths(self::SHARE_WINDOW_MONTHS);
        $covered = $this->budgetService->coveredActuals($user, $windowStart, $from->copy()->subDay(), $accounts->keys()->all(), $ratesMap);

        // The live amounts, per category and in total
        $live = [];
        $liveTotal = [];
        foreach ($budgetsByCategory as $categoryId => $budgets) {
            foreach ($budgets as $budget) {
                $flow = $budget->transaction_type->amountMultiplier() < 0 ? 'expense' : 'income';
                foreach ($this->budgetService->monthlyAmounts($budget, $from, $to, $consumption) as $month => $amount) {
                    $live[$categoryId][$flow][$month] = ($live[$categoryId][$flow][$month] ?? BigDecimal::zero())->plus($amount);
                    $liveTotal[$flow][$month] = ($liveTotal[$flow][$month] ?? BigDecimal::zero())->plus($amount);
                }
            }
        }

        $allocatedBase = [];
        $allocation = [];
        foreach ($budgetsByCategory as $categoryId => $budgets) {
            $categoryName = $budgets->first()->category->full_name;
            $pool = array_filter($covered[$categoryId] ?? [], fn (BigDecimal $amount) => $amount->isPositive());
            ksort($pool);
            $poolTotal = BigDecimal::sum(BigDecimal::zero(), ...array_values($pool));

            if ($poolTotal->isZero()) {
                $allocation[] = ['category_id' => $categoryId, 'category_name' => $categoryName, 'account_id' => null, 'share' => 1.0];
                continue;
            }

            // The category's part of the stored rows
            $amounts = [];
            foreach ($live[$categoryId] ?? [] as $flow => $liveAmounts) {
                foreach ($liveAmounts as $month => $amount) {
                    if (isset($stored[$flow][$month]) && !$liveTotal[$flow][$month]->isZero()) {
                        $amounts[$month] = ($amounts[$month] ?? BigDecimal::zero())
                            ->plus($stored[$flow][$month]->multipliedBy($amount)->dividedBy($liveTotal[$flow][$month], 10, RoundingMode::HalfUp));
                    }
                }
            }

            $lastAccountId = array_key_last($pool);
            foreach ($amounts as $month => $amount) {
                $notAssigned[$month] = $notAssigned[$month]->minus($amount);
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
     * The allocated amounts for the response, in cents. The last account of a month takes the
     * rounding difference, so with the rounded "not assigned" they add up to the rounded budget rows
     * without an account.
     *
     * @param array<int, array<string, BigDecimal>> $allocatedBase
     * @param array<string, BigDecimal> $notAssigned
     * @return array<int, array<string, float>>
     */
    private function roundedAllocation(array $allocatedBase, array $notAssigned): array
    {
        $result = [];
        foreach ($notAssigned as $month => $rest) {
            $parts = array_filter(array_map(fn (array $months) => $months[$month] ?? null, $allocatedBase));
            $last = array_key_last($parts);
            $remaining = BigDecimal::sum($rest, ...array_values($parts))->toScale(2, RoundingMode::HalfUp)
                ->minus($rest->toScale(2, RoundingMode::HalfUp));
            foreach ($parts as $id => $part) {
                $cents = $id === $last ? $remaining : $part->toScale(2, RoundingMode::HalfUp);
                $remaining = $remaining->minus($cents);
                $result[$id][$month] = $cents->toFloat();
            }
        }

        return $result;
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

    /** @return array{id: int, iso_code: string, generic_decimal_precision: ?int} */
    private function currencyPayload(\App\Models\Currency $currency): array
    {
        return $currency->only(['id', 'iso_code', 'generic_decimal_precision']);
    }

    private function round(BigDecimal $amount): float
    {
        return $amount->toScale(2, RoundingMode::HalfUp)->toFloat();
    }
}
