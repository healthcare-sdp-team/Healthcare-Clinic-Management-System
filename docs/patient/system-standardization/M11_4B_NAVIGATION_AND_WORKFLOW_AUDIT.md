# M11.4B navigation and workflow audit

| Flow | Route and identity chain | Keep or close |
|---|---|---|
| Patient directory | Services → Find Doctors with query filters → Doctor Profile by public code → Book Appointment by code and clinic-service UUID | Preserve choices, safe back link and genuine no-slot state. Five sampled combinations had no dates. One had four dates and eight inspected slots. Do not show canonical type controls while F is OFF. |
| Patient appointments | Dashboard or list → detail by appointment reference → reschedule by reference or published consultation by owned UUID | Preserve reference-to-UUID resolution, status/date filters, paging, eligibility and expected version. No generic action visibility implies authorization. |
| Doctor workflow | Table/calendar → details by assigned appointment UUID → consultations by appointment/version context | Preserve local time, assignment gating and draft/publication distinctions. Foreign 404 is expected; no overlap is a data dependency. Remove duplicate profile asset only with approval. |
| Administrator | Dashboard appointment/service/user views → role-filtered user management; Reports → export with current validated filter query; System Support → detail by UUID | Preserve query and range when paging or returning. Report PDF malformed. Monitoring overflow confirmed. No standalone Administrator clinic/service editor was identified. |
| Support and notices | Patient Centre → submit/list/detail, Admin inbox → SUP001, clinic queue → clinic detail | Keep system vs clinic scope and one UUID. Same UUID is used by the unread Patient link. Opening data for acceptance must preserve unread state. |
| Receptionist owner runtime | Clinic dashboard → appointments, schedules, Doctors, leave, inquiries, reports/export and clinic settings | Role review branch contains real routes; Patient checkout placeholder is not the owner release. Clinic navigation depends on assigned role/scope. |
| Shared Auth and shell | Login → authorized role destination or required password change; callbacks/recovery → validated return | Role-configured sidebar, active state, topbar and mobile drawer. Keep redirect allowlists, CSRF and accessible forms. Do not put debug/retired/binary routes into generic menus. |

Navigation test plan covers direct and enhanced navigation, browser back, query filters, paging and recovery destinations after UI swaps. Exercise search and filtered-empty states as distinct from runtime fetch failures. No new unrestricted cross-role deep links.
