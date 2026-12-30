# Cash plan — specification

Pre-implementation design. Nothing here is built yet. When the feature is built, the as-built docs go in `.ai/docs/features/cash-plan/` and take precedence where they differ from this spec. Reviewed against `develop` at `d3c1f344`.

## Context and goal

YAFFA now has the inputs a forecast needs. AI documents record most transactions automatically. Budgets and schedules share the RRULE model. The budget check (`BudgetSuggestionService`) keeps budget amounts calibrated. The missing piece is the question all of this is meant to answer:

> Per account, for the coming months: how much comes in, how much goes out, and therefore how much has to be topped up (**gap**) or can be moved out and invested (**safe to invest**)?

The cash plan is a new report page that answers it. Each account can also get a stored **min/max balance band**: the minimum is a buffer to keep, and the maximum is the level above which money can be invested. The tool proposes the band from history, as the budget check proposes budget amounts, and the user accepts or edits it.

- **Goal:** a per-account monthly forecast split into income, expense, investment and transfers, with a projected balance, a gap or safe-to-invest verdict, and a band.
- **Goal:** the new report **never contradicts the cash flow report**. Every figure that both reports show is equal, or the difference appears as its own named line.
- **Non-goal:** moving money automatically, or creating transfer schedules. The user decides and records.
- **Non-goal:** scenarios (see `budget-schedule-redesign/future-directions.md`), and forecasting investment prices or exchange rates.
- **Non-goal:** storing forecasts. Only the band is stored.

## Decisions

1. **Budgets without an account are split across accounts by historical share**, at read time, **in the cash plan only**. The cash flow report's account filter is unchanged.
2. **In the current month, a budget counts only its unspent part, in both reports.** This fixes a current overstatement in the cash flow forecast (see "Shared layer A").
3. **The band is a stored min/max balance per account**, proposed from history and accepted or edited by the user.
4. **The first version is a report page.** A dashboard widget comes later and reuses the same endpoint.

## Starting point: the cash flow report

`ReportApiController::getCashflowData()` (frontend `resources/js/reports/cashflow.js`) reads `account_monthly_summaries`:

- Rows of type `account_balance` / `fact` are the recorded monthly net change per account, including the opening balance. Their running total is the **historical cash**.
- With forecast on, it also reads `forecast` rows (scheduled transactions from `next_date`, per account) and `budget` rows (active budgets from the start of the current month, per account or in a `NULL`-account bucket). The running total is then the **predicted end-of-month cash**.
- Each row is converted to the base currency with the rate for its month (`getLatestRateFromMap()`) and summed per month, and the running total is built from those sums.

What it can't do for the cash plan:

- Forecast rows are net amounts with transfers mixed in, so income, expense and transfers can't be separated.
- Budgets without an account sit in the `NULL` bucket, so a single-account view leaves out most spending.
- `getAccountBalanceBudgetData()` counts the **current month's budget in full**, even though part of it has already been recorded as `fact`. That spending is therefore counted twice, and this month's predicted cash is too low.

## Consistency contract

| Figure | Cash flow | Cash plan | Relation |
|---|---|---|---|
| Household end-of-month cash, any month | running total, all accounts, base currency | `total.months[].balance_end` | **identical**: same rows, same service, same conversion |
| Household monthly change | `account_balance` | `total.months[].net` | **identical** |
| One account's monthly change | `account_balance` filtered to that account, in base currency | `net − allocated` in the account's currency | **identical before conversion**. The plan also gives the base-currency value, converted the same way |
| One account's balance | running total, filtered to that account | `balance_end − cumulative allocated` | **identical**. The allocated share is its own line |
| Budgets without an account | in the total, absent from single-account views | allocated to accounts, the rest in "Not assigned" | Σ allocated + not assigned = cash flow's `NULL`-account rows, **exactly** |

The `total` block is built from the cash flow rows directly. It is never the sum of converted per-account figures, which could round or convert differently.

Deliberate, explained differences:

