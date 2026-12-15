-- M19.2 Patient Healthcare Services Directory & Availability RPC (Read-Only, Additive)
-- Reuses canonical doctor_internal.is_directory_doctor, doctor_internal.eligible_service,
-- and doctor_internal.bookable_slot without modifying existing tables, indexes, or other roles.
-- Note: available_next_7_days spans the current clinic-local calendar date plus the following six calendar dates (7 inclusive days).

BEGIN;

CREATE OR REPLACE FUNCTION public.list_patient_services_and_availability()
RETURNS jsonb
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_uid uuid := auth.uid();
    v_claims jsonb := auth.jwt();
    v_session_id text := v_claims ->> 'session_id';
    v_session_uuid uuid;
    v_now timestamptz := pg_catalog.statement_timestamp();
    v_services jsonb := '[]'::jsonb;
    v_clinics jsonb := '[]'::jsonb;
    v_offerings jsonb := '[]'::jsonb;
BEGIN
    IF v_uid IS NULL
       OR (v_claims ->> 'role') IS DISTINCT FROM 'authenticated'
       OR doctor_internal.role() IS DISTINCT FROM 'patient'
       OR v_session_id IS NULL
       OR pg_catalog.pg_input_is_valid(v_session_id, 'uuid') IS NOT true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    v_session_uuid := v_session_id::uuid;

    IF NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = v_uid
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
       )
       OR public.has_application_access() IS DISTINCT FROM true
       OR NOT EXISTS (
           SELECT 1
           FROM auth.sessions s
           WHERE s.id = v_session_uuid
             AND s.user_id = v_uid
             AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
       ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    WITH eligible AS (
        SELECT DISTINCT
            d.id AS doctor_id,
            d.doctor_code,
            d.full_name AS doctor_name,
            c.id AS clinic_id,
            c.clinic_code,
            c.name AS clinic_name,
            c.timezone AS clinic_timezone,
            s.id AS service_id,
            s.service_code,
            s.name AS service_name,
            s.description AS service_description,
            cs.id AS clinic_service_id
        FROM public.doctor_clinic_assignments a
        JOIN public.doctor_profiles d ON d.id = a.doctor_id
        JOIN public.clinic_services cs ON cs.id = a.clinic_service_id
        JOIN public.clinics c ON c.id = cs.clinic_id
        JOIN public.healthcare_services s ON s.id = cs.service_id
        WHERE a.status = 'active'
          AND doctor_internal.is_directory_doctor(d)
          AND doctor_internal.eligible_service(d.id, c.id, cs.id)
    ),
    slot_summary AS (
        SELECT
            e.doctor_id,
            e.clinic_id,
            e.clinic_service_id,
            count(sl.id)::integer AS open_slot_count,
            COALESCE(bool_or((sl.start_at AT TIME ZONE e.clinic_timezone)::date = (v_now AT TIME ZONE e.clinic_timezone)::date), false) AS available_today,
            COALESCE(bool_or((sl.start_at AT TIME ZONE e.clinic_timezone)::date BETWEEN (v_now AT TIME ZONE e.clinic_timezone)::date AND ((v_now AT TIME ZONE e.clinic_timezone)::date + 6)), false) AS available_next_7_days,
            min(sl.start_at) AS next_available_at
        FROM eligible e
        LEFT JOIN public.appointment_slots sl
          ON sl.doctor_id = e.doctor_id
         AND sl.clinic_id = e.clinic_id
         AND sl.status = 'available'
         AND sl.start_at > v_now
         AND doctor_internal.bookable_slot(sl, e.clinic_service_id, false)
        GROUP BY e.doctor_id, e.clinic_id, e.clinic_service_id
    )
    SELECT
        COALESCE((
            SELECT pg_catalog.jsonb_agg(
                pg_catalog.jsonb_build_object(
                    'id', s_row.service_id,
                    'service_code', s_row.service_code,
                    'name', s_row.service_name,
                    'description', s_row.service_description
                )
                ORDER BY s_row.service_name ASC, s_row.service_code ASC, s_row.service_id ASC
            )
            FROM (
                SELECT DISTINCT e.service_id, e.service_code, e.service_name, e.service_description
                FROM eligible e
            ) s_row
        ), '[]'::jsonb),
        COALESCE((
            SELECT pg_catalog.jsonb_agg(
                pg_catalog.jsonb_build_object(
                    'id', c_row.clinic_id,
                    'clinic_code', c_row.clinic_code,
                    'name', c_row.clinic_name,
                    'timezone', c_row.clinic_timezone
                )
                ORDER BY c_row.clinic_name ASC, c_row.clinic_code ASC, c_row.clinic_id ASC
            )
            FROM (
                SELECT DISTINCT e.clinic_id, e.clinic_code, e.clinic_name, e.clinic_timezone
                FROM eligible e
            ) c_row
        ), '[]'::jsonb),
        COALESCE((
            SELECT pg_catalog.jsonb_agg(
                pg_catalog.jsonb_build_object(
                    'doctor_code', e.doctor_code,
                    'doctor_name', e.doctor_name,
                    'clinic_id', e.clinic_id,
                    'clinic_code', e.clinic_code,
                    'clinic_name', e.clinic_name,
                    'clinic_timezone', e.clinic_timezone,
                    'service_id', e.service_id,
                    'service_code', e.service_code,
                    'service_name', e.service_name,
                    'clinic_service_id', e.clinic_service_id,
                    'has_open_slots', COALESCE(ss.open_slot_count, 0) > 0,
                    'open_slot_count', COALESCE(ss.open_slot_count, 0),
                    'available_today', COALESCE(ss.available_today, false),
                    'available_next_7_days', COALESCE(ss.available_next_7_days, false),
                    'next_available_at', ss.next_available_at
                )
                ORDER BY e.service_name ASC, e.clinic_name ASC, e.doctor_name ASC, e.clinic_service_id ASC
            )
            FROM eligible e
            LEFT JOIN slot_summary ss
              ON ss.doctor_id = e.doctor_id
             AND ss.clinic_id = e.clinic_id
             AND ss.clinic_service_id = e.clinic_service_id
        ), '[]'::jsonb)
    INTO v_services, v_clinics, v_offerings;

    RETURN pg_catalog.jsonb_build_object(
        'services', v_services,
        'clinics', v_clinics,
        'offerings', v_offerings
    );
END;
$$;

ALTER FUNCTION public.list_patient_services_and_availability() OWNER TO postgres;
REVOKE ALL ON FUNCTION public.list_patient_services_and_availability() FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.list_patient_services_and_availability() TO authenticated;

COMMIT;
