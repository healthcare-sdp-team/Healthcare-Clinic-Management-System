-- DEF-R02: a confirmed booking on a later day reported 'too_early' because the 30-minute test ran
-- before the date test. The date is now checked first, so a different clinic date always reports
-- 'wrong_date' ("Check-in is available on the scheduled clinic date."). 'eligible' is unchanged:
-- it still needs the same clinic date, no earlier than 30 minutes before the start, and not ended.
-- Signature, volatility and search_path match the deployed definition, so existing grants and
-- callers (reception_appointment_detail, reception_check_in_appointment) are unaffected.

CREATE OR REPLACE FUNCTION reception_internal.check_in_state(a public.appointments, clinic_tz text, observed_at timestamp with time zone)
 RETURNS text
 LANGUAGE sql
 STABLE
 SET search_path TO ''
AS $function$
    SELECT CASE
        WHEN a.status <> 'confirmed' THEN 'invalid_status'
        WHEN a.checked_in_occurrence = a.occurrence_number THEN 'checked_in'
        WHEN observed_at > a.appointment_end THEN 'ended'
        WHEN (observed_at AT TIME ZONE clinic_tz)::date
            IS DISTINCT FROM (a.appointment_start AT TIME ZONE clinic_tz)::date THEN 'wrong_date'
        WHEN observed_at < a.appointment_start - interval '30 minutes' THEN 'too_early'
        ELSE 'eligible'
    END
$function$;