- **Allocated budgets per account** (decision 1). They are a separate line, with the tooltip: "Not in the cash flow report for this account: it is a share of budgets without an account."
- **Currency.** Per-account figures are in the account's currency. Base-currency figures use cash flow's per-month conversion, so they can differ from the dashboard "Account balance" widget, which uses balance × latest rate. That difference already exists between cash flow and the widget. Document it; don't add a third conversion method.
- **Terminology.** The dashboard widget "Free cash on investment accounts" means cash sitting on investment accounts. The cash plan says **"Safe to invest"** for the surplus and **"Gap"** for the shortfall, so "free cash" doesn't mean two different things.

## Shared layer

Each piece below has a single home, used by both reports.

### A. Budget projection: `BudgetService::monthlyAmounts()`

Move the inner loop of `CalculateAccountMonthlySummary::getAccountBalanceBudgetData()` into
`BudgetService::monthlyAmounts(Budget $budget, Carbon $from, Carbon $to): array<'Y-m-01', BigDecimal>`:

- signed by `transaction_type->amountMultiplier()`
- inflation compounded with `InflationCalculator::applyAnnualRate()`
- occurrences from `projectOccurrences()` (so through `RecurrenceRuleService`, as CLAUDE.md requires)
- **current-month remainder (new):** for the current month, the amount is `max(0, |budget| − |consumed|)`, with the budget's sign. `consumed` comes from `BudgetService::currentMonthConsumption(User $user): array<budgetId, BigDecimal>`. It is computed once per run and passed in, so the rule below exists in one place only.

**Which actuals use up which budget: the remainder rule.** This is the rule the budget check already uses (`BudgetSuggestionService::buildUnits()`, "remainder rule, option A" in `budget-drift-suggestions/specification.md`).
- A parent's budget covers the parent's own transactions and those of its descendants that have **no budget of their own**.
- A child with its own budget is covered by that budget only. Its spending, including any overspend, never reduces the parent's budget.
- The parent's budget is therefore the budget for the *rest* of the subtree. It does not contain the child budgets: they add to it, just as the budget chart sums the parent and child rows when both are selected.

Algorithm, bottom-up over the category tree, using only this month's recorded standard transactions:
1. At category c, an actual on account X is matched by c's row for account X, or else by c's row without an account.
2. If c has neither row, the actual moves up to c's parent, and the same check runs there. An actual that reaches the root unmatched reduces no budget.
3. A matched actual stays at c, even if it is more than the row's amount. The row's remainder is then 0 and the excess doesn't move up.
4. If several rows at c match, they use up the actuals in a fixed order: rows with an account before rows without, then by start date, then by id. No actual is counted twice.

The budget check's units also give a separate unit to a child that is only *regular* (no budget, but enough history). That only decides where a proposal goes. It doesn't affect consumption here: a child without a budget row has nothing to use up, so its spending moves up.

The job keeps summing `monthlyAmounts()` per bucket. The cash plan calls the same method for each budget without an account, per category, before allocating. By construction, the per-category amounts add up to the job's `NULL`-bucket rows.

**Freshness.** Today the budget task runs only when a budget changes and on the daily cron. Once the remainder depends on actuals, `TransactionService` (next to its `account_balance-fact` dispatch) also dispatches `account_balance-budget` for the transaction's accounts and for the `NULL` bucket whenever a non-schedule standard transaction dated in the current month is created, updated or deleted. In forecast mode, the busy check of cash flow and of the cash plan already waits for every task.

This **changes the cash flow forecast for the current month on purpose**. Update its tests deliberately, and add an entry to `UPGRADE.md`.

### B. Flow split: `account_monthly_summaries.flow`

New nullable column `flow`: `income`, `expense`, `transfer` or `investment`. It is `NULL` for `fact` rows and for `investment_value` rows.

- `getAccountBalanceForecastData()` writes one row per flow instead of one net row. Standard transfers (`transaction_type`) become `transfer`, other standard schedules become `income` or `expense` by direction, and investment schedules (`cashflow_value`) become `investment`.
- The budget task writes `income` or `expense` by the budget's sign.

