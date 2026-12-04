# M22 · Patient Support Centre

**Status** — Patient application implementation and manual acceptance are complete. The user approved staging, committing and pushing the M22 checkpoint.

## Approved scope and traceability

| Requirement | Implementation and evidence |
| --- | --- |
| Patient-only page and sidebar navigation | `/patient/support.php` uses the existing Patient guard and shell. Chromium verified the sidebar link, active state and headings. The HTTP suite verifies Doctor denial, and Chromium verifies guest redirect and authenticated POST rejection. |
| FAQs and categories | 18 FAQs across Account & Profile, Appointments, Doctors & Healthcare Services, Notifications & Reminders, Consultations, and Privacy & Security. Content reflects existing screens and records that hosted automatic reminders are inactive. |
| Search, category, clear, count and empty state | Client-side case-insensitive matching over questions and answers. Chromium exercised the category by itself, combined search, zero results, clearing and literal markup input. |
| Expand and collapse, keyboard and accessibility | Native details/summary, labelled controls, visible focus and a live result count. Chromium verified Tab, Space and mouse activation. Without JavaScript, FAQs and disclosure controls remain available. |
| Internal links and responsive layout | FAQ links use existing Patient routes. Chromium followed the My Appointments link and checked document width and control presence at desktop 1440×900, tablet 768×1024 and mobile 375×812. |

## Scope and dependencies

- `public/patient/support.php` contains the page, escaped static FAQ content and filters.
- `app/config/patient-navigation.php` adds the Patient sidebar entry. `public/assets/css/patient.css` adds scoped Support Centre styles.
- `tests/fixtures/patient-m20-browser.cjs` adds a Support Centre scenario and manual launch mode. `tests/pat-req-14-inbox-navigation.php` also checks Doctor access denial for Support Centre. `tests/patient-services-directory-mocked.php` retains the exact order of the existing sidebar entries and asserts the new entry at the end.
- The page uses the existing session guard, layout and optional layout reads for the profile and unread count. It needs no new database objects, cross-role changes, third-party services or external dependencies. Hosted data and scheduler configuration were left untouched.
- Ticketing, contact integration and administrative support workflows are outside the approved scope. Search is available with JavaScript. Native FAQ disclosure stays available without it.

## Verification

- Nine PHP suites passed **186/186**, with the role-boundary check added to the existing inbox authorization scenario. Existing M20 and M21 cases remained in the run.
- Chromium passed **47/47**, including all 44 previously passing scenarios and three FAQ navigation scenarios covering 45 individual link activations. [Results and responsive screenshots](m22-browser-evidence/).
- PHP syntax, inline and runner JavaScript syntax, and Git whitespace checks passed. M22 has no SQL to exercise in isolated PostgreSQL.
- The verified starting branch was `feature/patient` at `6cfc4f62bac49a2f131218999e11adae22a324e3`, matching the live remote. The M20 and M21 migrations remain separate and untracked. Their SHA-256 values remain `505E6A4C1C0F7EAFC4865C9DC4E445AA05D069B6968DA16651A45119CDFC65CF` and `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`, respectively.

## Manual acceptance and Git

The first seven manual checks passed. Step 08 failed when tapping the prescription FAQ's Consultations link at 390 × 844. A Chromium touch reproduction confirmed the tap hit the link, whose destination was `/patient/consultations.php`. The authenticated fetch returned HTTP 503 because the synthetic backend omitted `GET /rest/v1/rpc/list_patient_consultations`. The Patient navigation handler restored the previous view and announced the failure. This explains why the URL stayed on Support Centre.

The correction adds the legitimate empty-history response to `tests/patient-reschedule-and-filters-mocked.php`. The FAQ destination, authentication and production navigation remain as implemented. The Chromium regression uses actual pointer clicks on desktop and touch taps on tablet and mobile. It checks each of the 15 FAQ links for its expected destination and authenticated page content, including the filtered prescription FAQ and the Consultations empty state. [Before the fixture fix](m22-browser-evidence/support-link-before-390.png) · [After the fixture fix](m22-browser-evidence/consultations-from-faq-390.png).

The user confirmed all eight functional and visual manual checks passed. In iPhone 12 Pro responsive mode at 390 × 844, the **Consultations** category and mixed-case search `PrEsCrIpTiOnS` returned one FAQ. The answer expanded and its link opened `/patient/consultations.php` in the same authenticated Patient session. **Consultation History** and **No consultations yet** were visible. The layout remained usable and no visible application or navigation errors occurred. The mobile topbar title truncation was non-blocking. Space-key activation was verified in Chromium automation.

Approved closure commits cover the Support Centre page, navigation and scoped CSS, followed by Patient regression coverage, the consultation fixture correction, this checkpoint and synthetic evidence. Both pending migrations remain outside the commits. The next planned milestone is **M23, Hosted Integration & RLS**, which awaits user approval.
