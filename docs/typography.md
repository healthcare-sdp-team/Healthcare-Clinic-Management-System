# Global typography

Load `public/assets/css/theme.css` before the shared component and layout stylesheets. The existing authentication and dashboard documents already do this. New PHP pages inherit the base styles through their shared shell or by loading the same theme.

The font stack is `'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif`. The official [Inter 4.1 release](https://github.com/rsms/inter/releases/tag/v4.1) supplies `public/assets/fonts/InterVariable.woff2`. The original SIL Open Font License 1.1 is distributed alongside it as `Inter-OFL.txt`. The theme requests one upright variable file with `font-display: swap` and exposes weights 400–800. Browser monospace and existing icon fonts keep their own fonts.

## Scale and roles

| Role | Size | Weight | Line height |
| --- | --- | --- | --- |
| Display | `--font-size-display`, 1.875–3.5rem | 700 | 1.1 |
| Page | `--font-size-page`, 1.5–2.125rem | 700 | 1.25 |
| Section | `--font-size-section`, 1.25–1.625rem | 600 | 1.25 |
| Card | `--font-size-card`, 1.125rem | 600 | 1.25 |
| Body | `--font-size-body`, 1rem | 400 | 1.5 |
| Supporting text | `--font-size-support`, .875rem | 400 | 1.5 |
| Caption | `--font-size-caption`, .75rem | 400 | 1.5 |
| Form control | `--font-size-base`, 1rem by default | Inherits | 1.5 by default |
| Button | `.875–1.25rem` by size variant | 600 | 1.4 |
| Statistic | `--font-size-stat`, 1.5–1.875rem | 700 | 1.25 |

The compact size steps are `--font-size-xs`, `sm`, `base`, `lg` and `xl` at .75, .875, 1, 1.125 and 1.25rem. The line-height tokens are `display` (1.1), `heading` (1.25), `control` (1.4), `body` (1.5) and `prose` (1.6). Tracking tokens use normal spacing for body text, -.02em for headings and -.035em for display text. Responsive sizes use rem bounds and a mixed rem/viewport middle value. Root font size follows the browser preference.

Use `--font-weight-regular` for reading text, `--font-weight-medium` for labels and navigation, `--font-weight-semibold` for actions and section headings, and `--font-weight-bold` for page headings and metrics. Reserve `--font-weight-extrabold` for exceptional display use.

## Usage

Use semantic headings in document order. The typography role classes `.type-display`, `.type-page`, `.type-section` and `.type-card` can set a different visual size without changing heading level. Use `.type-support` and `.type-caption` for secondary text on light surfaces. Reuse shared form, button and table styles. Use `.type-numeric` for counts, times and monetary amounts. Numeric, currency and right-aligned shared table cells and semantic `<time>` elements use tabular numerals by default.

```html
<h1>Clinic appointments</h1>
<p class="type-support">All times are shown in clinic time.</p>
<h2>Today</h2>
<p><span class="type-numeric">24</span> appointments booked</p>
```

Allow headings and labels to wrap. Give text containers room to grow under browser zoom and custom spacing. Keep validation messages visible and use labels or icons with text for statuses. In the component library, open `ui-showcase.php?component=typography` to see live examples and computed measurements.

