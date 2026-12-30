# Form Help Text

## Tiers

| Tier | When | What the user sees |
|---|---|---|
| 1 | The field is self-evident | Nothing. A placeholder is never used as help. |
| 2 | Default | Label plus a help button; click or tap opens a popover. |
| 3 | Selects with modes, switches, or choices with side effects | One short visible sentence (`.form-text`). A help button only for longer, *different* detail. |

Rules: never the same text in both places; long text never goes into `.form-text`; tooltips only label icon-only action buttons.
A default or pre-selection that the user can still change, and a reversible opt-out, are tier 2.
Validation errors and status lines (`.form-text.text-danger`, "saved key is hidden") are not help.

## Components

| Piece | Use |
|---|---|
| `resources/js/shared/ui/form/FieldLabel.vue` | Label with optional help. `for`, `text`, `help`; extra classes (`col-form-label col-sm-3`) go on the component. |
| `resources/js/shared/ui/InfoPopover.vue` | Help button on its own (card headers, switches, badges). `content`, `subject`, `id`, `placement`, `icon`. |
| `resources/views/components/help-popover.blade.php` | `<x-help-popover>`, the same markup for Blade forms. |
| `resources/js/shared/lib/help/popover.js` | Behaviour for all of the above, installed once in `app.js`. Any element with `data-help-content` works, including DataTables cells. |

```vue
<field-label for="end_date" class="col-form-label col-sm-3" :text="__('End date')" :help="__('…')" />
<input id="end_date" aria-describedby="end_date-help" />
```

```blade
<label for="alias">{{ __('Import alias') }}</label>
<x-help-popover id="alias-help" :subject="__('Import alias')" :content="__('…')" />
```

Tier 3:

```html
<select id="mode" aria-describedby="mode-hint">…</select>
<div id="mode-hint" class="form-text">One short sentence.</div>
```

Keep the help button outside `<label>`, otherwise it becomes the label's control.

In a two-column form the help button goes in the left column, next to the row label. A checkbox row has a row label that names the field and a checkbox label that says what ticking it does (`Status` / `[x] Active`), and its help button goes next to the row label, not the checkbox label.

## Behaviour

- Real `<button type="button">` with an accessible name; the help text is also in a visually hidden element for `aria-describedby`.
- Mouse hover shows a preview that stays while the pointer is on the button or the popover.
- Click, tap, Enter or Space pins it open. It closes on a second click, a click outside, Escape (without closing a surrounding modal) or tabbing away.
- Touch devices never depend on hover.
- Content is plain text.

## Tests

`tests/Feature/HelpPopoverComponentTest.php` (Blade markup), `tests/PEST/Pages/Categories/CategoryFormHelpTest.php` (open and close).
