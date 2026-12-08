# M11.4D controlled closure

On 8 December 2026 the requester explicitly accepted the isolated Navy design and functionality across Patient, Doctor, System Administrator and Receptionist. Before preparing closure records, the reconstructed worktree patch matched `M11.4D-review.patch` byte for byte across all 87 accepted files. SHA-256: `abeacb83231280b66f2550343d6cf1db670f8808ed5832b58e2e2baa83203da0`. The baseline was `91a8283cdfde92f0e881de2ea18a84c5e34368cf` on `review/m11-4c-shared-ui-foundation`. Application and test source stayed identical to that accepted implementation. The closure documentation adds this record and clarifies earlier reports.

The accepted implementation adopts 41 rendered routes in a 55-route inventory. All 16 Patient routes and 21 FAQs are present. The theme, role adapters, shared asset allowlist, shell, and reusable component implementations are preserved. The disposable review and Chrome debugging endpoints were stopped and verified closed. Review login and mock fixtures remain review-only.

## Integration packages

| Package | Review commit | Owner-controlled integration |
|---|---|---|
| Shared UI UI-01/UI-02 and co-owned A-02 | `4e5267d5d49c7f3ff467bc4cb4066eef5a1ed927` | Integrate or reconcile the M11.4C renderer/registry prerequisites and tokenized Navy shell first. Land the silent stat-card import with the Administrator owner and recheck PDF bytes. The shared availability adapter also supplies the Doctor calendar asset list. |
| Patient P-01 | `9fd3574b8b1c093ff8e5c172c7c534d9240a5296` | Integrate only after the target branch contains the shared document contract and required asset keys. Check the 16 routes, 21 FAQs, PJAX, forms and access guards against that target. |
| Doctor D-01 | `b6a3b053ab5421935d62965b67db6be67593cf47` | Adopt after the shared renderer, registry and availability adapter. Verify one profile script on both entry points, workspace calendar startup order and assignment scope. |
| Administrator A-01 | `2cc7a4f500b80bb29d88ae98a1411abc46eb2b5a` | Adopt after the shared document and feature keys. Coordinate A-02 with Shared UI. Recheck all seven Admin routes, including populated 390px and 768px monitoring and the delivered PDF. |
| Receptionist R-01 | `d06df9d486dea21b2c959101aab4f406faf08849` | Compare against owner baseline `149e5770ab1413ea6fbaad9adf360893d83d89d9`. Integrate only the eight changed view files and `public/assets/css/receptionist.css` from that comparison. The review commit carries 30 paths because it also reproduces the owner snapshot. Preserve the owner routes, services, clinic permissions and exports. Commissioning is separate. |
| Review-only tests | `ba660d872fad20e5e11599803ffab5f7e562d475` | Run in a disposable test worktree. Exclude review login and mock data from package transfers. |

For every owner package, inspect the diff against the current target ref, transfer only its approved paths, and run role-specific regressions before publishing. The Patient target at `e5f3b45b030e1c4f179f06696527939bbfa5186d` lacks `renderDashboardDocument()` and the registry. Therefore the authorized Patient publication at this checkpoint consists of this standalone documentation record. The Patient source waits for Shared UI integration.

## Verification

Fresh closure runs passed 65 PHP lints, two JavaScript syntax checks, 25 foundation assertions, 35 Patient HTTP assertions, 22 directory checks, 32 reschedule/filter checks, 52 preferences checks, 19 read-bundle checks, one dirty-form suite, seven route guards, nine delivered PDF assertions, and 12 Receptionist HTML responses. Chrome passed 24 dashboard width checks, 12 token mutation/restoration runs, four role drawer/accessibility runs, and both Doctor profile script checks. Git diff checks passed. The tested application used a loopback mock, with separate historical hosted evidence.

A read-only aggregate on `healthcare-development` confirmed 27 migrations through `20261217000007`. SUP001 remains In Progress with one message. Its two linked unread rows comprise one Administrator `support_submission_new` and one Patient `support_reply`. The Patient recipient has three unread notifications in total: one linked to SUP001 and two outside that inquiry. This distinguishes the earlier three-unread Patient count from the two-unread cross-role inquiry count. No record was modified. The query did not compare unrelated notification rows individually.

## Outstanding verification

- Historical hosted Administrator overflow root cause at 390px and 768px.
- Genuine three-role appointment overlap, genuine consultation and prescription acceptance, deployed RLS and role scopes, and reverse Patient isolation.
- Receptionist production runtime release, historical Doctor media migration clean-install failure, Shared Auth repeat-clear warning, permanent registration runtime, and natural reminder delivery.
- Hosted Package F runtime flag and unrelated notification read-state verification.

## Recommended M11.4E scope

1. Inventory equivalent native controls and filter styles in `public/assets/css/patient.css`, `public/assets/css/admin_dashboard.css` and `public/assets/css/availability.css`. Consolidate one representative form/filter per role using existing shared components after validating labels, validation, query names and CSRF behavior.
2. Map genuinely equivalent Patient appointment status, Administrator support status and Receptionist badge classes to the existing shared badge variants. Preserve status domain semantics and text. Compare contrast and populated states before retiring old selectors.
3. Compare Patient/Admin portal feedback and confirmations with `app/views/availability-shared.php` and Receptionist feedback in `app/views/receptionist/shell.php`. Reuse alert, empty-state and dialog markup only where semantics match. Retain specialized appointment details and clinic workflow actions.
4. Trace the remaining legacy document branch in `app/views/availability-shared.php` and chart/calendar helper consumers, including showcase pages. Retire only verified duplicate or unused registrations after testing dependency order and surviving consumers.
5. Limit M11.4E to these duplication candidates and their presentation regressions. Track the outstanding hosted, Auth, migration and infrastructure work under its respective owners.
