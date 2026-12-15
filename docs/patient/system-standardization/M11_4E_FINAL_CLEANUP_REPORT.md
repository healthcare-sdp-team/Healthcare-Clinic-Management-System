# M11.4E isolated cleanup and manual review

The accepted M11.4D closure remains at `cdba2397f74be61b5a1dd5b11a187331a14463d6`. The M11.4E changes in this worktree require their own manual acceptance before staging. The accepted Navy theme file is byte-identical. The layout still uses one sidebar/topbar, one document renderer for the 41 adopted routes, and one allowlisted role asset registry.

| Measured cleanup | Before | After |
|---|---:|---:|
| Role-local logout decoration blocks | 2 | 0 |
| Logout forms per affected portal in initial server HTML | 2 | 1 |
| Hardcoded Patient semantic/radius aliases replaced | 3 | 0 |
| Chart/calendar CDN URL literals across registry plus compatibility helpers | 4 | 2 |
| Source files removed | 0 | 0 |
| Legacy chart/calendar helper entry points | 2 | 2 |
| Adopted rendered routes / total audited routes | 41 / 55 | 41 / 55 |

The two portal adapters supply confirmation copy and preserve the same POST route and CSRF field. The fallback utility menu default remains in place for other roles. Neither the data layer nor the Auth behavior changed. The component tests exercise escaped confirmation attributes, default behavior, role asset restrictions, legacy relative paths, ordering and zero-byte imports. The PDF routes and public preview retain their own response and access contracts.

The Patient before/after Chromium sample computed identical success `rgb(22, 163, 74)`, danger `rgb(220, 38, 38)` and small radius `6px`. The browser fixture also opens and cancels the Sign Out confirmation on Patient Support and Administrator Notifications. The canonical token mutation suite reloads all four dashboards and resets the temporary theme copy. The merged evidence is local mock validation, with genuine data and production deployment separately outstanding.

## Changed implementation and fixture files

- `app/components/layout/assets.php`
- `app/components/layout/dashboard-layout.php`
- `app/components/layout/sidebar.php`
- `app/components/layout/topbar.php`
- `app/components/ui/calendar.php`
- `app/components/ui/chart-assets.php`
- `app/views/admin/shell.php`
- `app/views/patient/shell.php`
- `public/assets/css/patient.css`
- `tests/fixtures/patient-profile-regression.cjs`
- `tests/m11-shared-foundation.php`

See the [dependency and retained-source inventory](M11_4E_REMAINING_DUPLICATION_INVENTORY.md) and [M11.4F approval requests](M11_4F_REMAINING_DEFECT_APPROVAL_REQUEST.md).

## Regression and hosted limits

Fresh checks passed nine PHP lints, one JavaScript syntax check, 31 shared assertions, 22 directory checks, 32 reschedule/filter checks, 52 preferences checks, 19 read-bundle checks and one dirty-form suite. The two browser fixture runs each passed 35 Patient HTTP checks. The four-role run passed seven route guards, nine PDF assertions, 12 Receptionist HTML responses, 24 dashboard width checks with zero unintended document overflow, 12 token restoration runs, four drawer accessibility checks, two Doctor profile script checks, two logout open/cancel checks and one computed-style comparison. The separate Patient run passed eight workflow and viewport checks. No production data or Auth code was edited.

Hosted read-only checks confirmed 27 migrations through `20261217000007`, consultation catalog 0, eligibility 0 and typed appointments 0. SUP001 remains In Progress with one message. One Administrator submission notice and one Patient reply notice are unread and linked to SUP001. The Patient has three total unread notices, with two outside the inquiry. This is a recipient-scope distinction. Package F runtime flag and unrelated notification-row states were not verified.

M11.4G remains blocked on genuine three-role appointment overlap, a Doctor-published consultation, prescription and clinical notification visibility, Receptionist runtime release and real clinic support, natural reminder delivery, permanent registration, reverse Patient isolation and deployed role scope/RLS. The [existing cross-role matrix](M11_4B_COMPLETE_CROSS_ROLE_INTEGRATION_MATRIX.md) remains the source for historical workflow evidence.

## Manual acceptance gate

Open `http://127.0.0.1:18166/__navy-review.php` in the isolated mock runtime. Select Patient and open Support Centre. Open the topbar profile menu, check My Profile and one Log out action, then open Sign Out and cancel with Escape. Repeat on Administrator Notifications. Verify desktop and 360px drawer navigation and focus return, with no duplicate logout entry in those two drawers. Optionally check Doctor Profile/Public Preview and Receptionist dashboard/report export against the accepted behavior. The legacy showcase chart and calendar entry points retain their existing asset paths.

Accept M11.4E explicitly after inspection or report the role, page, viewport and observed difference. All M11.4E files remain unstaged. The Patient remote at `d0e1464506fc604364b996a59232ef53c3e459b9` retains only the previously published closure documentation. Shared UI remains a prerequisite for transferring dependent Patient source.
