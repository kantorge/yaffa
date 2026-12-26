<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Proposes an account's cash band from its recorded history (see the cash plan spec, "Band proposal").
 * Read-only; the proposal is never stored automatically.
 *
 * - minimum: P90 of the monthly intra-month drawdown, i.e. the balance at the start of a month minus
 *   the lowest daily balance in it. It is what the account needs at the start of a month so that
 *   timing (rent on the 1st, salary on the 10th) never takes it below zero.
 * - maximum: the minimum plus the median monthly outflow.
 *
 * The bias works like the budget check's estimate: `conservative` keeps more cash (the worst month's
 * drawdown, a heavier month's outflow); `conservative_rounded` also rounds both up to two
 * significant digits.
 *
 * For a credit line (Account::isCashPlanCreditLine()) the band is [-limit, 0]: the limit is the same
 * percentile of the monthly deepest debt (the lowest end-of-day balance below zero), and the
 * maximum is 0.
 */
class CashBandService
{
    public const string REASON_INSUFFICIENT_HISTORY = 'insufficient_history';

    public const array BIASES = ['neutral', 'conservative', 'conservative_rounded'];

    /**
     * @param BigDecimal $balanceAtMonthStart the account's balance before the current month's transactions
     * @param string $bias one of self::BIASES
     * @return array{min: BigDecimal|null, max: BigDecimal|null, reason: string|null}
     */
    public function proposal(AccountEntity $account, BigDecimal $balanceAtMonthStart, Carbon $currentMonth, string $bias = 'neutral'): array
    {
        $none = ['min' => null, 'max' => null, 'reason' => self::REASON_INSUFFICIENT_HISTORY];

        $firstDate = $account->allTransactionDates()->min('date');
        if ($firstDate === null) {
            return $none;
        }
        $first = Carbon::parse($firstDate)->startOfMonth();
        $historyMonths = ($currentMonth->year - $first->year) * 12 + $currentMonth->month - $first->month;
        if ($historyMonths < config('yaffa.cash_plan.min_history_months')) {
            return $none;
        }

        $months = min($historyMonths, config('yaffa.cash_plan.window_months'));
        $windowStart = $currentMonth->copy()->subMonths($months);
        $days = $this->dailyMovements($account->id, $windowStart, $currentMonth);

        // Walk back from the current balance to the balance at the start of the window
        $balance = $balanceAtMonthStart;
        foreach ($days as $day) {
            $balance = $balance->minus($day['in'])->plus($day['out']);
        }

        $drawdowns = [];
        $debts = [];
        $outflows = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $windowStart->copy()->addMonths($i);
            $monthKey = $month->format('Y-m');
            $opening = $balance;
            $lowest = $balance;
            $outflow = BigDecimal::zero();
            foreach ($days as $date => $day) {
                if (!str_starts_with($date, $monthKey)) {
                    continue;
                }
                // ponytail: only end-of-day balances; the order within a day is unknown
                $balance = $balance->plus($day['in'])->minus($day['out']);
                if ($balance->isLessThan($lowest)) {
                    $lowest = $balance;
                }
                $outflow = $outflow->plus($day['out']);
            }
            $drawdowns[] = $opening->minus($lowest);
            $debts[] = BigDecimal::max(BigDecimal::zero(), $lowest->negated());
            $outflows[] = $outflow;
        }

        $conservative = $bias !== 'neutral';
        $percentile = (float) config($conservative
            ? 'yaffa.cash_plan.conservative_drawdown_percentile'
            : 'yaffa.cash_plan.drawdown_percentile');

        /** @var Account $config */
        $config = $account->config;
        if ($config->isCashPlanCreditLine()) {
            $limit = $this->percentile($debts, $percentile);

            return [
                'min' => ($bias === 'conservative_rounded' ? $this->roundUp($limit) : $limit)->negated(),
                'max' => BigDecimal::zero(),
                'reason' => null,
            ];
        }

        $min = $this->percentile($drawdowns, $percentile);
        $max = $min->plus($this->percentile($outflows, $conservative ? (float) config('yaffa.cash_plan.conservative_outflow_percentile') : 0.5));

        if ($bias === 'conservative_rounded') {
            // Both are rounded up from their exact values, so the maximum never ends up below the minimum
            $min = $this->roundUp($min);
            $max = $this->roundUp($max);
        }

        return ['min' => $min, 'max' => $max, 'reason' => null];
    }

    /**
     * Rounds up to two significant digits of the amount (1 234 -> 1 300; below 100: to the unit).
     */
    private function roundUp(BigDecimal $amount): BigDecimal
    {
        $digits = mb_strlen((string) $amount->abs()->toScale(0, RoundingMode::Down)->getUnscaledValue());
        $step = BigDecimal::of(10)->power(max($digits - 2, 0));

        return $amount->dividedBy($step, 0, RoundingMode::Up)->multipliedBy($step);
    }

    /**
     * Recorded money in and out of the account per day, in the account's currency.
     *
     * @return array<string, array{in: BigDecimal, out: BigDecimal}> keyed by Y-m-d, ascending
     */
    private function dailyMovements(int $accountId, Carbon $from, Carbon $to): array
    {
        $days = [];
        $add = function (string $date, string $direction, string|null $amount) use (&$days): void {
            $date = mb_substr($date, 0, 10);
            $days[$date] ??= ['in' => BigDecimal::zero(), 'out' => BigDecimal::zero()];
            $days[$date][$direction] = $days[$date][$direction]->plus($amount ?? '0');
        };

        $standard = fn (string $accountColumn, string $amountColumn) => DB::table('transactions')
            ->join('transaction_details_standard', 'transactions.config_id', '=', 'transaction_details_standard.id')
            ->where('config_type', 'standard')
            ->where('schedule', 0)
            ->where('date', '>=', $from)
            ->where('date', '<', $to)
            ->where("transaction_details_standard.{$accountColumn}", $accountId)
            ->groupBy('date')
            ->selectRaw("date, SUM(transaction_details_standard.{$amountColumn}) AS total")
            ->get();
        foreach ($standard('account_from_id', 'amount_from') as $row) {
            $add($row->date, 'out', $row->total);
        }
        foreach ($standard('account_to_id', 'amount_to') as $row) {
            $add($row->date, 'in', $row->total);
        }

        $investment = DB::table('transactions')
            ->join('transaction_details_investment', 'transactions.config_id', '=', 'transaction_details_investment.id')
            ->where('config_type', 'investment')
            ->where('schedule', 0)
            ->where('date', '>=', $from)
            ->where('date', '<', $to)
            ->where('transaction_details_investment.account_id', $accountId)
            ->groupBy('date')
            ->selectRaw('date, SUM(CASE WHEN cashflow_value < 0 THEN -cashflow_value ELSE 0 END) AS out_total, '
                . 'SUM(CASE WHEN cashflow_value > 0 THEN cashflow_value ELSE 0 END) AS in_total')
            ->get();
        foreach ($investment as $row) {
            $add($row->date, 'out', $row->out_total);
            $add($row->date, 'in', $row->in_total);
        }

        ksort($days);

        return $days;
    }

    /**
     * Nearest-rank percentile.
     *
     * @param BigDecimal[] $values
     */
    private function percentile(array $values, float $fraction): BigDecimal
    {
        usort($values, fn (BigDecimal $a, BigDecimal $b) => $a->compareTo($b));

        return $values[max(0, (int) ceil($fraction * count($values)) - 1)];
    }
}
