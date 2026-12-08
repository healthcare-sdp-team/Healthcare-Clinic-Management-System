# M11.4A actual hosted cross-role acceptance

Patient, Doctor and System Administrator role sessions were verified using separate local Chrome contexts against healthcare-development. Patient read-only acceptance covered 15 routes, with Consultation Details blocked by zero published versions. Patient and Administrator matched the displayed fields of one existing canonical appointment. The authorized Doctor's assignment scope had no matching appointments, so three-role appointment acceptance remains blocked. Receptionist hosted acceptance still needs the owner runtime and a role profile.

SUP001 passed its approved live acceptance. The Administrator submitted one exact reply with resolution disabled. The Patient displayed one reply, the In Progress status, matching timestamp and status history. The canonical UUID and unread link matched. Unread count moved from two to three, and a subsequent hosted check confirmed three. See the [SUP001 report](M11_PACKAGE_H_SUP001_ACCEPTANCE_REPORT.md).

## Defects for owner review

| ID and severity | Reproduction and observed result | Expected and proposed owner action |
|---|---|---|
| M11-DOC-01 · Medium | Open the Doctor profile and public preview. Each renders 200 and throws a SyntaxError at line 1 of `doctor-profile.js`. The shell and each page emit the same script, whose top-level `const DP_BOOT` is declared twice. | Doctor owner should approve removing the duplicate page-level includes and verify profile interactions in both views. |
| M11-ADM-01 · Medium | Open appointment monitoring with a populated period. Document width exceeded the 390 px viewport by 180 px and the 768 px viewport by 177 px. The 1440 px viewport fit. | Administrator/UI owner should approve constraining layout and giving dense tables their own scrolling region. |
| M11-ADM-02 · High for report export | Use the Operational Insights PDF export via authenticated GET. HTTP 200 and `application/pdf` were returned. The PDF signature started at offset two and the delivered trailer lacked the complete EOF marker. A local PHP import probe isolated the two bytes (CRLF) to `app/components/ui/stat-card.php`, included through the report service. | Administrator and shared UI owners should approve preventing pre-PDF output and verify the response signature, length and full trailer. |
| M11-CLN-01 · High for clean install | Start a new isolated PostgreSQL 17 stack with all 46 releases. Historical Doctor media migration stops with SQLSTATE 42501 when setting `request.jwt.claim`. | Doctor and database owners should agree on the intended migration role and a compatible worker claim-isolation correction. See the [clean-install report](M11_CLEAN_INSTALL_VERIFICATION_REPORT.md). |

Sanitized evidence consists of the role page inventory, appointment field comparison, SUP001 canonical and browser results, security and responsive observations, and deployment and clean-install reports. No raw screenshots, browser logs or clinical content are included.