Cash flow keeps summing every row, so its numbers don't change. The existing indexes don't contain `flow`, so cash flow's aggregation is unaffected, and the cash plan groups by it. Use one migration with a reversible `down()`. Rebuild the summaries with the existing `CalculateAccountMonthlySummaries` command and add a note to `UPGRADE.md`.

Fact rows are not split in v1. The cash plan shows recorded transactions as one **Recorded** line.

### C. Read path: `CashflowService`

New `app/Services/CashflowService.php`. It receives, unchanged, the summary query, the `COALESCE(accounts.currency_id, base)` handling, the per-month conversion with `getLatestRateFromMap()`, the missing/stale/suspicious-rate flags and the running total from `getCashflowData()`:

```
monthlyRows(User $user, ?int $accountEntityId, bool $withForecast, bool $byAccountAndFlow = false)
```

- `getCashflowData()` becomes: validate → busy check → `CashflowService` → the same response.
- The cash plan calls it with `$byAccountAndFlow = true` and gets rows per account, data type and flow, each with its amount in the account's currency and in the base currency.

Conversion and running totals then exist exactly once.

## Cash plan computation

New `app/Services/CashPlanService.php`, `run(User $user, int $months): array`. It is read-only and returns plain arrays, in the same contract style as `BudgetSuggestionService`.

**Horizon:** from the current month, `months` months long (default 12, at most 24), cut at `users.end_date`.

**Accounts:** active accounts (`AccountEntity` of type account). Cash only; investment value is not included.

Per account A and month m, in A's currency:

| Line | Source |
|---|---|
| `recorded` | `fact` rows: what has been recorded this month so far, and recorded transactions dated in the future |
| `income`, `expense`, `investment` | `forecast` and A's own `budget` rows, by `flow` |
| `transfers` | `forecast` rows with `flow = transfer` (signed: in > 0, out < 0) |
| `allocated` | Σ over categories c of `share(c, A) × monthlyAmounts(budgets of c without an account)`, converted from base currency into A's currency with the latest rate |
| `net_operating` | `income + expense + investment + allocated`: planned flows before transfers, i.e. what the account needs or produces by itself |
| `net` | `recorded + net_operating + transfers` |
| `balance_end` | A's running total over all its rows up to m, as in cash flow, + cumulative `allocated` |

