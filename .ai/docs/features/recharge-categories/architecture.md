# Recharge categories (as built)

Purchases made on behalf of someone else, where reimbursement is expected, are booked to a
category that requires a tag (e.g. a claim number). The tag ties the spend to its reimbursement.
Design decisions: [`specifications/recharge-categories/spec.md`](../../specifications/recharge-categories/spec.md).

## Availability and user setting

- There is no on/off switch. Until a category requires a tag, the feature shows only as the tag requirement on
  the category form, the start date in the user settings and the tolerance on the currency form. The Reports
  menu links, the category list's "Tag requirement" column and the offer of the dashboard widget appear once a
  category requires a tag (`Category::requiringTag()` scope). The report pages stay reachable by URL.
  `tag_requirement` is `sometimes` in `CategoryRequest`, so a client that does not send it keeps the stored value.
- `users.recharge_start_date` (date, nullable): "Recharge tracking start date". Untagged items dated before
  it are not listed; tags whose latest item is before it are not listed. A tag with activity on or after
  the date keeps its **full** balance (items before the date included), so a claim spent before and
  reimbursed after the date shows as settled. Both pages show a note while a start date is set.
  It lets a user adopt tag requirements on a category with years of history without the old untagged
  items flooding the report. Optional in `UserRequest` (`sometimes`) and exposed in
  `window.YAFFA.userSettings` and the settings API response.

## Data

- `categories.tag_requirement` (string, default `none`), cast to `App\Enums\CategoryTagRequirement`:
  - `none`
  - `required`, "Remind me to tag": the tag only adds context, e.g. the name of a trip. Its balance does not matter.
  - `required_nil`, "Tag as a claim (should balance to zero)": the tag links spending to its reimbursement. Only
    tags used in such a category appear on the "Open recharge tags" report.

  Set per category on the category form; not inherited by child categories.
- `currencies.recharge_tolerance` (`DECIMAL(12,4)`, nullable, `MoneyCast`): how far from zero the balance of a settled
  claim may be. Balances are in the base currency, so only the base currency's value is used, also for claims in other
  currencies. Those can differ because of exchange rate changes between spending and reimbursement, which is why users can
  set it higher. `NULL` (default): `Currency::defaultRechargeTolerance()`, one unit of the last decimal place of
  `generic_decimal_precision`, or of the currency's usual decimals if that is not set (0.01 for EUR, 1 for JPY).
  Hidden from serialization, as only the server uses it.
- Exposed in `CategoryResource` (`/api/v1/categories`) and in `/api/v1/reference-data` categories,
  which the transaction form preloads.

## Never a hard block

- No server-side validation: API, quick entry, AI documents and imports save untagged items as usual.
- Transaction form (`TransactionItem.vue`): an item whose category requires a tag and has none shows
  "This category expects a tag" under the tag field.
- `TransactionFormStandard::confirmMissingRequiredTags()` asks "... Save anyway?" before saving.
  Skipped for schedules/budgets (a future instance has no claim reference yet) and templates.
- The set of tag-requiring category ids comes from `loadTagRequiredCategoryIds()` in
  `resources/js/shared/lib/select-data` (empty set if the reference data fails to load).

## Service: `App\Services\RechargeTagService`

- `untaggedItems()` / `untaggedItemCount()`: items of non-schedule withdrawals and deposits in a `required` or
  `required_nil` category with no tag.
- `tagBalances()`: every tag used on at least one non-schedule item in a `required_nil` category.
  Balance = sum of **all** standard (withdrawal/deposit) non-schedule items carrying the tag, in any
  category, deposits `+`, withdrawals `-` (`TransactionType::amountMultiplier()`), converted to the
  base currency with the user's monthly rates (same approach as `AssetOverviewService`).
  `rates_missing` flags a foreign amount added unconverted. Settled = no missing rate **and** `|balance| <= tolerance()`
  (the base currency's recharge tolerance); a tag with a missing rate is never settled, so it is never deactivated or
  counted as settled. An item with several tags counts towards each.
- `deactivateSettled(user, ?ids)`: sets `active = false` on tags that are settled **and** active,
  optionally limited to the given ids; ids of other users, open or inactive tags are ignored.
- `summary()`: counts for the dashboard widget.

## Pages and endpoints

| Route | Purpose |
| ----- | ------- |
| `GET /reports/recharges/untagged` (`reports.recharges.untagged`) | Items missing a tag, with edit links |
| `GET /reports/recharges/open` (`reports.recharges.open`) | Unsettled tags (active or not) with balance; settled active tags with per-row and bulk "Deactivate" |
| `POST /reports/recharges/deactivate-settled` | Form post; optional `tag_ids[]` (`DeactivateSettledTagsRequest`) |
| `GET /api/v1/reports/recharges/summary` (`abilities:read`) | `{enabled:false}` while no category requires a tag; else `untagged_items`, `open_tags`, `settled_active_tags` |

Both pages are server-rendered Blade (`resources/views/reports/recharges/`); `resources/js/recharges/index.js`
only formats `[data-money-amount]` and `[data-date]` with the shared i18n formatters.
Menu: Reports → Missing recharge tags / Open recharge tags. The open tags page shows the tolerance in use, with a link to the base currency.
Dashboard widget: `RechargeSummary.vue`, see
[additional widgets](../dashboard/additional-widgets.md).

## Tests

`tests/Feature/RechargeTagTest.php` (Pest); the summary endpoint is in `ApiAbilityEnforcementTest`.
