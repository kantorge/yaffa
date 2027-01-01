<?php

namespace App\Services;

use App\Http\Traits\CurrencyTrait;
use App\Models\Account;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The read path of the cash flow report: monthly account summaries, converted to the base
 * currency with the rate for their month, summed per month, with a running total.
 *
 * The single home of this conversion and running total, so other reports (the cash plan)
 * can't compute them differently. See .ai/docs/specifications/cash-plan/specification.md.
 */
class CashflowService
{
    use CurrencyTrait;

    /**
     * @return array{
     *     months: array<string, array{month: string, account_balance: BigDecimal, account_balance_running_total: BigDecimal, investment_value: BigDecimal}>,
     *     rows: array<int, array{month: string, account_entity_id: int|null, data_type: string, flow: string|null, transaction_type: string, amount: BigDecimal, amount_base: BigDecimal}>,
     *     currenciesWithoutRates: array<int, array<string, mixed>>,
     *     debug: array<int, array<string, mixed>>
     * }
     *
     * With $byAccountAndFlow, the summaries are also grouped by account, data type and flow, and
     * returned in `rows` with their amount in the account's currency and in the base currency.
     * `months` is the same either way: it sums the same rows with the same conversion.
     *
     * @param array<int, array<string, string>>|null $ratesMap allCurrencyRatesByMonth(), when the caller
     *     also converts with it: a second read of the shared cache can return newer rates
     *
     * @throws InvalidArgumentException when the user has no base currency
     */
    public function monthlyRows(User $user, ?int $accountEntityId, bool $withForecast, bool $byAccountAndFlow = false, ?array $ratesMap = null): array
    {
        // Get monthly average currency rate for all currencies
        $baseCurrency = $this->getBaseCurrency($user->id);
        if ($baseCurrency === null) {
            throw new InvalidArgumentException('The user has no base currency.');
        }
        $allRatesMap = $ratesMap ?? $this->allCurrencyRatesByMonth($user->id);

        // Get all monthly summaries for the user
        // We don't need the model capabilities, so we can use the query builder directly
        // This also allows us to group by date, types and currencies
        $monthlySummaries = DB::table('account_monthly_summaries')
            ->join(
                'account_entities',
                'account_monthly_summaries.account_entity_id',
                '=',
                'account_entities.id',
                // This ensures that we get budget summaries not associated with any account
                'left'
            )
            // At this point we assume that only accounts are provided
            ->join(
                'accounts',
                'account_entities.config_id',
                '=',
                'accounts.id',
                'left'
            )
            ->where('account_monthly_summaries.user_id', $user->id)
            ->when(
                !$withForecast,
                fn ($query) => $query->where('data_type', '=', 'fact')
            )
            // Optionally filter by account (using accountEntity)
            ->when(
                $accountEntityId,
                fn ($query) => $query->where('account_entity_id', '=', $accountEntityId)
            )
            ->select(
                'date',
                'transaction_type',
            )
            ->selectRaw('CAST(COALESCE(accounts.currency_id, ?) AS SIGNED) AS currency_id', [$baseCurrency->id])
            ->selectRaw('SUM(amount) AS amount')
            ->groupBy([
                'date',
                'transaction_type',
                'currency_id'
            ])
            ->when(
                $byAccountAndFlow,
                fn ($query) => $query
                    ->addSelect('account_monthly_summaries.account_entity_id', 'account_monthly_summaries.data_type', 'account_monthly_summaries.flow')
                    ->groupBy('account_monthly_summaries.account_entity_id', 'account_monthly_summaries.data_type', 'account_monthly_summaries.flow')
            )
            ->get();

        // Group monthly summaries by month, and get all relevant details
        // Track which currencies had missing rates (fell back to 1:1)
        $currenciesWithMissingRates = [];
        $debugRows = [];
        $compact = [];
        $rows = [];

        // Pre-seed every month in the presented range with zero values, so a month with no
        // underlying summary rows (e.g. zero net change that month) still appears in chartData
        // as a zero-value point instead of being skipped entirely.
        if ($monthlySummaries->isNotEmpty()) {
            $period = CarbonPeriod::create($monthlySummaries->min('date'), '1 month', $monthlySummaries->max('date'));
            foreach ($period as $month) {
                $key = $month->format('Y-m-d');
                $compact[$key] = [
                    'month' => $key,
                    'account_balance' => BigDecimal::zero(),
                    'account_balance_running_total' => BigDecimal::zero(),
                    'investment_value' => BigDecimal::zero(),
                ];
            }
        }

        // The lookup walks the currency's rates and parses their dates, so do it once per currency
        // and month, however many accounts and flows share them.
        $rateCache = [];
        $rateFor = function (int $currencyId, string $date) use (&$rateCache, $baseCurrency, $allRatesMap): array {
            return $rateCache[$currencyId][$date] ??= $this->rateWithSource($currencyId, $date, $allRatesMap, $baseCurrency->id);
        };

        $monthlySummaries->each(function ($summary) use (&$compact, &$rows, &$currenciesWithMissingRates, &$debugRows, $baseCurrency, $rateFor, $byAccountAndFlow) {
            $month = $summary->date;

            // Calculate the amount in the base currency, using the currency rate closest to the given date.
            // If the account entity is missing (for generic budgets), the base currency is used.
            // When no rate is found for a currency/period, the amount falls back to a 1:1 conversion.
            $isBaseCurrency = $summary->currency_id === $baseCurrency->id;
            [$rate, $debugRateSourceMonth, $isStaleRate] = $rateFor($summary->currency_id, $summary->date);

            // Track if this currency had no rate (fell back to 1:1)
            $isMissingRate = !$isBaseCurrency && $rate === null;
            if ($isMissingRate) {
                $currenciesWithMissingRates[$summary->currency_id] = true;
            }

            // Flag a suspicious rate value (e.g. off by a factor of thousands due to wrong unit)
            $effectiveRate = $isBaseCurrency ? 1.0 : $rate;
            $isSuspiciousRate = !$isBaseCurrency && $effectiveRate !== null && ($effectiveRate < 0.0001 || $effectiveRate > 10000);

            // Accumulated exactly (BigDecimal) rather than via float +=, since this sums
            // across every summary row for the month/type - the same repeated-summation
            // drift pattern AMOUNT_COMPARISON_EPSILON was invented to tolerate (FR-1).
            // $effectiveRate is already an inexact monthly average, so multiplying by it
            // doesn't need to be exact - only the summation does.
            $amount = BigDecimal::of($summary->amount)->multipliedBy((string) ($effectiveRate ?? 1));

            // Based on the data_type and transaction_type, assign the amount to the correct field
            $compact[$month][$summary->transaction_type] = $compact[$month][$summary->transaction_type]->plus($amount);

            if ($byAccountAndFlow) {
                $rows[] = [
                    'month' => $month,
                    'account_entity_id' => $summary->account_entity_id === null ? null : (int) $summary->account_entity_id,
                    'data_type' => $summary->data_type,
                    'flow' => $summary->flow,
                    'transaction_type' => $summary->transaction_type,
                    'amount' => BigDecimal::of($summary->amount),
                    'amount_base' => $amount,
                ];

                // The debug rows are for the cash flow page's console only
                return;
            }

            // Collect per-row debug data for browser console inspection
            $flags = array_values(array_filter([
                $isMissingRate ? 'missing_rate' : null,
                $isStaleRate ? 'stale_rate' : null,
                $isSuspiciousRate ? 'suspicious_rate' : null,
            ]));

            $debugRows[] = [
                'month' => $summary->date,
                'transaction_type' => $summary->transaction_type,
                'currency_id' => $summary->currency_id,
                'raw_amount' => $summary->amount,
                'exchange_rate' => $effectiveRate,
                'rate_source_month' => $debugRateSourceMonth,
                'is_base_currency' => $isBaseCurrency,
                'converted_amount' => $amount->toFloat(),
                'flags' => $flags,
            ];
        });

        // Sort the compact array by month to help with the chart
        ksort($compact);

        // Calculate the running total for each month, for the account balance fact.
        // Accumulated exactly (BigDecimal) - a running total across every month in the
        // user's history is exactly the kind of long repeated-summation chain most prone to
        // float drift.
        $runningTotal = BigDecimal::zero();
        foreach ($compact as $month => $data) {
            $runningTotal = $runningTotal->plus($data['account_balance']);
            $compact[$month]['account_balance_running_total'] = $runningTotal;
        }

        // Enrich debug rows with currency ISO codes
        if (!empty($debugRows)) {
            $allCurrencies = $this->getAllCurrencies($user->id);
            foreach ($debugRows as &$row) {
                $currency = $allCurrencies->get($row['currency_id']);
                $row['currency_iso_code'] = $currency->iso_code ?? 'Unknown';
            }
            unset($row);
        }

        return [
            'months' => $compact,
            'rows' => $rows,
            // If there are currencies with missing rates, load their names for the warning message
            'currenciesWithoutRates' => $this->getMissingRateCurrencies($currenciesWithMissingRates),
            'debug' => $debugRows,
        ];
    }

