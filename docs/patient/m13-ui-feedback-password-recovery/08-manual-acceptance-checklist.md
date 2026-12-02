# M13.8 — Manual & Hosted Acceptance Checklist

- [ ] **Shared Auth Owner Approval:** Approve the minimal diffs in `05-shared-auth-change-review.md` (`app/services/supabase-client.php` and `public/auth/callback.php`).
- [ ] **Testing-Only Feature Flag Activation:** Restart `localhost:8000` with `CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1` and `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED=1`.
- [ ] **Forgot Password Live Flow (Synthetic Account):** Request reset on `/auth/forgot-password.php` -> open email link on `/auth/callback.php?type=recovery` -> confirm -> set new password on `/auth/reset-password.php` -> sign in with new password.
- [ ] **Patient Portal Feedback UI:** Verify toast notifications on booking, cancellation, reschedule, notification read/bulk-read, and profile save; verify logout confirmation modal and 3-column notification summary cards on desktop.
- [ ] **Responsive Check:** Verify `1440px`, `1024px`, `768px`, `390px`, `320px` with zero console errors.
