# M11.4E Controlled Closure Report

## Closure Status

M11.4E centralized component cleanup and duplication elimination is **manually accepted and closed** on `review/m11-4c-shared-ui-foundation`.

- **Prior M11.4D Baseline:** `cdba2397f74be61b5a1dd5b11a187331a14463d6`
- **Canonical Theme (`public/assets/css/theme.css`):** Unchanged, SHA-256 `FBBCA05C57EA606C837EEDCEAA36553F33CE2544E7498F26F073F024F797CE74` (`#2563EB` primary, `#0F172A` sidebar)
- **Preserved System Counts:** 16 Patient routes, 21 Patient FAQs, 41 adopted rendered routes out of 55 audited route files, 13 Receptionist routes (including PDF endpoint)

## Accepted M11.4E Implementation Inventory

1. **Shared Layout & UI Component Consolidation:**
   - `app/components/layout/assets.php` (`DASHBOARD_CHART_LIBRARY`, `DASHBOARD_CALENDAR_LIBRARY`)
   - `app/components/layout/dashboard-layout.php` (`showSidebarUtility`, `profileLabel`, `logoutAction['confirmation']`)
   - `app/components/layout/sidebar.php` (conditional utility section rendering)
   - `app/components/layout/topbar.php` (`profileLabel` support)
   - `app/components/ui/calendar.php` (uses `DASHBOARD_CALENDAR_LIBRARY`)
   - `app/components/ui/chart-assets.php` (uses `DASHBOARD_CHART_LIBRARY`)
2. **Role Consumer Cleanup:**
   - `app/views/admin/shell.php` (removed client-side `.dashboard-sidebar-utility` removal & logout decoration; uses server-side `showSidebarUtility => false` + `logoutAction['confirmation']`)
   - `app/views/patient/shell.php` (removed client-side `.dashboard-sidebar-utility` removal, profile label override & logout decoration; uses server-side options)
   - `public/assets/css/patient.css` (canonicalized `--pat-success`, `--pat-error`, `--pat-radius-sm` to `var(--success)`, `var(--danger)`, `var(--radius-sm)`)
3. **Regression Test Fixtures:**
   - `tests/m11-shared-foundation.php` (31 assertions)
   - `tests/fixtures/patient-profile-regression.cjs` (logout open/cancel and Patient computed-style parity checks)

## Fresh Automated Verification (Local Loopback Mock)

- PHP lint (`php -l`): 9/9 changed PHP files passed
- JS syntax (`node --check`): `tests/fixtures/patient-profile-regression.cjs` passed
- `tests/m11-shared-foundation.php`: 31/31 passed
- `tests/patient-services-directory-mocked.php`: 22/22 passed
- `tests/patient-reschedule-and-filters-mocked.php`: 32/32 passed
- `tests/patient-preferences-mocked.php`: 52/52 passed
- `tests/patient-read-bundles-mocked.php`: 19/19 passed
- `tests/patient-dirty-forms.cjs`: passed
- `tests/fixtures/patient-profile-regression.cjs --browser`: Mock HTTP 26/26, Patient HTTP smoke 16/16, 5 viewports + dirty-form + sign-in/edit/save passed
- `tests/fixtures/patient-profile-regression.cjs --navy-review --browser`: Mock HTTP 26/26, Patient HTTP 16/16, 12 Receptionist routes, 7 route guards, 9 PDF assertions, 24 responsive checks (4 roles × 6 widths, 0 overflow), 4 sidebar accessibility checks, 12 token propagation/restoration runs, 2 Doctor profile script checks, 2 logout open/cancel checks, and Patient computed-style parity passed
- `git diff --check`: passed

## Owner Integration Dependencies & Remaining Limits

- Shared UI foundation (`UI`) must land before dependent role packages (`P`, `D`, `A`, `R`).
- `feature/patient` (`origin/feature/patient`) lacks `renderDashboardDocument()` and the shared asset registry; therefore only sanitized closure documentation is published to `feature/patient` at this checkpoint.
- Mock-runtime results are distinct from live hosted Supabase / RLS acceptance. Hosted read-only migration check confirmed 27 migrations through `20261217000007`.
