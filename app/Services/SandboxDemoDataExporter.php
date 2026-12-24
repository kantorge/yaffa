<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Shared date-shift and dump logic for the sandbox demo data workflow, used by both
 * app:sandbox:dump-database and app:sandbox:promote-database. Keeping the shift math and
 * the table list here (rather than duplicated per command) is what keeps
 * app:sandbox:reset-database's forward shift and the dump/promote backward shift in sync.
 */
class SandboxDemoDataExporter
{
    /**
     * Tables included in the sandbox dump/promote export, in an order that satisfies foreign
     * key dependencies when the resulting file is reloaded by app:sandbox:reset-database.
     *
     * @var list<string>
     */
    private const TABLES = [
        'investments',
        'tags',
        'transaction_items_tags',
        'currencies',
        'transactions',
        'transaction_items',
        'budgets',
        'categories',
        'flags',
        'transaction_schedules',
        'account_entity_category_preference',
        'account_groups',
        'accounts',
        'transaction_details_standard',
        'transaction_details_investment',
        'investment_groups',
        'account_entities',
        'payees',
        'transaction_templates',
        'received_mails',
        'investment_prices',
        'ai_hints',
    ];

    /**
     * Move the seed dates from config('demo.seed_anchor_date') to the given day (today, at a reset), and
     * remember that day, so a later export can move them back exactly. Ends the seed data on that day, not
     * at the end of its month, so nothing is dated in the future.
     */
    public function shiftAnchorTo(CarbonInterface $target): void
    {
        // No marker while the dates move: if the shift fails halfway, an export must refuse, not trust the old day
        $this->forgetShift();
        $this->shiftDates($this->anchor(), $target);

        $path = $this->shiftStatePath();
        $temporaryPath = $path . '.' . uniqid('', true) . '.tmp';
        if (file_put_contents($temporaryPath, $target->toDateString()) === false || ! rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new RuntimeException("Failed to record the seed date shift in {$path}.");
        }
    }

    /**
     * Drop the record of the last shift, before the dates it describes are replaced (a new reset).
     *
     * @throws RuntimeException if the record cannot be removed, before anything else changes
     */
    public function forgetShift(): void
    {
        $path = $this->shiftStatePath();

        if (is_file($path) && ! unlink($path)) {
            throw new RuntimeException("Failed to remove the stale seed date shift record {$path}.");
        }
    }

    /**
     * The day the seed anchor was moved to by the last reset.
     *
     * @throws RuntimeException if the database was not reset since this was introduced: an export would
     * otherwise guess the shift, and a wrong guess moves every date of demo.sql.
     */
    public function shiftedTo(): Carbon
    {
        $path = $this->shiftStatePath();

        if (! is_file($path)) {
            throw new RuntimeException("{$path} is missing. Run app:sandbox:reset-database before exporting.");
        }

        return Carbon::parse(mb_trim((string) file_get_contents($path)));
    }

    /**
     * Shift every configured date column by the distance between two days.
     *
     * config('demo.seed_date_shift_columns') is keyed by table name, each entry shaped as
     * array{columns: list<string>, scope: array<string, mixed>|null, scope_raw?: string, unit?: 'day'|'month',
     * rrule_column?: string} - columns are the date columns to shift, scope an optional where()-clause array
     * and scope_raw an optional raw where clause restricting which rows are shifted, unit whether the shift
     * is by whole days (the default, exactly reversible) or by whole calendar months (keeps the 1st of a
     * month on the 1st, for budget periods), rrule_column an optional RRULE string column whose UNTIL date
     * is shifted, snap_column an optional date column moved onto the nearest occurrence of that rule
     * afterwards (see snapToRule()). shiftDates($b, $a) undoes shiftDates($a, $b).
     */
    public function shiftDates(CarbonInterface $from, CarbonInterface $to): void
    {
        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false);
        $months = ($to->year - $from->year) * 12 + ($to->month - $from->month);