**Allocation share** `share(c, A)`: A's part of the absolute actuals that c's budget covers under the remainder rule (c's own transactions, plus those of descendants without a budget of their own), over the last 12 complete months, among active accounts only. Each month counts equally: there is no weighting toward recent months, because a one-off change in a recent month would skew a longer pattern. Budgets with negative and positive amounts use the same rule. Income without an account is allocated to the accounts where it was received. A category with no actuals on active accounts in the window goes to the **Not assigned** row. Every share is returned in `allocation[]`, so the user can always see the split.

**Busy:** while any summary task is running, the endpoint returns the same `busy` response as cash flow in forecast mode (`AccountMonthlySummary::isCalculationInProgress`).

**Missing rates:** handled as in cash flow (missing rate counts as 1, and the currency is listed in `currencies_without_rates`).

## Band and verdict

Per account. `min` is the buffer to keep; `max` is the level above which money can be invested. Both are in the account's currency. Normally `0 ≤ min ≤ max`; for a credit line the band is `[-limit, 0]` (see "Account flags").

- **Low point:** the lowest `balance_end` over the horizon, and its month.
- **`gap`:** low point < `min`. The amount is `min − low point` (the deepest shortfall). The deadline is the first month whose `balance_end` is below `min` (`first_month`, `first_amount`), not the low point's month ("top up 120 by January, 450 in total by March").
- **`safe_to_invest`:** low point > `max`. The amount is `low point − max`: what can leave the account with the forecast never falling below the maximum.
- **`within_band`:** `min` ≤ low point ≤ `max`. Nothing to top up, nothing to invest.
- **`no_band`:** no band stored. The proposal is shown instead, and the verdict is computed against the proposal and marked as provisional.

### Band proposal

Computed on every run and never stored automatically. Tolerances and the window go in `config('yaffa.cash_plan')`, mirroring `config('yaffa.budget_suggestions')`.

- **`proposed_min`** = P90 of the monthly **intra-month drawdown** over the last 12 complete months. The drawdown is the balance at the start of the month minus the lowest daily running balance in that month. It is the amount an account needs at the start of the month so that timing (rent on the 1st, salary on the 10th) never takes it below zero. It comes from one per-account daily query of recorded transactions. No other report shows this figure, so it can't conflict with one.
- **`proposed_max`** = `proposed_min` + the median monthly outflow over the same window.
- **`outdated`:** a band is stored and differs from the proposal by more than the tolerance. The UI shows "Band looks outdated" next to the proposed values.
- An account with fewer complete months of history than configured gets no proposal (`null`), with a reason.

### Account flags

Two independent booleans on `accounts`, set in the account form; they describe how the cash plan treats the account, not what it is, so future flags (or a later account kind) can combine with them:

- `cash_plan_included` (default `true`): when false, the account gets no band and no verdict (`band`/`verdict` `null`) and is left out of `total.safe_to_invest`, `total.gap` and the outside-band count. It stays in the months, history, `total.months`, the chart and the allocation shares, so the consistency contract is untouched.
- `cash_plan_credit_line` (default `false`): the band is a credit limit, `[-limit, 0]`. The proposed limit is the percentile (per estimate, as for the drawdown) of the monthly deepest debt, `max(0, −lowest end-of-day balance)`. The verdict is `gap` (over the limit, amount = overshoot) or `within_limit` (amount = headroom); never `safe_to_invest`. A breach of a stored limit counts in the totals; a breach of a proposed limit counts nothing.

"Not included" wins when both are set. Changing either flag clears the stored band. Consumers read only `Account::isCashPlanIncluded()` / `isCashPlanCreditLine()`. Each account in the response carries `plan: { included, credit_line }`.

### Storage

Nullable `cash_band_min` / `cash_band_max` on `accounts`. They are cast with `MoneyCast` in the account's currency (as `opening_balance` is), added to `Account`'s `#[Fillable]`, and set in one migration with a reversible `down()`. Both are serialized as decimal strings: add them to `UPGRADE.md`'s "API Response Precision" entry.

## API

### `GET /api/v1/reports/cash-plan`

`ReportApiController::cashPlan()`, validated by `App\Http\Requests\API\CashPlanRequest` (`months`: integer 1–24, default 12), `abilities:read` in the controller's `middleware()`. Without a base currency the request gets a 422, as the budget check does. Like the budget check's hand-built payload, amounts are JSON numbers rounded to 2 decimals, not Eloquent decimal strings.

```jsonc
{
  "run": { "computed_at": "…", "horizon": { "from": "2026-12-01", "to": "2027-11-01" },
           "base_currency": { "id": 1, "iso_code": "EUR" }, "currencies_without_rates": [] },
  "accounts": [{
    "id": 12, "name": "Current account", "currency": { "id": 1, "iso_code": "EUR" },
    "current_balance": 2140.5,
    "months": [{ "month": "2026-12-01", "recorded": -830.0, "income": 2900.0, "expense": -1450.0,
                 "investment": 0.0, "allocated": -610.0, "transfers": -500.0,
                 "net_operating": 840.0, "net": -490.0, "balance_end": 1650.5, "net_base": -490.0 }],
    "band": { "min": 800.0, "max": 3000.0, "proposed_min": 950.0, "proposed_max": 3100.0,
              "outdated": false, "proposal_reason": null },
    "verdict": { "type": "safe_to_invest", "amount": 420.0, "month": "2027-03-01",
                 "provisional": false }
  }],
  "not_assigned": { "months": [{ "month": "2026-12-01", "amount": -40.0 }] },
  "allocation": [{ "category_id": 5, "category_name": "Groceries", "account_id": 12, "share": 0.7 }],
  "total": { "months": [{ "month": "2026-12-01", "net": -1210.0, "balance_end": 18400.0 }],
             "safe_to_invest": 2600.0, "gap": 450.0 }
}
```

### `PATCH /api/v1/accounts/{accountEntity}/cash-band`

`AccountApiController::patchCashBand()`, validated by `App\Http\Requests\API\CashBandRequest` by the account's current flags: `0 ≤ min ≤ max` normally, `min ≤ max = 0` for a credit line, and only `null`/`null` for an account the cash plan doesn't review. Authorized through the account policy, `abilities:write`. Sending both as `null` clears the band.

Each new action gets one deny case and one allow case in `tests/Feature/API/ApiAbilityEnforcementTest.php`.

## Report page

- Route `reports.cash-plan` in `routes/web.php`, **with the matching `Breadcrumbs::for()` in `routes/breadcrumbs.php`**. `ReportController::cashPlan()`, a Blade view, and an entry in the Reports menu.
- A Vue island (Options API): `resources/js/reports/cashplan.js` + `components/CashPlan.vue`.
  - **Totals:** safe to invest, gap, and the number of accounts outside their band.
  - **Per-account table:** current balance, band, verdict. It expands to monthly rows: recorded, income, expense, investment, allocated (marked "not in cash flow"), transfers, net, balance.
  - **Balance chart** per account with the band shaded. It reuses the lazy amCharts setup of `cashflow.js`.
  - **Band editor:** "Use proposal", edit, clear. Saving sends the PATCH.
  - **Allocation disclosure:** the category → account shares.
  - **"Open in cash flow"** link for the same account (or all accounts) with forecast on, so any figure can be checked against the other report in one click.
- Formatting only through `resources/js/shared/lib/i18n/format.js`; busy polling through `resources/js/shared/lib/busyPoll`.
- New strings in `lang/en.json`, with raw translations in the other language files.

## Phases

Four phases, all on the branch `feat/cashflow-optimizing`, merged into `develop` as one PR. Each phase is its own commit (or set of commits), and no commit mixes two phases. This keeps the change cash flow must **not** show (phase 1) apart from the change it **should** show (phase 2): in one diff, an accidental change to the cash flow numbers would be hidden by the intended one, so the PR is reviewed commit by commit, and the golden files change only in the phase 2 commit.

### Phase 1: shared read path and flow split (no visible change)

- Pin the cash flow response in `tests/Feature/API/ReportApiCashflowTest.php` **before** touching the code. Add a forecast case (schedules, a transfer, budgets with and without an account, a second currency) if one is missing.
- Extract `CashflowService` from `getCashflowData()` (shared layer C).
- Add the `flow` column, and make the summary job write one row per flow (shared layer B).
- `UPGRADE.md`: rebuild the summaries after migrating.

**Done when:** the pinned cash flow responses are unchanged, byte for byte apart from `debug`; the per-flow rows add up to the previous net rows; Pint and PHPStan are clean.

### Phase 2: current-month budget remainder (intended cash flow change)

- `BudgetService::currentMonthConsumption()` (remainder rule) and `BudgetService::monthlyAmounts()`, used by `getAccountBalanceBudgetData()` (shared layer A).
- `TransactionService` dispatches `account_balance-budget` for current-month standard transactions.
- Update the cash flow tests deliberately, one case per expected difference, and add an `UPGRADE.md` entry for the changed current-month forecast.
- `.ai/docs/features/reports/cash-flow-and-forecasting.md`: replace the "Known limitation" line with the new rule. `.ai/docs/assets/budget/budget.md`: describe the current-month remainder.

**Done when:** the `monthlyAmounts()` and remainder-rule tests pass; on real data, only the current month of the cash flow forecast moves, by the amount already recorded against budgets; the extra queue load from saving transactions is acceptable.

Phases 1 and 2 ship in the same release, so the summaries are rebuilt only once.

### Phase 3: cash plan report, forecast only

- `CashPlanService` without the band, `GET /api/v1/reports/cash-plan`, `CashPlanRequest`, `ApiAbilityEnforcementTest` row.
- Allocation of budgets without an account, the "Not assigned" row, `allocation[]`.
- Verdicts against a buffer of 0: `gap` when the low point is below zero, otherwise `safe_to_invest`. `band` is `null` in the response.
- Report page: route, breadcrumb, controller, Blade view, menu entry, Vue island with totals, per-account table, balance chart, allocation disclosure, "Open in cash flow" link.
- Translations; `.ai/docs/features/cash-plan/` (overview, architecture, tests).

**Done when:** `CashPlanConsistencyTest` passes; the report and cash flow (forecast on) agree side by side on real data; ESLint and the translation check are clean; assets are built.

### Phase 4: band

- `cash_band_min`/`cash_band_max` on `accounts`, `PATCH /api/v1/accounts/{accountEntity}/cash-band`, `CashBandRequest`, `ApiAbilityEnforcementTest` row, `UPGRADE.md` "API Response Precision" entry.
- Band proposal (drawdown P90, median outflow), `config('yaffa.cash_plan')`, `outdated`, `provisional`; verdicts against the stored band or the proposal.
- The `band` object is added to the response (an additive change to the phase 3 contract).
- UI: band shading on the chart, band editor (use proposal / edit / clear), "Band looks outdated".
- Update the feature docs and translations.

**Done when:** the band, proposal and PATCH tests pass; the proposals look sensible on real data before the defaults in `config('yaffa.cash_plan')` are settled.

The proposal rules are the least proven part of the design. Phase 3 in use for a while is the best input for tuning them, so phase 4 may adjust the band rules in this spec (record it in the decisions log).

## Verification

- **Consistency** (`tests/Feature/CashPlanConsistencyTest.php`, Pest). Synthetic data: two accounts, one in another currency; schedules including a transfer and an investment purchase; budgets with and without an account; spending already recorded in the current month. Checks:
  - for every month, plan `total.net` / `total.balance_end` equal cash flow `account_balance` / `account_balance_running_total`;
  - per account, `net − allocated` equals the cash flow figure filtered to that account, before conversion;
  - Σ allocated + not assigned equals the `NULL`-bucket budget rows.
- **`monthlyAmounts()`:**
  - current-month remainder;
  - a row with an account uses up its own actuals before a row without one;
  - an overspent budget gives 0, never a reversed sign;
  - remainder rule: spending in an unbudgeted child reduces the parent's budget; spending in a budgeted child, including overspend, does not; an actual on an account that a child's scoped row doesn't match moves up to the parent;
  - months outside the current one are unchanged.
- **Flow split:** the per-flow rows add up to the previous net rows.
- **`CashPlanService`:**
  - allocation shares;
  - a category without history goes to "Not assigned";
  - inactive accounts are excluded from shares;
  - gap and safe-to-invest verdicts;
  - drawdown proposal and the case with too little history;
  - busy response;
  - the GET writes nothing.
- **PATCH:** validation (min ≤ max, ≥ 0, clearing); someone else's account is refused; `ApiAbilityEnforcementTest` rows.
- **Manual:** rebuild the summaries, then open the cash plan and the cash flow report (forecast on) side by side. The totals match month by month, and one account matches once its allocated line is taken out.

## Deferred

- A dashboard widget ("this month: safe to invest / gap", per account), using the same endpoint.
- An artisan command and an MCP read tool, as for the budget check.
- Splitting `fact` rows by flow (history in income/expense form).
- Notifications when an account is projected to go below its band.
- Scenarios.

## Decisions log

| Date | Decision | Reason |
|---|---|---|
| 2026-12-21 | Budgets without an account are allocated by historical share, in the cash plan only | The cash flow report's account filter stays as it is; the difference is shown as its own line |
| 2026-12-21 | The current-month budget counts only its remainder, in both reports | Fixes the double counting in the cash flow forecast and keeps the two reports identical |
| 2026-12-21 | The band is stored per account and proposed from history | Same flow as the budget check: the tool proposes, the user decides |
| 2026-12-23 | Current-month consumption follows the remainder rule (option A) of the budget check | A parent's budget covers descendants without their own budget. Consistent with the budget check and the budget chart |
| 2026-12-23 | Allocation shares are a plain 12-month share, without recency weighting | A one-off change in a recent month would skew a longer pattern |
| 2026-12-23 | Built in four phases; phase 1 (no change) and phase 2 (intended change) are separate PRs | An accidental change to the cash flow numbers must not hide behind the intended one |
| 2026-12-23 | All four phases go into `feat/cashflow-optimizing` and one PR, one commit (or set of commits) per phase. Replaces the separate PRs | Phase 2 builds on phase 1's `flow` column, and later phases build on both. Separate commits still keep the intended cash flow change apart from the no-change refactor |
| 2026-12-24 | The band is set or cleared as a pair (`min` and `max` both numbers, or both `null`) | The verdict needs a minimum; a lone maximum has no use |
| 2026-12-24 | The verdict stays `gap` / `safe_to_invest`, with `provisional: true` when there is no stored band; `idle` compares the start-of-month balance with the maximum | One shape for the response; the page's "current balance" is that start-of-month figure |
| 2026-12-24 | Proposal defaults: window 12 months, at least 6 months of history, P90, tolerance 20 % (`config('yaffa.cash_plan')`). Drawdown uses end-of-day balances | Starting values; to be tuned on real data before release |
| 2026-12-24 | Recorded (`fact`) rows are split by flow too, and the plan shows the last 12 months with the same columns as the forecast. `recorded` stays only as an informational column; the flow lines include recorded amounts | A recorded transfer or investment was invisible as such, and past and future months could not be compared. Replaces "fact rows are not split in v1" |
| 2026-12-24 | The gap deadline is the first month below the buffer; the amount stays the deepest shortfall | With a steadily falling balance the low point is the last month, so "by November 2027" hid an immediate need |
| 2026-12-24 | The band proposal takes an `estimate` like the budget check: `neutral`, `conservative` (worst-month drawdown, P75 outflow), `conservative_rounded` (also rounded up to two significant digits). Provisional verdicts, `idle` and `outdated` follow the chosen proposal | A buffer is a safety figure; the user should be able to ask for a cautious, round one without editing it by hand |
| 2026-12-24 | A gap is shown with its buffer and a below-zero month; "Gap" (red) is for a negative balance, "Below buffer" (amber) otherwise. A provisional gap adds only its below-zero part to `total.gap` | The buffer is a proposal until stored; a positive balance reading "Top up millions" was misleading, and one-off months can inflate the proposal |
| 2026-12-24 | Two independent account flags, `cash_plan_included` (default on) and `cash_plan_credit_line` (default off), rather than an enum; "not included" wins when both are set | Future flags must combine with them. A later account kind (e.g. a loan) can simply be "not included"; the flags describe how the cash plan treats an account, not what it is |
| 2026-12-24 | An account that is not reviewed gets no band and no verdict and is left out of the totals, but stays in the forecast, `total.months` and the allocation shares | Dropping it from the allocation would move its share of budgets without an account onto other accounts and break the consistency contract |
| 2026-12-24 | A credit line's band is `[-limit, 0]`; the band is no longer always `min ≥ 0`. The proposed limit is the percentile of the monthly deepest debt; the verdict is `gap` (over the limit) or `within_limit`, never `safe_to_invest` or idle | Money on a credit line is borrowed, so a surplus there is headroom, not something to invest |
| 2026-12-24 | A breach of a *proposed* credit limit adds nothing to `total.gap` or the outside-band count; a breach of a stored limit counts in full | A negative balance is normal on a credit line, so the "below zero" exception for provisional gaps would count every use of it |
| 2026-12-24 | Changing either flag clears the stored band, in an `Account` `saving` hook | The band's meaning depends on the flags; one hook covers every write path |
| 2026-12-26 | One verdict from the forecast's low point: below the band `gap`, inside it `within_band`, above it `safe_to_invest` (amount: low point − `max`). `idle` is removed. Replaces the `idle` and `low point − min` rules above | The goal is to stay within the band. An account inside its band was called safe to invest, and one whose balance was already spent this month was called idle |
| 2026-12-26 | `outdated` and its 20 % tolerance are removed. The band editor shows the current proposal next to the inputs instead. Replaces the `outdated` rules above | It compared the stored band with the proposal, not with the situation when the band was set, so almost every band chosen by hand was flagged |
