-- F-01 Clean-Install Bootstrap Prerequisite (executed by supabase_admin prior to migrations)
-- Required in PostgreSQL 15+/17+ so non-superuser migration role `postgres` can create
-- SECURITY DEFINER functions in 20261127000000_prepare_doctor_media_worker.sql with
-- function-level SET parameters without modifying the historical migration checksum.
GRANT SET ON PARAMETER "request.jwt.claim" TO postgres;
GRANT SET ON PARAMETER "request.jwt.claims" TO postgres;
GRANT SET ON PARAMETER "request.jwt.claim.sub" TO postgres;
GRANT SET ON PARAMETER "clinic.media_operation" TO postgres;
