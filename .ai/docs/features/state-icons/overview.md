# State Icons

Each kind of state has its own shape, so users can tell them apart without the column title, which is hidden or far away on small screens.

| State | Looks like | Changed by |
|---|---|---|
| **Active flag of an asset**, where it can be changed | Switch: `fa-toggle-on` green, `fa-toggle-off` grey. `activeFlagIcon()` in `@/shared/lib/datatable` | Click on the icon |
| **Active flag of an asset**, where it is only shown | "Inactive" badge (`badge text-bg-secondary`) after the name; nothing if active | Row menu: "Set as inactive" / "Set as active" |
| **Reconciled flag of a transaction** | Round: `fa-check-circle` green, `fa-circle` blue, with the class `reconcile` | Click on the icon |
| **Other yes/no values** | Square: `booleanToTableIcon()` | Not by the icon |

## Active flag

- Inactive is grey, not red: it is a choice of the user, not an error.
- The badge is a word, so it needs no explanation. It marks the exception, as most listed assets are active.
- The title of the icon names the state ("Active"), not "Yes".

## Reconciled flag

Looks and works similarly, but means something else: a transaction was checked against a statement.

- Never use the switch or the "Inactive" badge for it, and never the round icons for the active flag.
- Keep the one-click toggle at every screen size, also if its table becomes an adaptive table: users reconcile many transactions one after the other, so a row menu would be too slow.
- Both states stay visible. Not reconciled is work to do, not an exception to be marked.

## Status

Only the investment list follows the rule for the active flag. Accounts, payees, categories, tags, AI hints and category learning still use the square icons for a clickable active flag, and the search page mixes several forms. They are converted when they are reworked anyway. The reconciled flag already follows the rule in the account lists.
