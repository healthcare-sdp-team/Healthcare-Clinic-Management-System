# M11.4C single-change propagation results

Authenticated Chrome against the isolated Patient mock runtime measured the dashboard before, during and after changing one declaration at a time in the runtime copy of `public/assets/css/theme.css`.

| Consumer | Canonical declaration | Baseline | Observed temporary value | Restored |
|---|---|---|---|---|
| Active sidebar navigation background | `--primary` | `rgb(37, 99, 235)` | `rgb(124, 58, 237)` | `rgb(37, 99, 235)` |
| Shared statistic-card top-left radius | `--radius-lg` | `16px` | `27px` | `16px` |

Chrome reloaded with cache disabled after each change. The fixture verified the restored stylesheet byte for byte and the review source theme has no diff. Role stylesheets were untouched. The existing Patient accent pseudo-element is a fixed light-blue role exception. Primary button and other role computed-style propagation remain pending. The PHP fixture uses the same document, shell and statistic-card functions across all four role inputs.