        foreach (config('demo.seed_date_shift_columns') as $table => $definition) {
            $unit = ($definition['unit'] ?? 'day') === 'month' ? 'MONTH' : 'DAY';
            $amount = $unit === 'MONTH' ? $months : $days;

            $updates = [];
            foreach ($definition['columns'] as $column) {
                $updates[$column] = DB::raw("DATE_ADD({$column}, INTERVAL {$amount} {$unit})");
            }

            $this->scoped($table, $definition)->update($updates);

            if (isset($definition['rrule_column'])) {
                $this->shiftRruleUntil($table, $definition, $unit, $amount);
            }

            if (isset($definition['snap_column'])) {
                $this->snapToRule($table, $definition);
            }
        }
    }

    /**
     * Move a date shifted by days onto the nearest occurrence of its row's rule. A day shift keeps daily and
     * weekly rules intact, but a monthly rule starting on the 6th can end up with a next date on the 7th, as
     * months differ in length; next_date is recorded verbatim, so it must be an occurrence. The nearest one is
     * the same occurrence moved by a few days, so the shift back to the anchor restores the original date.
     *
     * @param  array<string, mixed>  $definition
     */
    private function snapToRule(string $table, array $definition): void
    {
        $column = $definition['snap_column'];
        $rrule = $definition['rrule_column'];
        $recurrence = app(RecurrenceRuleService::class);

        $this->scoped($table, $definition)
            ->whereNotNull($column)
            ->whereNotNull('start_date')
            ->get(['id', 'start_date', $column, $rrule])
            ->each(function ($row) use ($table, $column, $rrule, $recurrence): void {
                $date = Carbon::parse($row->{$column});
                $nearest = collect($recurrence->getRecurrenceBetween(Carbon::parse($row->start_date), $row->{$rrule}, $date->copy()->subDays(16), $date->copy()->addDays(16)))
                    ->map(fn ($occurrence) => Carbon::instance($occurrence->getStart())->startOfDay())
                    ->sortBy(fn (Carbon $occurrence) => abs($occurrence->diffInDays($date, false)))
                    ->first();

                if ($nearest !== null && ! $nearest->isSameDay($date)) {
                    DB::table($table)->where('id', $row->id)->update([$column => $nearest->toDateString()]);
                }
            });
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function scoped(string $table, array $definition): Builder
    {
        return DB::table($table)
            ->when($definition['scope'] ?? null, fn (Builder $query, array $scope) => $query->where($scope))
            ->when($definition['scope_raw'] ?? null, fn (Builder $query, string $raw) => $query->whereRaw($raw));
    }

    /**
     * Shift the UNTIL date embedded in an RRULE string column. Month shifts use the same end-of-month
     * clamping as MySQL's DATE_ADD (addMonthsNoOverflow), so an UNTIL stays consistent with the start_date
     * shifted by shiftDates() above. Only the date part is touched; any T-time suffix is kept.
     *
     * @param  array<string, mixed>  $definition
     */
    private function shiftRruleUntil(string $table, array $definition, string $unit, int $amount): void
    {
        $column = $definition['rrule_column'];

        $this->scoped($table, $definition)
            ->where($column, 'like', '%UNTIL=%')
            ->get(['id', $column])
            ->each(function ($row) use ($table, $column, $unit, $amount): void {
                $shifted = preg_replace_callback(
                    '/UNTIL=(\d{8})/',
                    function (array $m) use ($unit, $amount): string {
                        $date = Carbon::createFromFormat('!Ymd', $m[1]);

                        return 'UNTIL=' . ($unit === 'MONTH' ? $date->addMonthsNoOverflow($amount) : $date->addDays($amount))->format('Ymd');
                    },
                    $row->{$column}
                );

                DB::table($table)->where('id', $row->id)->update([$column => $shifted]);
            });
    }

    private function anchor(): Carbon
    {
        return Carbon::parse((string) config('demo.seed_anchor_date'));
    }

    private function shiftStatePath(): string
    {
        return storage_path('app/demo_seed_shifted_to.txt');
    }

    /**
     * Dump the sandbox tables to the given file path as one multi-row INSERT per table, column
     * list stated once with each row's values on its own line below - so rows are easy to scan
     * and a diff shows exactly which rows changed, without repeating the column list on every
     * line. created_at/updated_at columns are omitted everywhere (unused by the app, and would
     * otherwise churn on every dump), so are config('demo.runtime_columns') (set by the reset itself), and config('demo.seed_only_tables') is limited to rows
     * with created_at IS NULL - i.e. rows that came from demo.sql itself, not ones added
     * afterwards by reset-database's own Eloquent-based post-load steps (see the config comment
     * for why this reliably tells them apart).
     */
    public function dumpTo(string $path): void
    {
        $pdo = DB::connection()->getPdo();

        // Table insert order below doesn't follow strict FK dependency order, so foreign key
        // checks are disabled for the load, matching how the previous mysqldump-based export
        // behaved (mysqldump wraps dumps in SET FOREIGN_KEY_CHECKS=0 by default). The whole load
        // is also wrapped in a transaction, so app:sandbox:reset-database can roll back cleanly
        // if a statement fails partway through, instead of leaving a half-loaded database.
        $sql = "START TRANSACTION;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach (self::TABLES as $table) {
            $columns = array_values(array_diff(
                Schema::getColumnListing($table),
                ['created_at', 'updated_at'],
                config("demo.runtime_columns.{$table}", [])
            ));
            $columnList = implode(',', array_map(fn (string $column): string => "`{$column}`", $columns));

            $query = DB::table($table)
                ->when(
                    in_array($table, config('demo.seed_only_tables'), true),
                    fn ($query) => $query->whereNull('created_at')
                );

            foreach ($this->orderColumns($table, $columns) as $orderColumn) {
                $query->orderBy($orderColumn);
            }

            $rows = $query->get($columns);

            if ($rows->isEmpty()) {
                continue;
            }

            $tuples = $rows->map(function ($row) use ($columns, $pdo): string {
                $values = implode(',', array_map(
                    function (string $column) use ($row, $pdo) {
                        $value = $row->{$column};

                        if ($value === null) {
                            return 'NULL';
                        }

                        if (is_bool($value)) {
                            return $value ? '1' : '0';
                        }

                        return $pdo->quote((string) $value);
                    },
                    $columns
                ));

                return "({$values})";
            });

            $sql .= "-- {$table}\n";
            $sql .= "INSERT INTO `{$table}` ({$columnList}) VALUES\n";
            $sql .= $tuples->implode(",\n") . ";\n\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\nCOMMIT;\n";

        $temporaryPath = dirname($path) . '/.' . basename($path) . '.' . uniqid('', true) . '.tmp';
        $bytesWritten = file_put_contents($temporaryPath, $sql);

        if ($bytesWritten === false || $bytesWritten !== mb_strlen($sql, '8bit')) {
            @unlink($temporaryPath);

            throw new RuntimeException("Failed to write demo data dump to {$temporaryPath}.");
        }

        if (! rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new RuntimeException("Failed to move demo data dump into place at {$path}.");
        }
    }

    /**
     * Columns to sort a table's export by, for a stable/diffable row order: the table's primary
     * key if it has one, otherwise every column (covers plain pivot tables like
     * account_entity_category_preference, which has no primary key at all).
     *
     * @param  list<string>  $fallbackColumns
     * @return list<string>
     */
    private function orderColumns(string $table, array $fallbackColumns): array
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['primary']) {
                return $index['columns'];
            }
        }

        return $fallbackColumns;
    }

    /**
     * Shift seed dates back to the anchor baseline and dump to the given path. The whole operation runs inside a database transaction that is always
     * rolled back - the shifted dates are never actually committed, so concurrent readers never
     * see them and a killed process can never leave the database in a shifted state. The dump
     * file itself is unaffected by the rollback, since it is a filesystem write.
     */
    public function export(string $path): void
    {
        DB::beginTransaction();

        try {
            $this->shiftDates($this->shiftedTo(), $this->anchor());
            $this->dumpTo($path);
        } finally {
            DB::rollBack();
        }
    }
}
