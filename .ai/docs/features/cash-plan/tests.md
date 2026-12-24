# Cash plan — tests

| Test | Covers |
|---|---|
| `tests/Feature/CashPlanConsistencyTest.php` | The consistency contract: per month, `total.net`/`total.balance_end` equal the cash flow report's all-accounts figures; per account, `net_base − allocated_base` (and, for the base-currency account, `net − allocated` and the balance less cumulative allocated) equal the cash flow report filtered to that account; Σ allocated + not assigned equals the summary rows without an account, to the cent, also when a budget was edited or deleted without a rebuild. A budget due after `end_date` in its month is left out. Also: allocation shares (with currency conversion), a category without history goes to "Not assigned", inactive accounts get no row or share, gap and safe-to-invest verdicts, an account that is not reviewed (null band and verdict, out of the totals; months, history, `total.months`, allocation and the other accounts identical with and without the flag; "not reviewed" wins over the credit-line flag), the GET writes nothing, busy response, `months` validation, 422 without a base currency, the page renders. One rate lookup per currency and month; no extra query per budgeted subcategory. |
| `tests/Feature/CashBandTest.php` | Proposal (drawdown P90, median outflow), too little history, past months in the forecast's shape and continuous with it, the outdated-summaries flag, verdict against a stored band (safe to invest, gap, idle, outdated, provisional), PATCH validation and clearing, other users' accounts and non-accounts refused. A band that doesn't fit the column is a 422. The band is cleared when the account's currency changes, also a band stored after the editor loaded the account. A band entered for another currency or mode gives a 409; clearing always works. Flags: the band is cleared when a flag changes (form and model) and kept when the form re-saves the same flags; the flags are booleans in the accounts API; `CashBandRequest` per flag state; the edit form shows the stored band read-only with a link to the cash plan. Credit line: the proposed limit for all three estimates, the history rule, `within_limit` and over-limit `gap` verdicts, and the totals (a stored limit counts, a proposed one doesn't). |
| `tests/Feature/AccountTest.php` | The account form's create/update paths, unchanged by the flags (they are optional keys). |
| `tests/Feature/API/CashflowRegressionTest.php` | The cash flow golden files, unchanged by the `byAccountAndFlow` mode. |
| `tests/Feature/BudgetRemainderTest.php` | The remainder rule shared with the allocation (`settleBottomUp()`). The stored budget rows follow every change that can move a remainder: a budget added, changed or deleted, a category moved, deleted or merged, a transaction that changes date, type or account; transfers and users without an active budget queue nothing. The summary job holds its bucket's lock from delete to insert. |
| `tests/Feature/Console/CalculateAccountMonthlySummariesCommandTest.php` | Recalculating one account cancels no pending batch of the user. |
| `tests/PEST/Pages/Reports/ChartRenderingTest.php` | The chart is drawn; a failed draw shows a message and Retry draws it. |
| `tests/Feature/API/ApiAbilityEnforcementTest.php` | `reports.cash-plan` needs `read`, `accounts.cash-band` needs `write`. |

Data comes from `tests/Fixtures/cashflowFixture.php` (shared with the cash flow regression test): two accounts (USD base, EUR), recorded transactions, schedules with a transfer and an investment purchase, budgets with and without an account. Its optional `$extend` callback adds data before the summaries are built.

Manual check: rebuild the summaries, then open the cash plan and the cash flow report (forecast on) side by side. The totals match month by month, and one account matches once its allocated line is taken out ("Open in cash flow" opens the matching view).

## Gaps: documented, not verified by a test

- The page's own logic in `CashPlan.vue` (`outsideCount`, `canSave`, `verdictText`, `rangeBar`) has no JS test. `outsideCount` repeats the rule of `total.gap`, so the two can drift apart.
- The horizon cut at a user's `end_date` that is already in the past (empty `months`).
- Response time with a long history. The tests pin what drives it (one rate lookup per currency and month, no query per budgeted subcategory), not a duration.
