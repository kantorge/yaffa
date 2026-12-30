# Cash plan

Extracted from the code. Where this differs from `.ai/docs/specifications/cash-plan/specification.md` (design intent), the code and this folder win. All four phases of the spec are built, including the min/max band.

## Feature Summary

A report page (Planning → Cash plan) that answers, per active account and for the coming months: how much comes in, how much goes out, and therefore how much has to be topped up (**gap**) or can be moved out and invested (**safe to invest**). It never contradicts the cash flow report: every figure both reports show is equal, and the one deliberate difference (the account's share of budgets without an account) is its own line.

Nothing is stored and nothing is moved: the user decides and records.

## Target User

A self-hoster who keeps schedules and budgets up to date and wants to know, per account, whether to top it up or move money out.

## What the page shows

- **Totals:** safe to invest and gap over all accounts (in the base currency), and the number of accounts outside their band (a gap, or safe to invest). Accounts that are not reviewed are left out of all three.
- **Projected balance chart:** all accounts (the cash flow report's own figures) or one account; monthly change as columns, balance as a line.
- **Per-account table:** balance at month start (under the account name), band (stored, or the proposal in grey), range bar (one scale per account: the month-start balance, the forecast's lowest and highest month-end balance as bullets, the band as a segment, solid when stored and striped while only proposed; computed in the page from the response), verdict ("Top up 450 by March" / "Top up 120 this month, 450 in total by March" / "420, lowest in March"), a link to the cash flow report for the same account with forecast on, and a button to edit the account. Expanding a row shows the last 12 months and the forecast in one table with the same columns: income, expense, investment, allocated (in italics, with the note "not in the cash flow report for this account"; 0 for past months), transfers, net, recorded, balance. Past months are greyed and this month is marked, so recorded history leads straight into the forecast.
- **Verdict filter** (header of the per-account table): one toggle per verdict label, with the number of accounts that carry it. An account is listed when any of its labels is selected ("Provisional" is a label of its own). The default is "All reviewed", which hides the accounts that are not reviewed; choosing a verdict replaces it, "Not reviewed" can be added to either, and an empty selection returns to the default. It affects only the table, not the totals, the chart or the allocation, and is not remembered between page loads. The labels come from `resources/js/reports/verdictLabels.js`, for the badges and the filter alike.
- **Budgets without an account:** the category → account shares used for the allocated line, and the categories that went to "Not assigned".
- **Horizon:** 3–24 months (default 12), cut at the user's end date.

## Lines, per account and month, in the account's currency

| Line | Meaning |
|---|---|
| `income`, `expense`, `investment` | Recorded transactions plus scheduled transactions and the account's own budgets, by flow. Past months are recorded only, future months planned only, this month both |
| `transfers` | Transfers, recorded and scheduled (in > 0, out < 0) |
| `recorded` | Informational: the part of `net` that is already recorded. All of a past month, part of this month, normally nothing later (only future-dated transactions) |
| `allocated` | The account's share of the budgets without an account |
| `net_operating` | income + expense + investment + allocated |
| `net` | net_operating + transfers |
| `balance_end` | Balance at the end of the month |
| `verdict.gap_or_invest` | Part of the verdict, by month (column "Top up / Invest"; "–" when absent or 0). Forecast months of a reviewed account only. Each month holds only what it adds to the months before it, so the amounts can be summed and followed one by one. Negative: the top-up needed to stay at or above the buffer (for a credit line, within the limit), less the earlier top-ups; the sum is a gap verdict's `amount`, the first one its `first_amount`. Positive (never for a credit line): what becomes free because no later month needs it, i.e. the rise of (lowest balance from this month on − the band's maximum); the first month equals a safe-to-invest verdict's `amount`. Nothing is free while a gap is ahead, so top-ups come first; a top-up is not offered back as investable after the account recovers |

`current_balance` is the balance at the **start** of the current month, before this month's recorded transactions (the first month's `balance_end` = `current_balance` + its `net`).

## How the cash plan treats an account

Two independent flags on the account, set in the account's add/edit form (section "Cash plan"), reachable from the report with the "Edit account" (pencil) button of each row, which opens the form in a modal on the page; saving it reloads the plan:

- **Reviewed** (`cash_plan_included`, default on). When off, the account gets no band and no verdict (`band` and `verdict` are `null`, no proposal is computed) and is left out of `total.safe_to_invest`, `total.gap` and the outside-band count. It stays in everything else: its months and history, `total.months`, the chart and the allocation shares of budgets without an account (taking it out of the allocation would move its share onto other accounts and break the consistency contract). The page shows a "Not reviewed" badge, a muted "Not reviewed" text instead of the band and range bar, and no band editor.
- **Credit line** (`cash_plan_credit_line`, default off). The band is a credit limit: `[-limit, 0]`. See below.

The account's edit form also shows the stored band read-only ("Band: min – max", or "Credit limit" for a credit line), with a link to the cash plan: the band is edited only in the report, next to its proposal.

If both are set, "not reviewed" wins and the credit-line flag is ignored. Changing either flag, or the account's currency, clears the stored band (an `Account` `saving` hook, so the form and any other write path behave the same). The response carries `plan: { included, credit_line }` per account, with the effective values (`credit_line` is `false` when not reviewed). The flags describe how the cash plan treats an account, not what the account is.

## Band and verdict

Each account can have a stored band: `cash_band_min` (the buffer to keep, called "minimum" on the page) and `cash_band_max` (the level above which money can be invested), in the account's currency. Both are set or both are empty. The current proposal is shown next to the inputs, with its explanation in plain words as a tooltip. The user edits it in the expanded account row ("Use proposal", edit, "Clear band"); the chart shades it (fainter while it is only the proposal).

- **Low point:** the lowest `balance_end` over the horizon, and its month.
- **gap:** the low point is below the buffer. Amount: buffer − low point (the deepest shortfall, in the low point's month). `first_month` / `first_amount` give the first month whose end balance is below the buffer and its shortfall: that is the deadline, and the page says "this month" when it is the current one. Month-end granularity: a dip inside a month isn't seen.
- **Below zero vs below buffer:** a gap is a shortfall against the buffer, not necessarily a negative balance. `buffer` is returned in the verdict, and `below_zero_month` is the first month whose end balance is negative (`null` if none). The page shows the red "Gap" badge only when the balance goes negative, an amber "Below minimum" badge otherwise, and a line with the minimum under the message.
- **Totals:** while a gap is provisional (no stored band, so the buffer is only a proposal), `total.gap` and the outside-band count include only the part below zero. With a stored band the whole shortfall counts.
- **safe_to_invest:** the low point is above the maximum. Amount: low point − maximum, i.e. what can leave the account with the forecast still at the top of the band or above. Without a band or a proposal, the maximum is the buffer (0). Counted as outside the band, if there is a stored or proposed one.
- **within_band:** otherwise. Nothing to top up, nothing to invest; adds to neither total. Amount: the headroom (low point − buffer). Shown as a neutral badge with "Lowest balance 420 in March". A high balance now doesn't matter if the forecast brings it back into the band: only the low point is judged.
- **provisional:** no band is stored. The buffer is then the proposed minimum (0 when there is no proposal), and the maximum the proposed maximum.

### Credit line

The band is `[-limit, 0]` (`cash_band_min = -limit`, `cash_band_max = 0`); the editor shows one "Credit limit" input, a positive number. The page never calls it a band or shows a negative limit. Instead of the range bar, a usage bar shows the highest forecast month-end debt as a part of the limit, with "Peak debt 1,800 of 2,000 in March" below it: red and full when over the limit, striped while the limit is only proposed. Without a stored or proposed limit there is no bar. The buffer is the band's minimum, i.e. minus the limit.

- **gap:** the low point is below minus the limit. Amount: the overshoot. Shown as a red "Over limit" badge.
- **within_limit:** otherwise. Amount: the headroom (low point + limit). Shown as a neutral "Within limit" badge. It is never `safe_to_invest` and never adds to `total.safe_to_invest`.
- **Totals:** a breach of a stored limit counts in `total.gap` and in the outside-band count, as for other accounts. A breach of a *proposed* limit counts nothing: a negative balance is normal for these accounts, so the "below zero" exception doesn't apply.

### Proposal (`CashBandService`, settings in `config('yaffa.cash_plan')`)

Computed on every run from recorded transactions, never stored automatically.

- **proposed_min:** P90 (nearest rank) of the monthly intra-month drawdown over the last 12 complete months: the balance at the start of the month minus the lowest end-of-day balance in it.
- **proposed_max:** proposed_min + the median monthly outflow (transfers out and investment purchases included).
- **Estimate** (`bias`, as in the budget check): `neutral` as above; `conservative` keeps more cash (the worst month's drawdown instead of P90, the P75 month's outflow instead of the median); `conservative_rounded` also rounds both up to two significant digits. It changes only the proposal, so the provisional verdicts follow it; a stored band is never touched. The choice is remembered in the browser and shared with the budget check. Percentiles: `conservative_*_percentile` in `config('yaffa.cash_plan')`.
- **No proposal** (`proposal_reason: insufficient_history`) with fewer than 6 complete months of history; with 6–11 months, the window is the months there are.
- **Credit line:** the proposed limit is the same percentile of the monthly **deepest debt**, `max(0, −lowest end-of-day balance in the month)`; `proposed_min = −limit`, `proposed_max = 0`. `neutral` uses `drawdown_percentile`, `conservative` the worst month, `conservative_rounded` also rounds the limit up to two significant digits. Same history rules.
- **A stored band is never judged against the proposal.** The two may differ on purpose, so there is no warning; the editor shows the current proposal next to the inputs.

## Known differences from the cash flow report

- **Allocated:** the cash flow report shows budgets without an account only in the all-accounts view. The cash plan splits them across accounts. Σ allocated + not assigned equals the cash flow report's rows without an account.
- **Currency:** per-account figures are in the account's currency; the cash flow report shows base currency, converted with the rate of each month. `net_base` uses that same conversion.
- **Inactive accounts:** they are part of the all-accounts total (as in cash flow), but get no row and no allocation share.
