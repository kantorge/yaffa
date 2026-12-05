<?php

namespace App\Models;

use App\Models\Concerns\SerializesDatesWithOffset;
use App\Casts\RecurrenceCountCast;
use App\Models\Concerns\HasRecurrenceRule;
use App\Services\RecurrenceRuleService;
use Database\Factories\TransactionScheduleFactory;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Recurr\Exception\InvalidArgument;
use Recurr\Exception\InvalidWeekday;

/**
 * App\Models\TransactionSchedule
 *
 * @property int $id
 * @property int $transaction_id
 * @property Carbon $start_date
 * @property Carbon|null $next_date
 * @property Carbon|null $end_date virtual, decomposed from `rrule`
 * @property string $rrule RFC 5545 RRULE string - the only persisted recurrence-shape column
 * @property string $frequency virtual, decomposed from `rrule`
 * @property int $interval virtual, decomposed from `rrule`
 * @property string|null $by_day virtual, decomposed from `rrule`
 * @property int|null $by_month virtual, decomposed from `rrule`
 * @property int|null $count virtual, decomposed from `rrule`
 * @property int|null $days_before_month_end virtual, decomposed from `rrule`
 * @property bool $last_business_day_of_month virtual, decomposed from `rrule`
 * @property float|null $inflation
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $automatic_recording
 * @property bool $active
 * @property-read Transaction $transaction
 * @method static TransactionScheduleFactory factory(...$parameters)
 * @method static Builder|TransactionSchedule newModelQuery()
 * @method static Builder|TransactionSchedule newQuery()
 * @method static Builder|TransactionSchedule query()
 * @method static Builder|TransactionSchedule whereCreatedAt($value)
 * @method static Builder|TransactionSchedule whereId($value)
 * @method static Builder|TransactionSchedule whereInflation($value)
 * @method static Builder|TransactionSchedule whereNextDate($value)
 * @method static Builder|TransactionSchedule whereRrule($value)
 * @method static Builder|TransactionSchedule whereStartDate($value)
 * @method static Builder|TransactionSchedule whereTransactionId($value)
 * @method static Builder|TransactionSchedule whereUpdatedAt($value)
 * @mixin Eloquent
 * @method static Builder<static>|TransactionSchedule whereActive($value)
 * @method static Builder<static>|TransactionSchedule whereAutomaticRecording($value)
 * @mixin \Eloquent
 */
#[Fillable(
    'transaction_id',
    'start_date',
    'next_date',
    'end_date',
    'frequency',
    'count',
    'interval',
    'by_day',
    'by_month',
    'days_before_month_end',
    'last_business_day_of_month',
    'inflation',
    'automatic_recording',
)]
#[Hidden('transaction_id', 'rrule')]
#[Appends(
    'frequency',
    'interval',
    'count',
    'end_date',
    'by_day',
    'by_month',
    'days_before_month_end',
    'last_business_day_of_month',
)]
class TransactionSchedule extends Model
{
    use HasFactory;
    use HasRecurrenceRule;
    use SerializesDatesWithOffset;

    protected function casts(): array
    {
        return [
            'next_date' => 'date',
            'start_date' => 'date',
            'automatic_recording' => 'boolean',
            'active' => 'boolean',
            'count' => RecurrenceCountCast::class,
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    // Define closures for creating and updating a schedule, so that the active flag can be set
    protected static function booted(): void
    {
        static::creating(function (TransactionSchedule $schedule) {
            $schedule->active = $schedule->isActive();
        });

        static::updating(function (TransactionSchedule $schedule) {
            $schedule->active = $schedule->isActive();
        });
    }

    /**
     * @throws InvalidWeekday
     * @throws InvalidArgument
     * @throws Exception
     */
    public function getNextInstance()
    {
        if (!$this->next_date) {
            return null;
        }

        $recurrence = (new RecurrenceRuleService())->getOccurrencesAfter(
            $this->start_date,
            $this->effectiveRrule(),
            $this->next_date,
        );

        if ($recurrence->count() === 0) {
            return null;
        }

        return $recurrence->first()->getStart();
    }

    /**
     * Skip the next instance of this schedule, and return if it was successful.
     *
     * Locks and refreshes this row from the latest committed state first, so two
     * overlapping callers (e.g. a double-submitted "skip"/"enter" click, or automatic
     * recording racing a manual action on the same schedule) are serialized instead of
     * both computing the next occurrence from the same stale next_date - which would
     * silently lose one of the two advances.
     */
    public function skipNextInstance(): bool
    {
        return DB::transaction(function () {
            $this->setRawAttributes(
                static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail()->getAttributes(),
                true
            );

            try {
                $this->next_date = $this->getNextInstance();
            } catch (InvalidArgument|InvalidWeekday|Exception) {
                return false;
            }

            return $this->save();
        });
    }

    /**
     * Safety cap for catchUpToDate()'s loop. This is a defense-in-depth guard against a
     * pathological/malformed schedule looping excessively within a single web request,
     * not a realistic business limit.
     */
    private const int MAX_CATCH_UP_ITERATIONS = 10000;

    /**
     * Advance next_date repeatedly - reusing the same mechanism as skipNextInstance()
     * ($this->next_date = $this->getNextInstance()) - until it is either null (schedule
     * exhausted) or on/after $date (defaults to today). Persists with a single save() at
     * the end, so the active flag - recalculated by the existing static::updating hook via
     * isActive() - is recomputed once from the final next_date, not once per skipped
     * occurrence.
     */
    public function catchUpToDate(?Carbon $date = null): bool
    {
        $target = ($date ?? Carbon::today())->copy()->startOfDay();
        $iterations = 0;

        try {
            while ($this->next_date !== null && $this->next_date->lt($target)) {
                if (++$iterations > self::MAX_CATCH_UP_ITERATIONS) {
                    return false;
                }

                $this->next_date = $this->getNextInstance();
            }
        } catch (InvalidArgument|InvalidWeekday|Exception) {
            return false;
        }

        return $this->save();
    }

    /**
     * Determine if the schedule is considered to be active.
     *
     * The transaction schedule is active, if it has a next date defined. This is the case for not finished schedules.
     * Otherwise we need to process the rule and check if any of the occurrences are in the future.
     * This is the case for ended schedules.
     */
    public function isActive(): bool
    {
        if ($this->next_date) {
            return true;
        }

        try {
            $recurrence = (new RecurrenceRuleService())->getOccurrencesAfter(
                $this->start_date,
                $this->effectiveRrule(),
                Carbon::now(),
            );
        } catch (InvalidArgument|InvalidWeekday|Exception) {
            // TODO: somehow the user should be notified about this error
            return false;
        }

        return $recurrence->count() > 0;
    }

    /**
     * Whether $date is a genuine occurrence of this schedule's recurrence rule.
     *
     * next_date is trusted verbatim wherever a real transaction gets materialized
     * (automatic recording via RecordScheduledTransactions, and the manual "enter"
     * flow both use it as-is for the new transaction's date) - unlike forecast/
     * calendar views, which always re-derive occurrences from the rule. This method
     * lets callers (validation) catch a next_date that was never actually produced
     * by the rule - e.g. left over from before a frequency/by_day change - before
     * it gets persisted and eventually recorded on the wrong day.
     *
     * @throws InvalidWeekday
     * @throws InvalidArgument
     * @throws Exception
     */
    public function occursOn(Carbon $date): bool
    {
        return (new RecurrenceRuleService())->occursOn(
            $this->start_date,
            $this->effectiveRrule(),
            $date,
        );
    }
}
