\set ON_ERROR_STOP on

-- Run with psql only on an empty, isolated PostgreSQL test instance.
DO $guard$
BEGIN
    IF current_database() <> 'm21_reminder_test'
        OR to_regclass('public.appointments') IS NOT NULL
        OR to_regnamespace('cron') IS NOT NULL THEN
        RAISE EXCEPTION 'This test requires a fresh isolated m21_reminder_test database';
    END IF;
END;
$guard$;

CREATE ROLE anon;
CREATE ROLE authenticated;
CREATE ROLE service_role;
\if :{?real_cron}
CREATE EXTENSION pg_cron;
CREATE VIEW public.fixture_cron_registrations AS
    SELECT jobname AS name, schedule AS frequency, command, username AS owner FROM cron.job;
\else
CREATE SCHEMA cron;
CREATE TABLE cron.registrations (name text PRIMARY KEY, frequency text, command text, owner name);
CREATE VIEW public.fixture_cron_registrations AS SELECT * FROM cron.registrations;

-- Record the scheduler registration without starting a background job.
CREATE FUNCTION cron.schedule(text, text, text) RETURNS bigint LANGUAGE sql AS $stub$
    INSERT INTO cron.registrations VALUES ($1, $2, $3, current_user) RETURNING 1::bigint;
$stub$;
\endif

CREATE TABLE public.user_accounts (
    id uuid PRIMARY KEY, role text NOT NULL, status text NOT NULL, must_change_password boolean NOT NULL
);
CREATE TABLE public.patient_profiles (
    id uuid PRIMARY KEY, account_id uuid NOT NULL REFERENCES public.user_accounts,
    appointment_reminders_enabled boolean NOT NULL, reminder_lead_hours integer
);
CREATE TABLE public.appointments (
    id uuid PRIMARY KEY, patient_id uuid NOT NULL REFERENCES public.patient_profiles,
    appointment_code text NOT NULL, status text NOT NULL, appointment_start timestamptz NOT NULL,
    version integer NOT NULL DEFAULT 1
);
CREATE TABLE public.notifications (
    recipient_id uuid NOT NULL REFERENCES public.user_accounts, event_key text NOT NULL, type text NOT NULL,
    title text NOT NULL, message text NOT NULL, reference_type text NOT NULL, reference_id uuid NOT NULL,
    delivery_status text NOT NULL, is_read boolean NOT NULL DEFAULT false, UNIQUE (recipient_id, event_key)
);

\ir ../supabase/migrations/20261207000000_patient_appointment_reminders.sql

BEGIN;

INSERT INTO public.user_accounts
SELECT md5(name)::uuid, role, status, restricted
FROM (VALUES ('enabled', 'patient', 'active', false), ('disabled', 'patient', 'active', false),
             ('inactive', 'patient', 'inactive', false), ('doctor', 'doctor', 'active', false),
             ('second', 'patient', 'active', false), ('restricted', 'patient', 'active', true)
) AS fixture(name, role, status, restricted);

INSERT INTO public.patient_profiles
SELECT md5(name || '-profile')::uuid, md5(name)::uuid, enabled, lead
FROM (VALUES ('enabled', true, 2), ('disabled', false, NULL), ('inactive', true, 2),
             ('doctor', true, 2), ('second', true, 24), ('restricted', true, 2)
) AS fixture(name, enabled, lead);

INSERT INTO public.appointments (id, patient_id, appointment_code, status, appointment_start)
SELECT md5(code)::uuid, md5(patient || '-profile')::uuid, code, status, now() + starts_in
FROM (VALUES ('DUE', 'enabled', 'confirmed', interval '1 hour'),
             ('PENDING', 'second', 'pending', interval '20 hours'),
             ('EARLY', 'enabled', 'confirmed', interval '3 hours'),
             ('PAST', 'enabled', 'confirmed', interval '-1 hour'),
             ('CANCELLED', 'enabled', 'cancelled', interval '1 hour'),
             ('COMPLETED', 'enabled', 'completed', interval '1 hour'),
             ('IN-PROGRESS', 'enabled', 'in_progress', interval '1 hour'),
             ('NO-SHOW', 'enabled', 'no_show', interval '1 hour'),
             ('OPT-OUT', 'disabled', 'confirmed', interval '1 hour'),
             ('INACTIVE', 'inactive', 'confirmed', interval '1 hour'),
             ('NON-PATIENT', 'doctor', 'confirmed', interval '1 hour'),
             ('RESTRICTED', 'restricted', 'confirmed', interval '1 hour')
) AS fixture(code, patient, status, starts_in);

