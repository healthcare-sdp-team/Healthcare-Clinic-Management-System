# M11.4D manual acceptance

Accepted on 8 December 2026. The requester confirmed completing the 20-item manual checklist across the isolated Patient, Doctor, System Administrator and Receptionist runtime and accepted the Navy design and functionality. The runtime was retired after closure verification. This acceptance covers the original 87-file M11.4D patch. M11.4E has its own manual gate. [Controlled closure](M11_4D_CONTROLLED_CLOSURE.md)

Open the isolated fixture selector at `http://127.0.0.1:18166/__navy-review.php`. Select each role in a separate browser profile or review them sequentially. The selector signs in only to the loopback mock. No production credentials are required. For a repeat run use `tests/fixtures/patient-profile-regression.cjs --manual-navy` with Node and `PATIENT_TEST_PHP` pointing to the local PHP executable.

| Role | Inspect |
|---|---|
| Patient | Dashboard, appointments, Support Centre and notifications. Confirm the Navy sidebar, shared topbar/cards/blue primary button, APT001, FAQ navigation and no clipped content. |
| Doctor | Dashboard, Profile and Public Preview. Confirm saved fixture name, one profile script in Network for each page, no redeclaration, labels/controls, and preview presentation. |
| Administrator | Monitoring at 390px, 768px and desktop. Confirm APT001, visible filters and scrollable seven-column appointment table. Open `/admin/report-export.php?report=bookings&range=7d&status=confirmed` in a PDF viewer and verify the report title and fixture row. |
| Receptionist | Dashboard, Appointments, Doctors and Reports. Confirm the fixture clinic and appointment, matching shared visuals, local table scroll, and PDF download from Reports. |

At 360px open the drawer from the keyboard, check the focus ring, Shift+Tab, then Escape and focus return. Confirm white content surfaces, visible controls, and focus in a Patient confirmation dialog. Reply with explicit manual acceptance, or with the role, page and viewport where something differs. The provided runtime is for acceptance of the review implementation only.
