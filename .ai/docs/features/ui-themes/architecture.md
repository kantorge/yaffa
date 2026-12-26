# UI themes

A theme is a **look** (`modern`, `classic`) combined with a **mode** (`light`, `dark`, `system`), chosen in the dropdown at the bottom of the main sidebar. `App\Enums\Theme` lists the six combinations.

## Which theme a page gets

`Theme::current()` decides while the page is rendered:

| Visitor | Theme |
| --- | --- |
| User with a saved theme (`users.theme`) | That theme |
| User from before themes existed (`users.theme` is `NULL`) | `classic-light`, or `classic-dark` if the browser still holds the old `yaffa-color-mode` value. It is then saved as the user's theme. |
| New user | `modern-system` (default attribute of the `User` model) |
| Guest (login, registration) | Last choice made in the browser (`yaffa_theme` cookie), otherwise `modern-system` |

`PUT /api/v1/users/me/theme` (`abilities:settings`) saves the theme and sets the cookie. The cookie is not encrypted, because token requests to the API bypass the cookie encryption; its value is only accepted if it is a known theme.

## Frontend

- `<html>` carries `data-theme-look`, `data-theme-mode` and the resolved `data-coreui-theme` (`light`/`dark`). An inline script in `template/master.blade.php` resolves `system` before the first paint.
- `resources/js/shared/lib/ui/theme.js` handles the dropdown. Changing the look exchanges the stylesheet, without a page load, so form entries are kept. Charts redraw on the `yaffa:colorModeChange` event.

## Styles

Many CoreUI values are compiled into the CSS from Sass variables, so each look is a complete stylesheet and only one is loaded.

| File | Contents |
| --- | --- |
| `_app.scss`, `_custom.scss`, `_layout.scss`, `_variables.scss` | Shared by both looks: layout and readability |
| `theme-modern.scss`, `_variables-modern.scss` | Colors, surfaces and typography of modern |
| `theme-classic.scss` | Colors and surfaces of classic |
| `resources/js/shared/lib/ui/amchartsColorTheme.js` | Chart colors of both looks |

Put a change in the shared files only if it suits both looks, and check it in all four combinations of look and light/dark.
