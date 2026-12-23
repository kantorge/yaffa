<?php

namespace App\Services;

use App\Http\Traits\CurrencyTrait;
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
     * @throws InvalidArgumentException when the user has no base currency
     */
    public function monthlyRows(User $user, ?int $accountEntityId, bool $withForecast, bool $byAccountAndFlow = false): array
    {
        // Get monthly average currency rate for all currencies
        $baseCurrency = $this->getBaseCurrency($user->id);
        if ($baseCurrency === null) {
            throw new InvalidArgumentException('The user has no base currency.');
        }
        $allRatesMap = $this->allCurrencyRatesByMonth($user->id);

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

        $monthlySummaries->each(function ($summary) use (&$compact, &$rows, &$currenciesWithMissingRates, &$debugRows, $baseCurrency, $allRatesMap, $byAccountAndFlow) {
            $month = $summary->date;

            // Calculate the amount in the base currency, using the currency rate closest to the given date.
            // If the account entity is missing (for generic budgets), the base currency is used.
            // When no rate is found for a currency/period, the amount falls back to a 1:1 conversion.
            $isBaseCurrency = $summary->currency_id === $baseCurrency->id;
            $rate = $this->getLatestRateFromMap(
                $summary->currency_id,
                Carbon::parse($summary->date),
                $allRatesMap,
                $baseCurrency->id
            );

            // Resolve the source month for the rate that was actually applied
            $debugRateSourceMonth = null;
            if (!$isBaseCurrency && $rate !== null && array_key_exists($summary->currency_id, $allRatesMap)) {
                foreach ($allRatesMap[$summary->currency_id] as $rateDate => $rateValue) {
                    if (Carbon::parse($rateDate)->lte(Carbon::parse($summary->date))) {
                        $debugRateSourceMonth = $rateDate;
                        break;
                    }
                }

                if ($debugRateSourceMonth === null) {
                    $debugRateSourceMonth = array_key_last($allRatesMap[$summary->currency_id]);
                }
            }

            // Track if this currency had no rate (fell back to 1:1)
            $isMissingRate = !$isBaseCurrency && $rate === null;
            if ($isMissingRate) {
                $currenciesWithMissingRates[$summary->currency_id] = true;
            }

            // Flag a stale rate when the source month is more than one month before the data month
            $isStaleRate = false;
            if ($debugRateSourceMonth !== null) {
                $monthsApart = (int) Carbon::parse($summary->date)->diffInMonths(Carbon::parse($debugRateSourceMonth));
                $isStaleRate = $monthsApart > 1;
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
}
