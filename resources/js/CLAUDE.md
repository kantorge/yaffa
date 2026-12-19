# Frontend Context - YAFFA (`resources/js/`)

See root [CLAUDE.md](../../CLAUDE.md) for project overview and commands.
See [.ai/agents/frontend.agent.md](../../.ai/agents/frontend.agent.md) for full frontend implementation rules.

## Key Architecture Facts

- This is **NOT an SPA** — Blade templates are the foundation; Vue adds interactivity
- Vue components are mounted as self-contained islands on server-rendered pages
- No global state management (no Vuex/Pinia) — components do not share state
- UI framework: Bootstrap 5.3 utilities + CoreUI component patterns

## Page Modules

- Each page's JS entry module (e.g. `dashboard/index.js`) is chosen on the server, not in `app.js`:
  map the route name to the module in `page-modules.json`, or, when the module depends on what the
  view renders, declare it in the Blade view with `@section('page_module', 'transactions/' . $type)`.
- `App\Support\PageModules` prints the list as `<meta name="yaffa-page-modules">` and preloads the
  modules with their static imports and CSS, so they download in parallel with `app.js`. `app.js`
  loads them via its `import.meta.glob` map after the DataTables language file is ready.
- Never import amCharts statically: get `am4core`/`am4charts`/themes from `loadAmCharts()`
  (`shared/lib/charts/loadAmCharts.js`) when a chart is about to be drawn, so pages download it
  only when needed and in parallel with their data. If the chart is mounted only after its data has
  arrived (e.g. inside `WidgetCard`), call `loadAmCharts()` when the data request starts.

## Vue Conventions

- **Options API** — use `export default { data(), methods:, computed:, ... }` inside `<script>`
- Do **not** use `<script setup>` — the codebase uses classic `<script>` blocks
- Keep components small and focused on one responsibility
- Prefer `computed` over `watch`
- Always handle all three async states: **loading / error / empty**

## Bootstrap Conventions

- Bootstrap utility classes first, custom CSS only when utilities are insufficient
- Follow existing layout patterns (cards, modals, tables, forms) — check siblings
- No inline styles unless absolutely unavoidable
- Responsive behavior is expected on all components

## Build

After any change to JS/Vue/SCSS, rebuild before testing:

```bash
vendor/bin/sail npm run dev
```

## Scope Boundaries

- Do not modify PHP/Laravel backend code
- Do not introduce new JS frameworks, UI libraries, or CSS tools
- Do not redesign existing UI patterns without user approval
- Do not change global styles without user approval
