# Cash plan — architecture

## Request flow

`GET /api/v1/reports/cash-plan?months=1..24&bias=neutral|conservative|conservative_rounded` → `ReportApiController::cashPlan()` (`CashPlanRequest`, `abilities:read`)

1. Busy check: while any `CalculateAccountMonthlySummary` batch of the user runs, the response is `{result: 'busy', message}` (as the cash flow report in forecast mode). The page waits with `pollUntilReady()`, and shows the message in a card next to the settings meanwhile ("Loading…" during an ordinary load).
2. `CashPlanService::run()`. Without a base currency: 422.

Both steps run in one database transaction, so they read one snapshot: an account edited meanwhile can't give its old amounts a new currency or band. The snapshot doesn't cover the cached exchange rates: `run()` reads that map once and passes it to `CashflowService` and `BudgetService`, so every conversion uses the same rates.

The opening balance comes from its summary row, so `AccountApiController` queues a full `account_balance-fact` rebuild of the account when one is created (`storeAccount()`) or its opening balance changes (`updateAccount()`).

The page is `reports.cash-plan` (`ReportController::cashPlan()`, `resources/views/reports/cash-plan.blade.php`), with the Vue island `resources/js/reports/cashplan.js` → `components/CashPlan.vue`, mapped in `resources/js/page-modules.json`. The estimate (`bias`) is kept in `localStorage` through `loadPrefs()`/`savePrefs()` of `reports/budgetSuggestions.js`, the same entry as the budget check on the budget chart page (`yaffa.budgetSuggestions.prefs`); write it merged with the stored entry, which also holds the budget check's sensitivity.

## Where each figure comes from

All of it is read from `account_monthly_summaries`, through the cash flow report's own read path:

- `CashflowService::monthlyRows($user, null, true, byAccountAndFlow: true)` returns the usual `months` (the cash flow report's all-accounts figures) and, in addition, `rows`: one row per month, account, data type and flow, with the amount in the account's currency and in the base currency (same per-month rate). Both come from the same query and the same conversion, and BigDecimal sums are exact, so the finer grouping doesn't change `months`.
- `total.months` is `months` for the horizon (net = `account_balance`, balance_end = `account_balance_running_total`). Months after the last summary row keep the last running total.
- Per account, rows before the current month (the opening balance row is always one of them) make up `current_balance`, also when the horizon is empty; rows inside it go to their line by flow: `transfer` → transfers, others → income/expense/investment, for recorded (`fact`) and planned rows alike. `recorded` is informational: the sum of the month's `fact` rows, already included in the lines. The 12 months before the horizon (from the account's first recorded month) are returned as `history` in the same shape, with `allocated` 0; their balances are walked back from `current_balance`, so the last past month ends at it. Rows stored before the `flow` column existed (no rebuild yet) go to income or expense by sign, and `run.summaries_outdated` is `true`.

## Allocation of budgets without an account

`CashPlanService::allocate()`:

1. Per category with active budgets without an account: Σ `BudgetService::monthlyAmounts()` per month (base currency; current month = unspent remainder, with one `currentMonthConsumption()` per run). They only give each category's part, per month and direction: the amount that is split is the stored summary row without an account from the same read as `total`. So a budget edited while the report is calculated, or not yet in the summaries, can't make the accounts contradict the total. The horizon ends on the exact `users.end_date`, as in the summary job.
2. Shares from `BudgetService::coveredActuals()`: over the last 12 complete months (`SHARE_WINDOW_MONTHS`), the absolute recorded withdrawals and deposits each active account had in the actuals the category's budget covers under the remainder rule (the category's own, plus those of descendants without a matching budget row), converted to base with the rate of their month. Each month counts equally.
3. Each account gets `amount × its actuals / total`; the last account takes the rounding remainder. A category without such actuals is listed in `allocation[]` with `account_id: null`. `not_assigned` is what is left of the stored rows, so the split is exact. In the response, the last account of a month also takes the difference from rounding to cents (`roundedAllocation()`), so Σ `allocated_base` + `not_assigned` equals the rounded stored rows.
4. The base-currency share is converted into the account's currency with the latest rate (missing rate → 1, listed in `currencies_without_rates`).

`BudgetService::settleBottomUp()` is the single walk over the category tree used by both `currentMonthConsumption()` and `coveredActuals()`: deepest category first; an account's actuals stay at a category that has a row for that account or a row without an account, and move up otherwise.

