# Dashboard: Test Coverage Map

Covers the widgets and their shared card (`resources/js/shared/ui/WidgetCard.vue`). The dashboard has no
authorization of its own: access rules are enforced by the API endpoints it calls.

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

## Proposed tests

| Case | Assertion | Type |
|---|---|---|
| Guided tours on the nine other pages using the onboarding card | The tour opens, the card closes | browser |
| Waterfall: fast month switching | A late response for an earlier month is ignored | browser |
| Waterfall: failed request | Error row is shown; switching month recovers | browser |

## Gaps: documented but unverified

1. Account balances: the "still calculating" message, and the switch from it to data.
2. Payee suggestion and AI documents widgets disappear when there is nothing to show.

Manual: dark mode, narrow window, keyboard use of the calendar popover.
