# Customizable Dashboard Specification

Status: implemented (PR 1: unify widgets, PR 2: customization, PR 3: new widgets). Uses [gridstack.js](https://github.com/gridstack/gridstack.js) (checked against 14.1.1).
As-built docs of the current dashboard: `.ai/docs/features/dashboard/`.

## Context

The dashboard is a hardcoded 5/7 Bootstrap layout in `resources/js/dashboard/components/Dashboard.vue`. Its seven widgets each build their own card, loading/error state and (only some) close button, each in a different way. Users should decide which widgets they see, how wide they are and where they sit, with the layout stored in the database. Widgets get one shared container, which also makes adding new ones cheap.

## Decisions

| Topic | Decision |
|---|---|
| Layout | 12-column gridstack grid. Each widget has a minimum width; users set width and position |
| Height | Automatic, follows content, and as steady as possible: it should change only when the user does something. Users cannot set it, but the gallery and the phone edit mode show each widget's usual height, and whether it grows with content |
| Nothing to show | A widget always keeps its place and explains why it is empty, with a link to the fix if there is one. No widget hides itself |
| Closing | Same X on every widget, hides it until reload. No collapse |
| Permanent removal | Edit mode only |
| Duplicates | Each widget once |
| Loading / error / empty | Same look and rules for every widget, built into the container |
| Onboarding card | Regular widget and part of the default layout. Keeps its own state: if dismissed, it is not shown, not even by the default layout or a reset. Adding it back from the gallery undoes the dismissal |
| Default layout | Today's seven widgets in today's 5/7 arrangement, also for existing users |
| New widgets | Investment portfolio, free cash on investment accounts, this month |
| Phones (below 768px) | One stack in layout order. Widgets can be added, removed and reordered; width and column are kept but not editable |
| Later releases | New widgets appear in the gallery only, marked as new. Saved layouts are not changed |

Accepted side effect:

- Entering or leaving edit mode rebuilds the grid, so widgets refetch and in-widget filters (e.g. the waterfall month) reset.

Out of scope: multiple dashboards, layout history, per-widget settings, collapse.

## Design

### Saved layout: an ordered list

`users.dashboard_layout`, nullable JSON; `null` = default layout.

```json
[{"type": "categoryWaterfall", "x": 5, "w": 7}, {"type": "accountBalance", "x": 0, "w": 5}]
```

- No `y` or `h`: both depend on content height, which changes on every load. On load, `y` = list index × a large number and gridstack's `top` mode packs upwards.
- Tested against the gridstack 14.1.1 engine: 3,000 random 12-column layouts kept order, column and width through 30 height changes each, and through save/reload.
- The order is meaningful on its own, so phones can edit it without touching `x` and `w`.
- Do not use gridstack's `columnOpts` for phones. In the same test, going 12 → 1 → 12 columns did not restore the layout. That is why the narrow view is a plain stack.
- A later "multiple copies" or "default settings" feature adds optional `id` / `settings` keys; existing layouts stay valid.

### Backend (small; the widget list lives only in the frontend)

- Migration: `dashboard_layout` JSON, nullable, on `users`. `User`: `array` cast, `#[Hidden]`, PHPDoc.
- `PUT /api/v1/users/me/dashboard-layout` → `UserApiController::updateDashboardLayout`, ability `settings` like its siblings. `layout: null` resets to default.
  - The existing `/users/me/preferences/{key}` cannot be used: it stores only on/off flags.
- `DashboardLayoutRequest`: `layout` present, nullable, list, max 50; `type` required, distinct, `alpha_dash`, max 50; `x` 0–11; `w` 1–12; `x + w <= 12`. Build the stored array from validated keys only. Unknown types are not shown by the frontend, so a removed widget cannot break a page, but they are kept on save, except after a reset.
- If the request has `restore_onboarding: true`, call `unflag('dismissOnboardingWidgetDashboard')` in the same transaction. The frontend sends it only if the user has just added the card. Its presence in the layout is not enough, because it may have been dismissed in another tab meanwhile. A reset leaves the dismissal alone.
- Replace `Route::view('/')` with an invokable `DashboardController` (same name, middleware and view) that passes `dashboard: {layout, onboardingDismissed, hasAiProvider, seenWidgets}` through `JavaScriptFacade::put`, as other controllers do. No extra request and no layout flash. Breadcrumb `home` stays unchanged.

### Shared container: `resources/js/shared/ui/WidgetCard.vue`

In `shared/` because the onboarding card (nine other pages) and the payee suggestion (payee page) also use it.

- Props: `title`, `state` (`loading | ready | empty | error | hidden`), `message`, `editing`, `closable`, `usualHeight` (reserved while loading), `minBodyHeight` (reserved in every state)
- Slots: `toolbar` (top of the body, shown in every state), default, `empty-action` (below the empty message), `footer`. The header holds only the title and the X; totals, navigation and links go in the toolbar, body or footer
- Emits: `close`, `remove`
- Closes itself when X is clicked, so it also works outside the dashboard.
- `WidgetCard` is each widget's root, so `editing` and the listeners set by the grid reach it through Vue attribute fallthrough. Widgets need no code for them.
- Edit mode: the header becomes the drag handle, X becomes "remove from dashboard", and the body is `inert` so links and charts don't react.

One set of state rules, replacing today's mix:

| State | Shown |
|---|---|
| `loading` | Always visible: title plus the same skeleton, at the widget's usual height, so the page moves little when data arrives |
| `error` | Title plus the same error row. No extra toast for load errors |
| `empty` | Title plus a muted message (e.g. no templates, no suggestion, no base currency, no AI provider), and a link if the user can change it |
| `hidden` | Not shown. Only for the onboarding card on other pages, until it is known that it was not dismissed |

- What is known before the first render needs no loading state: no base currency (already in `window.YAFFA`), no AI provider and a dismissed onboarding card (from `DashboardController`).
- The AI documents widget stays in the default layout, also for users without an AI provider. To be reconsidered if the setup message is a nuisance.
- Steady heights (`minBodyHeight`): the waterfall keeps the height of its chart in empty months, templates reserve three rows, and the payee suggestion its usual height. The calendar always shows six weeks. Account balances grow when a group is expanded.
- Gaps can still appear where a wide widget is below narrower ones of different heights. Fixed heights with scrolling inside the widgets would avoid it, at the price of inner scrollbars; not planned.
- A busy calculation (`pollUntilReady`) stays in `loading` with its message.

### Charts shared with reports

Keep this split: **content component** (props in, events out, no card or fetching) → used by a **widget** (fetches, wraps in `WidgetCard`) and by a **report** (own data and heading). `WaterfallChart.vue` already fits, so it and `TransactionWaterfall.vue` stay unchanged; only `CategoryWaterfall.vue` moves to `WidgetCard`.

### Dashboard components (`resources/js/dashboard/`)

- `widgets.js`: registry `type → {component, title, description, icon, minW, defaultW, usualHeight, grows, announce}` plus `DEFAULT_LAYOUT`. Adding a widget = one component + one entry + translations. `usualHeight` is in pixels and is measured from the demo data. Starting `minW`: 3 for "this month", 4 for lists, 5 for the waterfall and calendar.
- `layout.js`: pure functions. `normalizeLayout()` drops unknown types, duplicates and a dismissed onboarding card, and enforces `minW` within 12 columns. `serializeNodes()` sorts by y, then x. Covered by `layout.test.js`.
- `components/DashboardGrid.vue`: owns the gridstack instance, kept non-reactive.
  - Vue renders items with `v-for`; gridstack adopts them with `makeWidget()`. Use the core library, not its Vue wrapper.
  - Options: `column: 12`, `cellHeight: 10`, `sizeToContent: true`, `staticGrid: !editing`, `handle: '.card-header'`, `resizable.handles: 'e,w'`.
  - gridstack does not notice later content changes (data arriving, a group expanding), so one `ResizeObserver` on the cards calls `grid.resizeToContent()`.
  - Remove with `removeWidget(el, false)` so Vue keeps ownership of the DOM. Destroy the grid and observer in `beforeUnmount`.
  - gridstack has no keyboard support: a focusable move button in the edit header handles arrows (move) and Shift+arrows (width) via `grid.update()`.
- `components/WidgetGallery.vue`: Bootstrap modal listing all widgets with icon, name, description, usual height (short / medium / tall, and whether it grows with content) and a "New" badge where it applies; "Add" appends to the bottom and scrolls there, or shows "Added".
- `components/DashboardStack.vue`: the phone view, without gridstack. In edit mode, each widget is a compact row (icon, title, usual height) with move up, move down and remove buttons, because dragging full-height cards on a phone is impractical.
- `Dashboard.vue`: Customize button, edit toolbar, closed widgets, and a `:key` that rebuilds the grid. `matchMedia('(min-width: 768px)')` picks grid or stack. Empty dashboard: message plus Customize button.

### Editing

- `Dashboard.vue` holds the draft as the ordered list. Grid and stack both write to it, so rotating a device mid-edit loses nothing.
- **Dirty** = the draft differs from the layout when editing started, including unknown widgets that a reset would drop.
- **Save**: sends the draft, or `null` if it equals the default, so the user keeps following the default. Compare with the default *as shown to this user* (without a dismissed onboarding card): a re-added card then counts as a difference, so the full list is sent, with `restore_onboarding`, and the dismissal is undone. On failure, show an error toast and stay in edit mode.
- **Cancel**: leaves at once if clean; asks for confirmation (`confirmAction()`) if dirty. A dirty draft also triggers the browser's own warning on leaving the page.
- **Reset to default**: puts the default layout into the draft, after confirmation if dirty. It only takes effect on Save, so Cancel still undoes it.
- **Height hint**: widgets show live content in edit mode, so their tiles have their real current height. Tiles still loading use `usualHeight`.
- On phones, reordering two widgets that sit side by side on desktop has no visible effect there; reordering widgets that share a column does.

### Marking new widgets

- Widgets added after this release set `announce: true`. One is "new" until the user has opened the gallery once.
- "New" shows as a dot on the Customize button and a badge in the gallery.
- Opening the gallery stores a `dashboardWidgetSeen-{type}` flag per new widget through the existing `/users/me/preferences/{key}` endpoint. No new table or endpoint.
- This is tracked per user, not by release date, because self-hosted instances may upgrade long after a release.
- The three new widgets in PR 3 are the first to use it. New users see the mark too, which points them to customization.

### Moving existing widgets to `WidgetCard`

Replace each widget's card markup and drop `mb-4` (the grid provides spacing; standalone pages add their own).

- `ScheduleCalendar`: remove the jQuery `hide()`; dispose the popover on close.
- `OnboardingCard`: replace `getElementById().classList` hiding; "Dismiss" calls the API, then closes. Check the nine other pages and their guided tours.
- `PayeeCategoryRecommendation`: "Maybe later" closes; keep the `suggestion` prop and `accepted` event for the payee page.

### New widgets

| Widget | Data | Notes |
|---|---|---|
| Investment portfolio | `investments.summary` | Held investments, value in base currency, share of total, link to each |
| Free cash on investment accounts | `accounts.balance` | Active accounts with `investments != 0` and `cash` above zero (rounded in the account's currency), showing `cash`; total in the top row; `pollUntilReady` as in `AccountBalance` |
| Investment portfolio chart | `investments.summary` | Total and pie chart of the investments, details in the tooltip |
| Portfolio by investment group / by account | `investments.summary` | Total and pie chart. By account splits the value of each investment over the accounts with a positive quantity in `holdings` |
| This month | `summary` | Income, expense, result, budgeted vs spent. Handle `busy` and the 422 codes for missing base currency or rate. Hide the budget part when nothing is budgeted |

**Investment portfolio needs a small API addition.** The endpoint returns price and quantity in each investment's own currency, so shares can't be added up. Add a `value_base` decimal string in `InvestmentService::addHoldingValues()`, using `allCurrencyRatesByMonth()` / `getLatestRateFromMap()` from `CurrencyTrait`. It is `null` when a price or rate is missing; the widget lists those rows but leaves them out of the total, with a warning.

Later ideas: net worth trend, budgets close to their limit, stale investment prices, recent transactions, top payees.

## Delivery: three PRs

1. **Unify widgets**: `WidgetCard`, seven widgets migrated, same layout as today.
2. **Customization**: `gridstack` dependency, backend, grid, phone view, edit mode, gallery, "new" marks.
3. **New widgets**: six widgets (this month, investment portfolio list and chart, portfolio by group and by account, free cash), `value_base` and `holdings` on `investments.summary`, letters-only currency ISO codes.

Each PR adds strings to all four `lang/*.json` files and rebuilds assets. PR 2 also updates `.ai/docs/features/dashboard/overview.md` (already missing the AI documents and templates widgets) and the API permissions doc.

## Verification

- **Feature tests (Pest)**: save, reset, per-user isolation, invalid input (duplicate type, `x + w > 12`, unknown keys dropped), onboarding flag cleared only on `restore_onboarding`, `home` still renders. Add the route to `ApiAbilityEnforcementTest`. Extend `InvestmentSummaryTest` for `value_base`: base currency, foreign currency, missing rate, missing price.
- **JS**: `vendor/bin/sail npm run test:js` for `layout.js`.
- **Browser (Pest, `tests/PEST/`)**: customize → remove one, add one → save → reload → layout kept; cancel asks only when dirty, then discards; reset then save restores the default; at phone width, reorder and remove → save → reload; "new" mark disappears after opening the gallery. Re-run `DashboardSmokeTest` and `TransactionTemplateTest`.
- **By hand**: expand account groups (no overlap or inner scrollbars), drag and resize with mouse, touch and keyboard, calendar popovers, dark mode, narrow window, no AI provider, no base currency, the payee page and one guided-tour page.
- Pint, PHPStan, ESLint, the translation check and `npm run build`.

## Risks

- Cards that only say there is nothing to show take up space. Users can remove them; if that is not enough, reconsider the default layout.
- The dashboard may fetch account balances up to three times (total value, free cash, this month). Acceptable now; share the request if it becomes slow.
- `accounts.balance` treats a missing exchange rate as 1. Free cash inherits this from today's "Current account balances" widget; not changed here.
- Sandbox users share one demo account, so one visitor's layout is seen by others until the reset. Confirm that `ResetDemoDatabase` clears it.