DO $checks$
DECLARE
    generated integer;
    app_id uuid := md5('DUE')::uuid;
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.fixture_cron_registrations WHERE name = 'patient-appointment-reminders'
          AND frequency = '*/5 * * * *' AND owner = 'postgres'
          AND command = 'SELECT patient_internal.generate_appointment_reminders();'
    ) THEN RAISE EXCEPTION 'Scheduler registration mismatch'; END IF;
    RAISE NOTICE 'PASS: registers the owner-only five-minute job';

    IF EXISTS (
        SELECT 1 FROM unnest(ARRAY['anon', 'authenticated', 'service_role']) AS roles(role_name)
        WHERE has_schema_privilege(role_name, 'patient_internal', 'USAGE')
           OR has_function_privilege(role_name, 'patient_internal.generate_appointment_reminders()', 'EXECUTE')
    ) THEN RAISE EXCEPTION 'Reminder job exposed to application roles'; END IF;
    RAISE NOTICE 'PASS: application roles cannot invoke the job';

    generated := patient_internal.generate_appointment_reminders();
    IF generated <> 2
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id = app_id
            AND recipient_id = md5('enabled')::uuid AND type = 'appointment_reminder'
            AND reference_type = 'appointment' AND delivery_status = 'delivered' AND is_read = false)
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id = md5('PENDING')::uuid
            AND recipient_id = md5('second')::uuid) THEN
        RAISE EXCEPTION 'Eligibility or recipient mismatch';
    END IF;
    RAISE NOTICE 'PASS: due pending and confirmed rows only, with correct inbox ownership';

    PERFORM set_config('TimeZone', 'America/New_York', true);
    UPDATE public.appointments SET version = version + 1 WHERE id = app_id;
    IF patient_internal.generate_appointment_reminders() <> 0 THEN
        RAISE EXCEPTION 'Retry, timezone change or version change produced a duplicate';
    END IF;
    RAISE NOTICE 'PASS: idempotent across retries, timezone and version changes';

    UPDATE public.appointments SET appointment_start = now() + interval '1 day' WHERE id = app_id;
    IF patient_internal.generate_appointment_reminders() <> 0 THEN
        RAISE EXCEPTION 'Rescheduled outside the lead window';
    END IF;
    UPDATE public.appointments SET appointment_start = now() + interval '75 minutes' WHERE id = app_id;
    generated := patient_internal.generate_appointment_reminders();
    IF generated <> 1
        OR (SELECT count(*) FROM public.notifications WHERE reference_id = app_id) <> 2 THEN
        RAISE EXCEPTION 'Changed scheduled instant did not produce one new reminder';
    END IF;
    RAISE NOTICE 'PASS: rescheduling recalculates due time';

    UPDATE public.appointments SET status = 'cancelled', appointment_start = now() + interval '80 minutes' WHERE id = app_id;
    IF patient_internal.generate_appointment_reminders() <> 0 THEN
        RAISE EXCEPTION 'Cancelled appointment reminded';
    END IF;
    UPDATE public.patient_profiles SET reminder_lead_hours = 6 WHERE id = md5('enabled-profile')::uuid;
    BEGIN
        IF patient_internal.generate_appointment_reminders() <> 1 THEN
            RAISE EXCEPTION 'New lead time did not make appointment eligible';
        END IF;
        RAISE SQLSTATE 'P0002';
    EXCEPTION WHEN SQLSTATE 'P0002' THEN NULL;
    END;
    generated := patient_internal.generate_appointment_reminders();
    IF generated <> 1 THEN
        RAISE EXCEPTION 'Rollback retry lost a reminder';
    END IF;
    IF patient_internal.generate_appointment_reminders() <> 0 THEN
        RAISE EXCEPTION 'Rollback retry lost or duplicated a reminder';
    END IF;
    RAISE NOTICE 'PASS: updated preferences and rollback-safe retry';
END;
$checks$;

ROLLBACK;
