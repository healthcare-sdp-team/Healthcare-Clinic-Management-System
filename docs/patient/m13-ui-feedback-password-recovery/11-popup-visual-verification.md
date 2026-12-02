# M13.1 — Popup & Toast Visual Verification

Verified in headless Chrome (`1440x900` desktop and `390x844` mobile) against `http://localhost:8000`:

- **Toasts (`toasts-desktop.png`):** Success (`#16A34A` left accent) and persistent Error (`#DC2626` left accent) rendered cleanly in `#patient-toast-region` at top-right without overlapping; deduplication and close buttons verified.
- **Confirmation Modal (`confirm-modal-desktop.png`):** Centered dark backdrop, white rounded card, `role="alertdialog"`, `aria-modal="true"`, and destructive backdrop-click protection verified (clicking backdrop did NOT confirm or dismiss).
- **Success Modal (`success-modal-desktop.png`):** Centered layout, `#16A34A` status icon, primary `#2563EB` action button.
- **Mobile 390px (`modal-mobile-390.png`):** Stacked full-width modal action buttons, zero horizontal overflow.
- **Flash Single-Consume:** Verified in `tests/m13-feedback-and-recovery.php` (`M13-FLASH-01`–`M13-FLASH-04`) — consumed once on GET and escaped via JSON hex flags.
