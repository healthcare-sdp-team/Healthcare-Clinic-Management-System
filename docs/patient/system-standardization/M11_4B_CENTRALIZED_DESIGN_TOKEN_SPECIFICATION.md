# M11.4B centralized design token specification

Use `public/assets/css/theme.css` as the sole definition of shared design values. Existing approved values remain the M11.4C baseline. Define derived values with `var()` and preserve layout-specific aliases during consumer migration.

| Area | Canonical current source | Adoption decision |
|---|---|---|
| Brand | `--primary #2563EB`, hover `#1D4ED8`, dark/light variants | Button and nav states refer to this family. Replace duplicated literals only after their computed roles are verified. |
| Surfaces and text | `--background #F8FAFC`, `--surface #FFFFFF`, `--text-primary #0F172A`, `--text-secondary #64748B`, `--border #E2E8F0` | Preserve shared text/surface semantics. Current light sidebar points to surface via `--dashboard-sidebar-bg`; dark treatment derives from surface. Proposed navy sidebar requires a separate palette/contrast decision. |
| Status | success `#16A34A`, warning `#F59E0B`, danger `#DC2626`, info `#0284C7`, strong and text variants | Define soft fill/border/ink as shared aliases where needed. Candidate warning `#D97706` differs from the core token. Keep status text and test contrast. |
| Typography | Local Inter variable font, `--font-sans`, semantic font sizes, weight/line height/tracking scales and tabular numeric variant | Extend only for a demonstrated shared semantic role. Preserve language coverage and fallback stack. |
| Radius and shadow | 6/10/16 px radius scale and shared small/medium shadows | Point common cards and fields to shared scale. Keep intentionally distinct feature layout or elevation where justified. |
| Spacing and controls | Shell dimensions 260/70 px, component sizes and scattered gap/padding literals | After value inventory, alias recurring gap/padding to a small shared scale. Proposed standard interactive target is 44 px. Preserve compact table variants with demonstrated accessible targeting. |
| Breakpoints | Existing layout 900/480 px and component 768/1024 px; exact media-query literals vary | Document shared rules with existing CSS media queries. CSS custom properties cannot directly parameterize media conditions. No build dependency needed. |
| Focus and layers | Layout focus ring derives from primary, several role-specific focus and z-index declarations | Centralize focus semantics and shell layers after auditing dropdown, drawer, modal, toast order and existing portals. Keep feature-local layouts outside those shared layers. |

First slice validates representative consumers using test-only changes to `--primary` and `--radius-lg`. Flows that intentionally use separate semantic tokens are explicit exceptions. The design owner approves any semantic alias or value change before public adoption.