## Response

Amounts are JSON numbers rounded to 2 decimals (hand-built payload, like the budget check). Shares have 4 decimals. Per month, besides the spec's lines, `allocated_base` is returned, so `net_base − allocated_base` is the cash flow report's figure for the account.

```jsonc
{
  "run": { "computed_at", "bias", "horizon": { "from", "to" }, "base_currency": { "id", "iso_code", "generic_decimal_precision" }, "summaries_outdated" /* rows from before the flow split */, "currencies_without_rates": [] },
  "accounts": [{ "id" /* AccountEntity id */, "name", "currency": { "id", "iso_code", "generic_decimal_precision" }, "current_balance",
                 "plan": { "included", "credit_line" } /* effective flags */,
                 "months": [{ "month", "income", "expense", "investment", "transfers", "allocated", "recorded" /* of which already recorded */,
                              "net_operating", "net", "balance_end", "net_base", "allocated_base" }],
                 "history": [ /* the 12 months before, same fields as months */ ],
                 "band": { "min", "max", "proposed_min", "proposed_max", "proposal_reason" } | null /* null: not reviewed */,
                 "verdict": { "type": "gap" | "within_band" | "safe_to_invest" | "within_limit" /* credit line */, "amount", "month", "first_month" /* gap only: first month below the buffer */, "first_amount", "below_zero_month", "buffer", "provisional", "gap_or_invest": { "<month>": amount } /* one per forecast month, only what it adds: < 0 top up, > 0 can be invested */ } | null }],
  "not_assigned": { "months": [{ "month", "amount" }] },
  "allocation": [{ "category_id", "category_name", "account_id" /* null = not assigned */, "share" }],
  "total": { "months": [{ "month", "net", "balance_end" }], "safe_to_invest", "gap" }
}
```

`total.safe_to_invest` / `total.gap` are the per-account verdict amounts converted to base with the latest rate. A provisional gap (no stored band) contributes only its part below zero to `total.gap`; a provisional credit-line gap contributes nothing. `within_band` and `within_limit` never add to `total.safe_to_invest`. Accounts that are not reviewed have no verdict, so they add to neither.

## Band

- Storage: `accounts.cash_band_min` / `cash_band_max`, `DECIMAL(30,10)` nullable, `MoneyCast` in the account's currency (decimal strings in the accounts API).
- Flags: `accounts.cash_plan_included` (default `true`) and `accounts.cash_plan_credit_line` (default `false`), `boolean` casts, so the accounts API returns them as JSON booleans under `config`. Set through `AccountEntityRequest` (`config.*`, `sometimes|boolean`; an absent key keeps the stored value) and `AccountApiController::storeAccount()`/`updateAccount()`.
- **Seam:** `Account::isCashPlanIncluded()` and `Account::isCashPlanCreditLine()` (false when not included). `CashPlanService`, `CashBandService` and `CashBandRequest` read only these, so a later account kind can change the rule in one place.
- `Account`'s `saving` hook clears the band when an existing account's flags or currency change (`isDirty()`, which compares cast values, so re-saving the same values keeps it). It writes the nulls even if the band was empty when the model was loaded, so a band stored in between is cleared too.
- `PATCH /api/v1/accounts/{accountEntity}/cash-band` (`AccountApiController::patchCashBand()`, `CashBandRequest`, `abilities:write`, `update` policy): `min`, `max` are both required keys; by the account's current flags, `0 ≤ min ≤ max` (normal), `min ≤ max = 0` (credit line), or only both `null` (not reviewed, `prohibited`); both `null` always clears. Setting a band also needs `currency_id` and `credit_line`, the currency and mode it was entered for: they are compared with the account under a row lock, and a difference (e.g. a page opened before the account was edited) gives a 409. A payee/non-account entity gets 400.
- `CashBandService::proposal()` reads the account's recorded standard and investment transactions per day for the window (one query per source and direction), walks back from the balance at the start of the current month, and returns `min`/`max`/`reason`; for a credit line, `min = −percentile(deepest debt)` and `max = 0`. `CashPlanService::band()` adds the stored values. It is not called for an account that is not reviewed.

## Permissions

`GET` is read-only; the PATCH changes only the band. The user's own data only (every query is scoped by `user_id`). `abilities:read` for bearer tokens; pinned in `ApiAbilityEnforcementTest`.
