# 05 — Regression and Security Test Results

| Suite / Check | Result | Notes |
| --- | --- | --- |
| `tests/patient-registration-mocked.php` | `29/29` passed (`EXIT=0`) | Includes new `REG-27` (missing provisioning secret -> `503` without secret leak) |
| `tests/m13-feedback-and-recovery.php` | `18/18` passed (`EXIT=0`) | Feedback flash + recovery security |
| `tests/patient-bulk-notifications.php` | `16/16` passed (`EXIT=0`) | Notification bulk read flag & errors |
| `tests/patient-profile-edit.php` | `12/12` passed (`EXIT=0`) | Profile edit validation & immutability |
| `tests/pat-req-14-inbox-navigation.php` | `7/7` passed (`EXIT=0`) | Inbox navigation & ownership |
| Live `probe-expire-intents.php` (`npraiavmlofapoxbvzof`) | `EXPIRE_INTENTS=OK` | Verified unmasked `service_role` JWT against `patient_registration_intents` |
| Live HTTP `probe-reg-live.php` (`localhost:8000`) | `GET=200`, `CSRF_BAD=403`, `INVALID_FORM=422` | Preserves non-sensitive fields (`full_name`), never repopulates passwords |
