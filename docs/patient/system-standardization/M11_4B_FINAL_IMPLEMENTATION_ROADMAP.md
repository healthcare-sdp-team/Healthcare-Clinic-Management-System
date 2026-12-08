# M11.4B final implementation roadmap

| Milestone | Bounded deliverable | Exit evidence |
|---|---|---|
| M11.4C | Centralized design foundation using `theme.css`, common layout, existing UI renderers, one asset registry, and opt-in representatives | Owners approve exact file slice, all representative roles reuse the same source in disposable tests, security unchanged |
| M11.4D | Coordinated Consumer adoption across Patient, Doctor, Administrator and owner Receptionist | All applicable existing pages use canonical components, tested data projections and role navigation |
| M11.4E | Eliminate retired presentation duplicates after adoption | One token and one radius change propagate, shared asset boot once, no unchecked legacy consumer |
| M11.4F | Correct approved Doctor script, Admin overflow/PDF, and shared Auth warning packages | Reproductions resolved in scoped source and verified in role browsers, binary tests and Auth harness |
| M11.4G | Complete canonical cross-role workflow integration | Directory/service joins, same owned appointment, status history, publication/prescription/notice, system and clinic support and check-in verified with qualified data |
| M11.4H | Actual data-loading verification | Per-page hosted or approved disposable sources, counts, filters, loading/empty/error and ownership recorded |
| M11.4I | Close Receptionist and infrastructure dependencies | Owner runtime available; persistent registration/restart, historical clean install, genuine data/reminder and isolation evidence |
| M11.4J | Complete system tests | PHP lint, JS syntax, component and propagation assertions, browser testing across six widths, accessibility, authorization, functional and integration regression |
| M11.4K | Final GitHub and system sign-off | Exact file/reuse and page matrices, closed defects or accepted exceptions, verified remote HEAD and owner readiness sign-off |

## File placement

Retain `app/components/{layout,ui}`, `app/views/{patient,doctor,admin,auth}`, owner `app/views/receptionist`, `app/config/{navigation,patient-navigation}.php`, `public/assets/{css,js}`, all role controllers, role services and Supabase contracts. Use existing theme/layout/components CSS and JS. The sole proposed new files in the first architecture review are `app/components/layout/assets.php` and `app/components/ui/field.php` when representative consumers justify them. Role CSS keeps feature layout. Source files to refactor and duplicates proposed for conditional removal are in the [owner matrix](M11_4B_OWNER_APPROVAL_MATRIX.md) and [duplicate inventory](M11_4B_DUPLICATE_UI_INVENTORY.md).

M11.4B closes as planning and source audit. Observed browser behavior is identified separately from fresh source/ledger checks. Production refactoring is gated on the consolidated owner decision. M12 remains outside this roadmap.
