# Inflation Rate

## Feature Name

Historical Inflation Rates

## Feature Summary

An Inflation Rate is the recorded inflation of one calendar year, owned by a user. Reports can use the rates to show past amounts in the prices of the year after the latest recorded one (usually the current year), so that amounts from distant years become comparable. The feature is optional: without rates, nothing changes in the reports.

It is **not** related to the inflation assumption of budgets and schedules. That one projects future amounts of a single budget or schedule; this one restates recorded, past amounts.

---

## User Problem

- Over many years, raw amounts are not comparable. An increase can be the result of inflation or of changed habits.
- Example: is the yearly cost of eating out growing faster than prices in general?
- Example: how do family holidays, tagged across categories and years, compare to each other?

---

## Core Logic / Rules

- There is at most one rate per user and year (unique index on `user_id, year`). The year is between 1900 and the current year.
- `rate` is a percentage, `DECIMAL(6,2)`, cast with `DecimalCast:2` (a decimal string in the API). It must be greater than -100 and at most 1000; negative values mean deflation. The cap keeps the compounded factors finite (an overflowing factor cannot be JSON-encoded and would break every page).
- A rate is the **inflation of its own year** (the published annual figure). It converts the amounts of that year to the prices of the next year: the 2025 rate converts amounts of 2025 to the prices of 2026. This lets the current year, which has no published rate yet, be the reference year. Strictly, the annual average rate of a year compares it to the previous year, so this is a one-year-lag approximation; it is accepted for display estimates.
- The **reference year** is the year after the latest recorded year. Its factor is 1. Later amounts, including future budgets and schedules, are not changed.
- The factor of an earlier year is the product of `1 + rate / 100` for that year and every later year with a rate. With 10% for 2024 and 20% for 2025, the factors are 1 (2026), 1.2 (2025) and 1.32 (2024).
- A year without a rate counts as 0%. Years before the first recorded year use the earliest factor. Both understate older amounts, so when the adjustment is on and the displayed data has such years, the reports show "Not all years have an inflation rate set", linking to the inflation rates page.
- Factors are constant within a calendar year; there is no monthly interpolation.
- Amounts are converted to the base currency first, at their historical exchange rate, and then adjusted. The rates must therefore describe the **base currency**. If the base currency changes and the user has rates, a warning asks the user to review them. The rates are not changed automatically.
- Adjusted amounts are estimates for display. They are never stored.

---

## Technical Description

### Backend

- `App\Services\InflationAdjustmentService`
  - `forUser()` returns `{reference_year, factors, missing_years}`, or `null` without rates. `missing_years` only has the gaps between recorded years. It compounds with `InflationCalculator::applyAnnualRate()`, which is shared with budgets and schedules.
  - `factorForYear()` is the server-side lookup.
- `JavaScriptVariablesComposer` exposes the result of `forUser()` as `window.YAFFA.userSettings.inflation`. It is one small query per page, without a cache.
- `AssetOverviewService` returns the lifetime totals of payees and categories in both versions (`*_total` and `*_total_adjusted`). This is done on the server, because the browser only has the transactions of the selected date range.

### Frontend

- `resources/js/shared/lib/inflation/` has pure helpers, with `node:test` tests. **`inflationFactor()` must follow the same rules as `InflationAdjustmentService::factorForYear()`.**
- `resources/js/shared/ui/reports/InflationSwitch.vue` is the "Apply inflation" toggle. It renders rows of a flush list group: the toggle row, and a separate warning row about missing rates that links to the rates page in a new tab. It renders nothing without rates. The popover names the reference year. It is placed in a sidebar card: "Chart controls" on the budget chart, "Actions" on find transactions and the payee and category pages (not in `TransactionReportTabs`).
- The choice is stored in `localStorage` (`yaffa.inflationAdjusted`), and is shared by all reports in the browser. It is off by default, and ignored without rates.

| Where | How |
| --- | --- |
| Find transactions, payee and category pages | `TransactionReportTabs` passes adjusted transactions to the summary, timeline, category charts and waterfall. Only `currencyRateToBase` and the items' `amount_in_base` are scaled. Scaling `cashflow_value` as well would adjust twice. |
| Monthly breakdown | Adjusts its own aggregate, not its input. Its session cache must only have unadjusted values, and the report can be displayed from that cache without loading transactions. |
| Payee and category overview cards | Switch between the two totals returned by the server. The page owns the state, so one switch controls the card and the tabs. |
| Budget chart | Adjusts the monthly rows after `spreadBudget()` and before they are grouped by quarter or year, so every month uses its own year. The recommended series is adjusted too. `rawData` stays unadjusted. |

Not adjusted: transaction lists, the detail tables of the budget chart, budget suggestions, cash flow (a yearly factor would add a step to its balance lines every January), the dashboard waterfall (a single period), and the investment, schedule and account pages.

---

## API

| Method and path | Ability |
| --- | --- |
| `GET /api/v1/inflation-rates` (newest first) | `read` |
| `POST /api/v1/inflation-rates` | `write` |
| `PATCH /api/v1/inflation-rates/{inflationRate}` | `write` |
| `DELETE /api/v1/inflation-rates/{inflationRate}` | `write` |

`InflationRatePolicy` limits changes to the owner. Both fields (`year`, `rate`) are required when creating and updating.

The payee and category overview endpoints include the adjusted totals (`null` without rates). Other report endpoints only return unadjusted amounts.

The web page is `/inflation-rates` (Settings > Historical inflation rates). Its explanation is a guided tour in the onboarding card (topic `InflationRates`).

---

## Edge Cases / Constraints

- The rates are general, not specific to a category. If adjusted spending grows, it grew faster than prices in general. This can still be caused by the prices of that category, not only by habits.
- The budget chart takes the year of a month from the `period` value in the API response. `BudgetChartService` returns it as a date, which is converted to UTC. If `APP_TIMEZONE` is ahead of UTC, `period` falls on the last day of the previous month. This shifts the chart by a month even without the adjustment, and January also gets the factor of the previous year.

---

## Possible Extensions

Not built: rates per currency or category (can be added later as a nullable column), a selectable reference year, importing rates, MCP tools (the API can be wrapped), adjusted values in other endpoints, and a report that compares tags side by side.

---

## Tests

- `tests/Feature/InflationRateTest.php`: page, API, ownership, validation, and the base currency warning
- `tests/Feature/Services/InflationAdjustmentServiceTest.php`: factors, gaps, deflation, and years outside the recorded range
- `tests/Feature/PayeeCategoryShowPagesTest.php`: lifetime totals, also through the overview endpoints
- `tests/Feature/API/ApiAbilityEnforcementTest.php`: token abilities
- `resources/js/shared/lib/inflation/index.test.js`: frontend helpers