    /**
     * The account's stored cash band in the base currency, or null unless both limits are stored.
     * Converted with the latest rate (1:1 when there is none), like the totals of the cash plan.
     *
     * @return array{min: BigDecimal, max: BigDecimal}|null
     */
    public function cashBand(User $user, int $accountEntityId): ?array
    {
        $account = $user->accounts()->with('config')->find($accountEntityId)?->config;
        if (
            !$account instanceof Account
            || !$account->isCashPlanIncluded()
            || $account->cash_band_min === null
            || $account->cash_band_max === null
        ) {
            return null;
        }

        $baseCurrency = $this->getBaseCurrency($user->id)
            ?? throw new InvalidArgumentException('The user has no base currency.');
        $rate = $this->getLatestRateFromMap(
            $account->currency_id,
            Carbon::now(),
            $this->allCurrencyRatesByMonth($user->id),
            $baseCurrency->id
        ) ?? '1';

        return [
            'min' => $account->cash_band_min->getAmount()->multipliedBy($rate),
            'max' => $account->cash_band_max->getAmount()->multipliedBy($rate),
        ];
    }

    /**
     * The rate the cash flow report applies to a currency in a month.
     *
     * @param array<int, array<string, string>> $allRatesMap
     * @return array{0: string|null, 1: string|null, 2: bool} the rate (null for the base currency or
     *     when there is none), the month it comes from, and whether that is more than a month earlier
     */
    private function rateWithSource(int $currencyId, string $date, array $allRatesMap, int $baseCurrencyId): array
    {
        $month = Carbon::parse($date);
        $rate = $this->getLatestRateFromMap($currencyId, $month, $allRatesMap, $baseCurrencyId);
        if ($rate === null) {
            return [null, null, false];
        }

        // Resolve the source month for the rate that was actually applied
        $sourceMonth = null;
        foreach ($allRatesMap[$currencyId] as $rateDate => $rateValue) {
            if (Carbon::parse($rateDate)->lte($month)) {
                $sourceMonth = $rateDate;
                break;
            }
        }
        $sourceMonth ??= array_key_last($allRatesMap[$currencyId]);

        return [$rate, $sourceMonth, (int) Carbon::parse($sourceMonth)->diffInMonths($month) > 1];
    }
}
