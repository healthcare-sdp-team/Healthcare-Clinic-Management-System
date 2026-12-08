# M11.4E duplication and dependency inventory

The accepted baseline is `cdba2397f74be61b5a1dd5b11a187331a14463d6`. M11.4D already removed the role document heads, Patient sidebar and generic button duplicates, duplicate Doctor Profile script, and the statistic-card import prefix. The same canonical layout, sidebar, topbar, token stylesheet and allowlist remain in service.

| Candidate and consumers | Decision and required evidence |
|---|---|
| Patient shell and Administrator portal shell both remove a utility container and decorate logout at startup | Migrated to shared server-rendered options in UI-01/P-01/A-01. Confirm exactly one topbar POST, escaping and CSRF, visible dialog and safe cancellation. Doctor/Reception defaults still render both existing logout entry points. |
| Patient success, danger and small radius aliases | Canonicalized three equal literal values in P-01. Compare computed values at the same page and theme. Keep status label text and workflow-specific CSS. |
| Chart/calendar dependency URLs in registry and legacy helpers | Defined each pinned URL once in UI-01/UI-02. Kept both helper entry points and their trusted asset-base behavior for `public/ui-showcase.php`, `app/config/showcase.php` and the pie-chart alias. Test relative paths, import silence, deduplication and dependency ordering. |
| Non-Doctor fallback document in `app/views/availability-shared.php` | Three in-tree callers are Doctor routes and already use the common document. Retain the fallback until owner branches and legacy consumers are reconciled. No binary endpoint uses the wrapper for output. |
| Filter/form CSS and markup across Patient, Administrator, and Receptionist/availability | Retain until per-control labels, required/error states, exact query names, POST actions, keyboard order, and print/overflow behavior have representative evidence. Similar markup serves different business contracts. |
| Status badges, pagination and local table wrappers | Shared renderers already cover adopted consumers. Preserve domain-specific status labels, table filters, keyed actions and controlled scrolling while checking equivalent legacy selectors. |
| Feedback CSS and specialized alerts, empty/errors, dialogs and loading behaviors | Retain existing components for role-specific semantics. Auth login/reset also consumes the feedback stylesheet, so cleanup that changes their behavior needs separate Shared Auth approval. Patient PJAX, dirty forms, booking confirmations, clinical and clinic operations remain distinct. |
| Profile/preview and layout initialization | D-01 script already emits once on both routes. Preserve profile-specific event handling, drawer and focus behavior. Validate one tag/request, wrong-role responses, and review any broader handler consolidation independently. |

Reference checks covered imports, dynamic showcase registration and relative bases, accepted role adapters and Receptionist snapshot, public previews, binary/action routes, templates and fixtures. No complete source file was eligible for retirement. CSS, PHP, assets and JS cleanup details and test counts are in the [final cleanup report](M11_4E_FINAL_CLEANUP_REPORT.md).
