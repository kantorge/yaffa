# Cash plan

Extracted from the code. Where this differs from `.ai/docs/specifications/cash-plan/specification.md` (design intent), the code and this folder win. All four phases of the spec are built, including the min/max band.

## Feature Summary

A report page (Reports → Cash plan) that answers, per active account and for the coming months: how much comes in, how much goes out, and therefore how much has to be topped up (**gap**) or can be moved out and invested (**safe to invest**). It never contradicts the cash flow report: every figure both reports show is equal, and the one deliberate difference (the account's share of budgets without an account) is its own line.

Nothing is stored and nothing is moved: the user decides and records.

## Target User

A self-hoster who keeps schedules and budgets up to date and wants to know, per account, whether to top it up or move money out.

## What the page shows

- **Totals:** safe to invest and gap over all accounts (in the base currency), and the number of accounts outside their band (a gap, or idle).
- **Projected balance chart:** all accounts (the cash flow report's own figures) or one account; monthly change as columns, balance as a line.
- **Per-account table:** current balance, band (stored, or the proposal in grey), verdict ("Top up 450 by March" / "420, lowest in March"), a link to the cash flow report for the same account with forecast on. Expanding a row shows the months: recorded, income, expense, investment, allocated (in italics, with the note "not in the cash flow report for this account"), transfers, net, balance.
- **Budgets without an account:** the category → account shares used for the allocated line, and the categories that went to "Not assigned".
- **Horizon:** 3–24 months (default 12), cut at the user's end date.

## Lines, per account and month, in the account's currency

| Line | Meaning |
|---|---|
| `recorded` | Recorded transactions in that month (this month so far, and future-dated ones) |
| `income`, `expense`, `investment` | Scheduled transactions and the account's own budgets, by flow |
| `transfers` | Scheduled transfers (in > 0, out < 0) |
| `allocated` | The account's share of the budgets without an account |
| `net_operating` | income + expense + investment + allocated |
| `net` | recorded + net_operating + transfers |
| `balance_end` | Balance at the end of the month |

`current_balance` is the balance at the **start** of the current month, before this month's recorded transactions (the first month's `balance_end` = `current_balance` + its `net`).

## Band and verdict

Each account can have a stored band: `cash_band_min` (the buffer to keep) and `cash_band_max` (the level above which money is idle), in the account's currency. Both are set or both are empty. The user edits it in the expanded account row ("Use proposal", edit, "Clear band"); the chart shades it (fainter while it is only the proposal).

- **Low point:** the lowest `balance_end` over the horizon, and its month.
- **gap:** the low point is below the buffer. Amount: buffer − low point, needed by that month.
- **safe_to_invest:** otherwise. Amount: low point − buffer, i.e. what can leave the account today without the forecast going below the buffer.
- **idle:** the current balance is above the maximum. Shown as an extra badge, and counted as outside the band.
- **provisional:** no band is stored. The buffer is then the proposed minimum (0 when there is no proposal), and the maximum for `idle` the proposed maximum.

### Proposal (`CashBandService`, tolerances in `config('yaffa.cash_plan')`)

Computed on every run from recorded transactions, never stored automatically.

- **proposed_min:** P90 (nearest rank) of the monthly intra-month drawdown over the last 12 complete months: the balance at the start of the month minus the lowest end-of-day balance in it.
- **proposed_max:** proposed_min + the median monthly outflow (transfers out and investment purchases included).
- **No proposal** (`proposal_reason: insufficient_history`) with fewer than 6 complete months of history; with 6–11 months, the window is the months there are.
- **outdated:** a band is stored and its minimum or maximum differs from the proposal by more than 20 %.

## Known differences from the cash flow report

- **Allocated:** the cash flow report shows budgets without an account only in the all-accounts view. The cash plan splits them across accounts. Σ allocated + not assigned equals the cash flow report's rows without an account.
- **Currency:** per-account figures are in the account's currency; the cash flow report shows base currency, converted with the rate of each month. `net_base` uses that same conversion.
- **Inactive accounts:** they are part of the all-accounts total (as in cash flow), but get no row and no allocation share.
