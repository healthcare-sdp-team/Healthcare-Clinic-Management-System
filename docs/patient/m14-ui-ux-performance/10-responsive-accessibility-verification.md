# 10 — Responsive and Accessibility Verification
- `verify-m13-ui-cdp.mjs`: `21/21` passed (login, forgot-password, register at `1440/1024/768/390/320px`; modal `role=alertdialog`, `aria-modal=true`; backdrop click safe; `0` JS/HTTP errors).
- `verify-m135-cdp.mjs`: `43/43` passed (`1920/1440/1280/1024/768/390/320px`, `0` overflow, `0` JS errors).
- `verify-m136-cdp.mjs`: `7/7` viewports passed (`53px` inputs, `45.6px` left padding, `0` console/HTTP errors).
- `public/assets/css/patient.css`: `:focus-visible` outlines (`#2563EB`) and `prefers-reduced-motion: reduce` verified.
