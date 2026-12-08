# M11.4B existing UI architecture audit

## Verified baseline

Repository root is the nested `Healthcare-Clinic-Management-System` repository. Local and independently verified GitHub `feature/patient` started at `ba343b68b1d6a210e93c690c656908a90c7825e2`, with an empty index, modified `supabase/config.jsonc` and untracked `supabase/templates/`. Receptionist review is the separate worktree at `149e5770ab1413ea6fbaad9adf360893d83d89d9`. GitHub heads were Doctor `eab98ec5a11f6ab0cf34ab3c61141e75b31ab89b`, Administrator `cfa40e244ae32e8278e9833d98b8dae4907705af`, Receptionist `a706ff806dff3a0b4fff9454d7ffa211065a98d0` and shared UI `acb8d6ddc54419b88ee850fad55d24a646c54cda`. The read-only CLI confirmed hosted reference `xkpikqcytpfjezzgaxgf` with 27 entries through `20261217000007`. Project name healthcare-development comes from the verified deployment record. Runtime behavior below reuses M11.4A evidence. No authenticated mutation or deployment was repeated.

| Layer | Existing source | Finding |
|---|---|---|
| Tokens | `public/assets/css/theme.css` and the existing UI showcase | Shared Inter, semantic colours, type and radius. Patient and shared-UI refs have no diff in `theme.css`. Local CSS still owns duplicate feedback and profile values. |
| Composition | `app/components/layout/{dashboard-layout,sidebar,topbar}.php` | Shared dashboard markup already exists. Doctor and Receptionist wrappers own separate documents. Patient shell adds feedback, dirty-form and navigation behavior. Administrator has shell and standalone page heads. Auth shell has separate layout requirements. |
| Components | `app/components/ui/` | PHP renderers for button, card, stat card, badge, table, calendar, charts and helper loaders. Many role views use them, while parallel markup remains for control groups, support panels and cards. |
| Behavior | `public/assets/js/{layout,table,button,calendar,charts}.js` | Existing shared behaviors. Feedback script is named Patient but also consumed by Administrator. Doctor shell and two views include the same profile script. Patient enhanced navigation has page-specific refresh bindings. |
| Data | Public controllers, role services, shared Auth/middleware and canonical RPCs | Presentation depends on role-authorized data. Some wrapper functions fetch identity/unread values before composition. Extract the data acquisition from common rendering while preserving role semantics. |
| Reference | `public/{ui-showcase,layout-showcase}.php` and `app/views/showcase/` | Existing token and renderer examples. Keep showcase data out of role flows. No orphan component is confirmed by literal call search alone. |

Use the current shared foundation as integrated into Patient. Dashboard layout, topbar, badge, calendar and stat-card differ from the shared-UI branch by filename comparison, so reconcile contracts per file with the owner. No branch merge is part of this plan.
