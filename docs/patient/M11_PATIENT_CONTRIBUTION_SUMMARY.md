# Patient contribution evidence

Git history begins with shared project structure and the common Auth/first-login foundation (e1d3ef5, 1693319). The Patient route path history reaches initial Dashboard/navigation 982e4c9 and includes imported and team commits. The 61 commits ahead of the locally tracked origin/main at the M10.8 checkpoint provide branch comparison context. Ownership requires per-change review. In particular 54f3c82 is Administrator work and is excluded from Patient contribution claims.

| Contribution | Representative verifiable commits |
|---|---|
| Dashboard, navigation and approved Patient screens | 982e4c9, 96d0ffa, 5886e37, 67a684c |
| Booking, appointments, cancellation and rescheduling | 14ccead, c4dd6af, 123e221, 5fb2888, b6ab20d, 9c27c3c |
| Doctor directory, eligible services and clinic addresses | 35720b4, 62f5e0c, 32ee03f, 2e9d81e, cc21437 |
| Profile and appointment preferences | edacd96, 4420d9b, db86e8d, 3a8dd5a, 76732a1 |
| Published consultations and prescription presentation | e017389, 1b28f6a, 1fd10d5 |
| Inbox and reminders | efc2f2c, 6cfc4f6, b17b857, bd3a921, 0f53527 |
| Support Centre, FAQs, request and history | 92e9c07, 0d53ba7, 32e03d7, c0c3364 |
| Patient registration and audit | 2b20e43, 596c236, 2239756, 3572e5b |
| Security and performance | d2fa619, f47d116, f1abf81, c415d66, ddaf27f |
| Regression tests, verification and handover | 4d55ea5, 11292e9, b4272a5, bf92889, 26626d7, 752a39d, ce35df7 |

Inspect individual paths with git show --stat and git log -- public/patient app/services/patient-service.php. The approved shared session migration ddaf27f changes the common database helper after Auth, database and role-owner review. The shared client change in 3572e5b adds the optional Patient registration attempt lookup while preserving its existing default filter. Patient work consumes common Auth, scheduling, publishing, support and UI contracts. Auth/registration entry-point adaptations, shared CSS and client or navigation changes in the above commits are integration touchpoints. Doctor, Administrator and Receptionist implementations belong to their respective teams.
