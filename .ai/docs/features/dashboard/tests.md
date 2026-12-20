# Dashboard: Test Coverage Map

Covers the widgets and their shared card (`resources/js/shared/ui/WidgetCard.vue`). The dashboard has no
authorization of its own, except that the saved layout belongs to the user: access rules are enforced by the API
endpoints it calls.

Browser tests run with `vendor/bin/sail php vendor/bin/pest --testsuite=Browser` and on every pull request that
touches `resources/**` (`.github/workflows/test-e2e.yml`).

## Existing coverage

| Rule | Expected behavior (and deny case) | Evidence | Type |
|---|---|---|---|
| Dashboard loads | No JavaScript errors or console output | `DashboardSmokeTest`: shows the dashboard | browser |
| Close is temporary, dismiss is permanent | Closed widget returns after reload; dismissed onboarding card does not | `DashboardSmokeTest`: hides a closed widget | browser |
| Outdated schedule items are not usable | No popover while the list reloads after a skip; the viewed month is kept | `DashboardSmokeTest`: stays on the viewed calendar month | browser |
| Overlapping schedule reloads | An older response does not replace a newer one | `DashboardSmokeTest`: ignores an outdated schedule list | browser |
| Featured template can be used | A transaction is recorded from the dashboard | `TransactionTemplateTest` | browser |
| Skip is limited to own schedules | Another user's schedule is refused | `TransactionApiControllerTest::test_cannot_skip_other_users_scheduled_transaction` | feature |
| Suggestion accepts own categories only | Another user's category is refused | `PayeeApiControllerTest::test_cannot_accept_default_category_suggestion_with_other_users_category` | feature |
| Waterfall groups | Valid combinations only | `ReportApiWaterfallGroupsTest` | feature |
| Layout is stored per user | Other users are not affected; unknown keys are dropped; invalid layouts are refused; `null` and an empty list stay distinct | `DashboardLayoutTest` | feature |
| Onboarding dismissal and layout | Undone only on `restore_onboarding`, together with the layout or not at all; a layout that merely contains the card leaves the dismissal alone | `DashboardLayoutTest`, `DashboardCustomizationTest` | feature, browser |
| Layout endpoint needs the `settings` ability | Other tokens are refused | `ApiAbilityEnforcementTest` | feature |
| Preference keys | Letters, digits, `-` and `_` only, at most 100: a `dashboardWidgetSeen-` key is printed into the page | `UserPreferenceKeyTest` | feature |
| Layout rules | Unknown or duplicate widgets dropped, minimum width, order, keyboard moves, "new" marks | `layout.test.js` | JS unit |
| Customizing on a wide screen | Add, remove, move (mouse and keyboard) and resize are kept after reload; reset follows the default again | `DashboardCustomizationTest` | browser |
| Unknown widgets | Not shown, but kept on save; a reset drops them | `layout.test.js`, `DashboardCustomizationTest` | JS unit, browser |
| Editing while saving | Locked until the request ends; goes on after a failed save | `DashboardCustomizationTest` | browser |
| Cancel | Asks only if something has changed, then discards. Unknown widgets dropped by a reset count as a change, also for the warning on leaving the page | `DashboardCustomizationTest` | browser |
| Customizing on a phone | Reorder and remove; columns and widths are kept | `DashboardCustomizationTest` | browser |
| Widgets keep their place and height | No suggestion, AI provider or base currency: a message is shown; an empty month is as tall as a chart | `DashboardCustomizationTest` | browser |

## Proposed tests

| Case | Assertion | Type |
|---|---|---|
| Guided tours on the nine other pages using the onboarding card | The tour opens, the card closes | browser |
| Waterfall: fast month switching | A late response for an earlier month is ignored | browser |
| "New" mark | Disappears after the gallery was opened (needs a widget with `announce`) | browser |
| Waterfall: failed request | Error row is shown; switching month recovers | browser |

## Gaps: documented but unverified

1. Account balances: the "still calculating" message, and the switch from it to data.

Manual: dragging by touch, dark mode, narrow window, keyboard use of the calendar popover.
