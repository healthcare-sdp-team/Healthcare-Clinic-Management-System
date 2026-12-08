# I02.5 Admin RPC Verification Matrix (18 Recovered RPCs)

Executed against `i02-5-db-final` (`127.0.0.1:58321`) using GoTrue-issued Admin JWTs:

| # | RPC | Result | Notes |
|---|---|---|---|
| 1 | `admin_my_profile` | **PASS** | HTTP 200 |
| 2 | `admin_update_profile` | **PASS** | HTTP 200 `{"changed": true, "duplicate": false}`; persisted `name` & `contact`, unchanged (`changed=false`), idempotent `request_key` (`duplicate=true`), blank rejection (`400`), non-admin rejection (`403`) |
| 3 | `admin_email_available` | **PASS** | HTTP 200 `true` |
| 4 | `admin_profile_record_credential_change` | **PASS** | HTTP 200 `{"recorded": true}`; combined email+password, idempotent `request_key`, `false/false` rejection (`400/22023`), non-admin rejection (`403`), `audit_logs` verified without plaintext secrets |
| 5 | `admin_profile_record_failure` | **PASS** | HTTP 200 |
| 6 | `admin_deactivate_self` | **PASS** | HTTP 200 `{"status": "inactive"}` (disposable System Admin) |
| 7 | `admin_is_system_admin` | **PASS** | `true` for System Admin, `false` for Clinic Admin |
| 8 | `admin_users_overview` | **PASS** | HTTP 200 |
| 9 | `admin_user_detail` | **PASS** | HTTP 200 |
| 10 | `admin_precheck_new_admin` | **PASS** | HTTP 200 |
| 11 | `admin_register_new_admin` | **PASS** | HTTP 200, created Clinic Admin + clinic + assignment |
| 12 | `admin_set_account_status` | **PASS** | HTTP 200 |
| 13 | `admin_report_bookings` | **PASS** | HTTP 200 |
| 14 | `admin_report_cancellations` | **PASS** | HTTP 200 |
| 15 | `admin_report_clinics` | **PASS** | HTTP 200 |
| 16 | `admin_report_services` | **PASS** | HTTP 200 |
| 17 | `admin_my_identity` | **PASS** | HTTP 200 |
| 18 | `mark_admin_notifications_read` | **PASS** | HTTP 200 |
