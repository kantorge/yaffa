# Cash plan — tests

| Test | Covers |
|---|---|
| `tests/Feature/CashPlanConsistencyTest.php` | The consistency contract: per month, `total.net`/`total.balance_end` equal the cash flow report's all-accounts figures; per account, `net_base − allocated_base` (and, for the base-currency account, `net − allocated` and the balance less cumulative allocated) equal the cash flow report filtered to that account; Σ allocated + not assigned equals the summary rows without an account. Also: allocation shares (with currency conversion), a category without history goes to "Not assigned", inactive accounts get no row or share, gap and safe-to-invest verdicts, the GET writes nothing, busy response, `months` validation, 422 without a base currency, the page renders. |
| `tests/Feature/CashBandTest.php` | Proposal (drawdown P90, median outflow), too little history, past months in the forecast's shape and continuous with it, the outdated-summaries flag, verdict against a stored band (safe to invest, gap, idle, outdated, provisional), PATCH validation and clearing, other users' accounts and non-accounts refused. |
| `tests/Feature/API/CashflowRegressionTest.php` | The cash flow golden files, unchanged by the `byAccountAndFlow` mode. |
| `tests/Feature/BudgetRemainderTest.php` | The remainder rule shared with the allocation (`settleBottomUp()`). |
| `tests/Feature/API/ApiAbilityEnforcementTest.php` | `reports.cash-plan` needs `read`, `accounts.cash-band` needs `write`. |

Data comes from `tests/Fixtures/cashflowFixture.php` (shared with the cash flow regression test): two accounts (USD base, EUR), recorded transactions, schedules with a transfer and an investment purchase, budgets with and without an account. Its optional `$extend` callback adds data before the summaries are built.

Manual check: rebuild the summaries, then open the cash plan and the cash flow report (forecast on) side by side. The totals match month by month, and one account matches once its allocated line is taken out ("Open in cash flow" opens the matching view).
