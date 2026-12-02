# M13.3 / M13.4 — Popup & Feedback Design System

- **Files:** `app/services/patient-flash.php`, `public/assets/css/patient-feedback.css`, `public/assets/js/patient-feedback.js`, integrated into `app/views/patient/shell.php` (Patient-scoped only).
- **Theme Tokens:** Primary `#2563EB`, Success `#16A34A`, Error `#DC2626`, Warning `#D97706`, Info `#2563EB`.
- **Modals:** Centered backdrop, white card, `role="dialog"` / `role="alertdialog"`, `aria-modal="true"`, focus trap (`Tab`/`Shift+Tab`), focus restoration on close, `Escape` handling, no backdrop-click confirmation on destructive dialogs, `prefers-reduced-motion` support.
- **Toasts:** Top-right desktop / full-width mobile `#patient-toast-region` (`aria-live="polite"`), status icons, deduplication, auto-dismiss (5s) for success/info, persistent for critical errors.
- **XSS Safety:** `PatientFlash::renderContainer()` encodes JSON with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` and JS assigns `.textContent` only (never `.innerHTML` for user/server strings).
