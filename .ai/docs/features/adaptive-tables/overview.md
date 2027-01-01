# Adaptive Tables

The target for data tables on small screens: a compact list with two lines per row, instead of a wide table that is scrolled horizontally. It is the same DataTable at every size, so search, filters, sorting and row actions keep working.

**Status:** only the investment list (`resources/js/investments/index.js`) works this way. Other tables are converted when they are reworked anyway. Dense reports, where columns are compared with each other, are better left scrolling.

## Sizes

The width of the table decides, not that of the screen: next to both sidebars, a table has less than 800px on a 1366px screen.

| Size | Table width | Content |
|---|---|---|
| `full` | from 1000px | Every column |
| `medium` | 576–999px | Secondary columns are hidden, the important ones of them move under the name |
| `narrow` | below 576px | Name, key figure and actions, with the details as a second line |

## What to show on a phone

1. **Name**, as a link to the details page. It wraps here; on wider tables it stays on one line.
2. **State**, only where it is an exception: an "Inactive" badge after the name. The flag is changed in the row menu. A state that is changed for many rows in a row (reconciled) keeps its one-tap icon in a column of its own, away from the link and the row menu, as a missed tap would change data. See `.ai/docs/features/state-icons/overview.md`.
3. **The key figure** (value, balance), right-aligned, with what it is made of below it (quantity × price).
4. **Row actions**, as the ⋮ menu.
5. Identifying details (group, symbol) under the name. Leave out what is only needed on the details page (ISIN).

- No horizontal scrolling at 390px.
- Tap targets are at least 40 × 40px.
- The header stays, so the remaining columns can be sorted. Titles of icon columns are hidden visually, but kept for screen readers.
- Hidden columns are still searched.

## How to build it

1. Put `adaptive-table` and `data-table-size="full"` on the element around the table.
2. Set `autoWidth: false`, and add the classes to `className` of the columns:

| Class | Effect |
|---|---|
| `adaptive-wide` | Column of `full` only |
| `adaptive-medium` | Column of `full` and `medium` |
| `adaptive-name` | Wraps in `narrow` |
| `adaptive-icon` | Single clickable icon: narrow column with a large tap target in `narrow` |

3. In the `display` output of the remaining columns, add the data of the hidden ones. Escape it with `escapeHtml()`.

| Class | Shown in |
|---|---|
| `adaptive-details` | `medium` and `narrow` |
| `adaptive-details-narrow` | `narrow` only |
| `adaptive-badge-narrow` | `narrow` only, for a `.badge` after the name |

4. Call `initializeAdaptiveTable(table)` from `@/shared/lib/datatable`.

Hide columns only with these classes, not with CSS: DataTables keeps the header in a separate table with fixed column widths, which would no longer match the body.

The styles are in `resources/sass/_custom.scss`, shared by both theme looks. `tests/PEST/Pages/Investments/InvestmentListAdaptiveTableTest.php` covers the sizes, the column alignment and the toggle.
