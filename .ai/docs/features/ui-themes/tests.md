# UI themes: test coverage

## Existing coverage

| Rule | Expected behavior (and deny case) | Test |
| --- | --- | --- |
| New users get `modern-system` | Saved on creation and rendered on the page | `tests/Feature/ThemeTest.php` |
| Users without a saved theme keep classic | `classic-light` with `data-theme-unset` | `tests/Feature/ThemeTest.php` |
| A theme is saved for the current user only | Other users are unchanged; the plain cookie is set | `tests/Feature/ThemeTest.php` |
| Only known themes are accepted | Unknown, empty, null and array values: 422, nothing saved | `tests/Feature/ThemeTest.php` |
| The cookie is not trusted | An unknown value or markup in the cookie falls back to `modern-system` | `tests/Feature/ThemeTest.php` |
| `PUT /api/v1/users/me/theme` needs the `settings` ability | A token without it gets 403 | `tests/Feature/API/ApiAbilityEnforcementTest.php` |
| Switching the look keeps form entries, and the login page remembers the choice | One stylesheet is loaded afterwards | `tests/PEST/Pages/ThemeTest.php` |
| `system` follows the browser | Dark mode is resolved before use | `tests/PEST/Pages/ThemeTest.php` |
| The old `yaffa-color-mode` value is taken over once | Saved as `classic-dark`, then removed from the browser | `tests/PEST/Pages/ThemeTest.php` |
| A theme that cannot be loaded or saved changes nothing | The old stylesheet, the dropdown and the saved theme stay | `tests/PEST/Pages/ThemeTest.php` |
| A theme chosen while the old color mode is still being saved wins | The choice is saved last | `tests/PEST/Pages/ThemeTest.php` |
| The cashflow chart keeps the axis of its running total when the theme changes | One axis or two, as set on the page | `tests/PEST/Pages/Reports/ChartRenderingTest.php` |

## Proposed tests

| Rule | Expected behavior | Type |
| --- | --- | --- |
| Charts redraw in the colors of the new look | The series colors match `chartColors()` after a switch | Browser |

## Gaps

- Contrast and readability in the four combinations of look and light/dark are only checked by eye.
