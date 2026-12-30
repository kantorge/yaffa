# Dashboard Customization

Users choose which widgets they see, where they sit and how wide they are. The design decisions are in the
[specification](../../specifications/dashboard-customization/specification.md).

## Behavior

- **Customize** opens edit mode: drag a widget by its header, resize it at its sides, remove it with X, or add one from the gallery. With the keyboard, focus the handle of a widget: arrows move it, Shift + left/right change its width.
- Height follows the content and cannot be set. Content that comes and goes has a reserved height, so it does not move the widgets below (`minBodyHeight` of `WidgetCard`).
- **Save** stores the layout. A layout equal to the default is stored as `null`, so the user keeps following the default. **Cancel** and **Reset to default** ask first if there are changes; a reset takes effect only on Save.
- In normal mode, X hides a widget until the page is reloaded. Widgets never hide themselves: with nothing to show, they explain why.
- Below 768px the widgets form one stack in layout order. They can be added, removed and reordered there; column and width are kept.

## Data

`users.dashboard_layout` (JSON, hidden): an ordered list of `{type, x, w}` on 12 columns, or `null` for the default. There is no vertical position, because it depends on content height: widgets are placed in list order, each as high as possible.

- Read: `DashboardController` passes `window.dashboard` (`layout`, `onboardingDismissed`, `hasAiProvider`, `hasTagRequiredCategories`, `seenWidgets`) to the page.
- Write: `PUT /api/v1/users/me/dashboard-layout` (`settings` ability), validated by `DashboardLayoutRequest`. The backend does not know the widget list; the frontend does not show unknown types, but keeps them on save (`keepUnknown()`). Only a reset drops them.
- `restore_onboarding: true` in the same request removes the `dismissOnboardingWidgetDashboard` flag, in one transaction with the layout. The frontend sends it only if the user has added the card in this edit: a layout that merely contains the card may be older than the dismissal.

## Frontend (`resources/js/dashboard/`)

| File | Role |
|---|---|
| `widgets.js` | Registry of the widgets, and the default layout |
| `layout.js` | Pure functions on the layout |
| `components/Dashboard.vue` | Saved layout, draft, toolbar, hidden widgets; picks the grid or the stack |
| `components/DashboardGrid.vue` | Wide screens. Vue owns the DOM, gridstack positions it |
| `components/DashboardStack.vue` | Phones, without gridstack |
| `components/WidgetGallery.vue` | Modal for adding widgets |

## Adding a widget

1. Create a component with `WidgetCard` as its root. If it has nothing to show, use the `empty` state with a message. If its height varies without user action, set `minBodyHeight`.
2. Add an entry to `WIDGETS`, with `announce: true`, and `grows: true` if its height depends on the amount of data. Never rename a type: it is stored in the layouts.
   If the widget makes sense only for some users, set `available`: while it returns false, the gallery does not offer the widget and it is not marked as new. A widget that is already placed stays, in its `empty` state.
3. Add the translations.

Do not add it to `DEFAULT_LAYOUT`: users who follow the default would get it unasked. `announce` marks it as new on the Customize button and in the gallery until the user has opened the gallery once (flag `dashboardWidgetSeen-{type}`).
