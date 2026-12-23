# Cash plan — architecture

## Request flow

`GET /api/v1/reports/cash-plan?months=1..24` → `ReportApiController::cashPlan()` (`CashPlanRequest`, `abilities:read`)

1. Busy check: while any `CalculateAccountMonthlySummary` batch of the user runs, the response is `{result: 'busy', message}` (as the cash flow report in forecast mode). The page waits with `pollUntilReady()`.
2. `CashPlanService::run()`. Without a base currency: 422.

The page is `reports.cash-plan` (`ReportController::cashPlan()`, `resources/views/reports/cash-plan.blade.php`), with the Vue island `resources/js/reports/cashplan.js` → `components/CashPlan.vue`, mapped in `resources/js/page-modules.json`.

## Where each figure comes from

All of it is read from `account_monthly_summaries`, through the cash flow report's own read path:

- `CashflowService::monthlyRows($user, null, true, byAccountAndFlow: true)` returns the usual `months` (the cash flow report's all-accounts figures) and, in addition, `rows`: one row per month, account, data type and flow, with the amount in the account's currency and in the base currency (same per-month rate). Both come from the same query and the same conversion, and BigDecimal sums are exact, so the finer grouping doesn't change `months`.
- `total.months` is `months` for the horizon (net = `account_balance`, balance_end = `account_balance_running_total`). Months after the last summary row keep the last running total.
- Per account, rows before the horizon make up `current_balance`; rows inside it go to their line: `fact` → recorded, flow `transfer` → transfers, other flows → income/expense/investment. Rows stored before the `flow` column existed (no rebuild yet) go to income or expense by sign.

## Allocation of budgets without an account

`CashPlanService::allocate()`:

1. Per category with active budgets without an account: Σ `BudgetService::monthlyAmounts()` per month (base currency; current month = unspent remainder, with one `currentMonthConsumption()` per run). These are the same amounts the summary job stores in the bucket without an account.
2. Shares from `BudgetService::coveredActuals()`: over the last 12 complete months (`SHARE_WINDOW_MONTHS`), the absolute recorded withdrawals and deposits each active account had in the actuals the category's budget covers under the remainder rule (the category's own, plus those of descendants without a matching budget row), converted to base with the rate of their month. Each month counts equally.
3. Each account gets `amount × its actuals / total`; the last account takes the rounding remainder, so the split is exact. A category without such actuals goes to `not_assigned` and is listed in `allocation[]` with `account_id: null`.
4. The base-currency share is converted into the account's currency with the latest rate (missing rate → 1, listed in `currencies_without_rates`).

`BudgetService::settleBottomUp()` is the single walk over the category tree used by both `currentMonthConsumption()` and `coveredActuals()`: deepest category first; an account's actuals stay at a category that has a row for that account or a row without an account, and move up otherwise.

## Response

Amounts are JSON numbers rounded to 2 decimals (hand-built payload, like the budget check). Shares have 4 decimals. Per month, besides the spec's lines, `allocated_base` is returned, so `net_base − allocated_base` is the cash flow report's figure for the account.

```jsonc
{
  "run": { "computed_at", "horizon": { "from", "to" }, "base_currency": { "id", "iso_code" }, "currencies_without_rates": [] },
  "accounts": [{ "id" /* AccountEntity id */, "name", "currency": { "id", "iso_code" }, "current_balance",
                 "months": [{ "month", "recorded", "income", "expense", "investment", "transfers", "allocated",
                              "net_operating", "net", "balance_end", "net_base", "allocated_base" }],
                 "band": null, "verdict": { "type": "gap" | "safe_to_invest", "amount", "month" } | null }],
  "not_assigned": { "months": [{ "month", "amount" }] },
  "allocation": [{ "category_id", "category_name", "account_id" /* null = not assigned */, "share" }],
  "total": { "months": [{ "month", "net", "balance_end" }], "safe_to_invest", "gap" }
}
```

`total.safe_to_invest` / `total.gap` are the per-account verdict amounts converted to base with the latest rate.

## Permissions

Read-only, the user's own data only (every query is scoped by `user_id`). `abilities:read` for bearer tokens; pinned in `ApiAbilityEnforcementTest`.
