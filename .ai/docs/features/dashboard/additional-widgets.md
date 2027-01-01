# Additional Dashboard Widgets

Widgets that are not part of the default layout: users add them from the gallery, where they are marked as new
(see [customization](customization.md)). Amounts are in the base currency, except that free cash shows an account
in another currency with its amount in that currency, then in the base currency. Without a base currency, each widget
shows a message with a link to the currencies.

| Widget (`type`) | Shows | Source |
|---|---|---|
| This month (`currentMonth`) | Income, expenses, result; spent against budgeted | `GET /api/v1/summary` |
| Investment portfolio (`investmentPortfolio`) | Value of each held investment and its share of the total | `GET /api/v1/investments/summary?active=all` |
| Investment portfolio chart (`investmentPortfolioChart`) | Total, and a pie chart by investment | same |
| Portfolio by investment group (`portfolioByGroup`) | Total, and a pie chart by investment group | same |
| Portfolio by account (`portfolioByAccount`) | Total, and a pie chart by the account that holds the investments | same, `holdings` |
| Free cash on investment accounts (`freeCash`) | Cash on each account that holds investments, and the total | `GET /api/v1/accounts/balance` |
| Recharges (`rechargeSummary`) | Items without a tag, open claims, settled tags to deactivate. Offered only if a category requires a tag | `GET /api/v1/reports/recharges/summary` |

The pie charts have no labels or legend: hovering a slice shows its name, value and share. Assistive technology gets the slices as a hidden list. In the list widgets, the whole row links to the investment or account.

## Rules

- **This month**: transfers, scheduled items and investment transactions are not counted. "Spent" covers only the categories that have an active budget, so it can be lower than the expenses; the row is left out if nothing is budgeted. If an exchange rate is missing, the API refuses the whole summary (`MISSING_CURRENCY_RATE`), and the widget explains it with a link to the currencies.
- **Portfolio widgets** (`resources/js/dashboard/portfolio.js`, one request per page for all of them): held means a quantity other than zero, so inactive investments that are still held are included. `value_base` of the API is quantity × latest price × latest monthly average rate, as a decimal string, or `null` if the price or the rate is missing. `holdings` splits the quantity (and the value) by account. The account widget uses these, not the stored monthly account summaries, which are recalculated only up to the last transaction of an account.
- **What counts**: the value of an investment counts in totals, shares and pie charts only if it is known and above zero. A pie chart cannot show a negative share, and a negative quantity is a data error (more sold or removed than bought or added). In the list, an investment that does not count shows a warning instead of its share, with the reason; in the list and every chart, the total gets a warning. If no held investment counts, the charts show a message
  (check prices and exchange rates) instead of a total and an empty chart; the list still shows its rows. Group slices are sums of the investments that count. Shares below 0.05% show as "<0.1%".
- **By account**: an account can hold a negative quantity of an investment that is positive overall, if it was sold from another account than it was bought in. The value of the investment is then split over the accounts with a positive quantity, in proportion to it (`toAccountItems()`), and the total gets a warning. Counting each account's holding on its own would count the positive side in full. All portfolio widgets show the total of the investments (`toPie()`), not the sum of their slices, which can round differently.
- **Free cash**: active accounts with an investment value other than zero, and with cash above zero after rounding to the decimals of the account's currency. Accounts with a negative balance are therefore not listed, and do not reduce the total. As in the account balance widget, a missing exchange rate counts as 1.
- This month and free cash wait while account summaries are being recalculated (`pollUntilReady`). A response that arrives after the widget was removed is ignored.
- The investment summary reads the investments and their holdings in one transaction, so that the holdings add up to the quantity.
