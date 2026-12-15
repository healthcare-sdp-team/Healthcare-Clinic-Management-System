-- M21: generate in-app reminders using the existing Patient preferences and inbox.
BEGIN;

CREATE SCHEMA IF NOT EXISTS patient_internal AUTHORIZATION postgres;
REVOKE ALL ON SCHEMA patient_internal FROM PUBLIC, anon, authenticated, service_role;

CREATE OR REPLACE FUNCTION patient_internal.generate_appointment_reminders()
RETURNS integer
LANGUAGE sql
VOLATILE
SECURITY INVOKER
SET search_path = ''
AS $function$
    WITH due AS (
        SELECT p.account_id AS recipient_id,
               a.id AS appointment_id,
               a.appointment_code,
               reminder.event_key
        FROM public.appointments AS a
        JOIN public.patient_profiles AS p ON p.id = a.patient_id
        JOIN public.user_accounts AS u ON u.id = p.account_id
        CROSS JOIN LATERAL (
            -- Stable for a time slot across ordinary status/version changes.
            SELECT 'patient-appointment-reminder:' || a.id || ':' ||
                   EXTRACT(EPOCH FROM a.appointment_start)::text AS event_key
        ) AS reminder
        WHERE u.role = 'patient'
          AND u.status = 'active'
          AND u.must_change_password = false
          AND p.appointment_reminders_enabled
          AND p.reminder_lead_hours IN (1, 2, 6, 12, 24, 48, 72)
          AND a.status IN ('pending', 'confirmed')
          AND a.appointment_start > pg_catalog.statement_timestamp()
          AND a.appointment_start <= pg_catalog.statement_timestamp() + interval '72 hours'
          AND a.appointment_start <= pg_catalog.statement_timestamp()
              + pg_catalog.make_interval(hours => p.reminder_lead_hours)
          AND NOT EXISTS (
              SELECT 1 FROM public.notifications AS n
              WHERE n.recipient_id = p.account_id AND n.event_key = reminder.event_key
          )
        ORDER BY a.appointment_start, a.id
        LIMIT 500
        FOR UPDATE OF a SKIP LOCKED
        FOR SHARE OF p, u SKIP LOCKED
    ), inserted AS (
        INSERT INTO public.notifications (
            recipient_id, event_key, type, title, message, reference_type, reference_id, delivery_status
        )
        SELECT recipient_id, event_key, 'appointment_reminder', 'Appointment reminder',
               'Your appointment ' || appointment_code || ' is coming up. Open Appointment Details for the current date and time.',
               'appointment', appointment_id, 'delivered'
        FROM due
        ON CONFLICT (recipient_id, event_key) DO NOTHING
        RETURNING 1
    )
    SELECT count(*)::integer FROM inserted;
$function$;

ALTER FUNCTION patient_internal.generate_appointment_reminders() OWNER TO postgres;
REVOKE ALL ON FUNCTION patient_internal.generate_appointment_reminders()
    FROM PUBLIC, anon, authenticated, service_role;

-- pg_cron is an existing deployment dependency. The job runs as its owner.
SET LOCAL ROLE postgres;
SELECT cron.schedule(
    'patient-appointment-reminders',
    '*/5 * * * *',
    'SELECT patient_internal.generate_appointment_reminders();'
);

COMMIT;
