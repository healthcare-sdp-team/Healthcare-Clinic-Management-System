-- M10 review draft. Requires the deployed Patient services directory RPC.
BEGIN;

CREATE FUNCTION public.list_patient_clinic_locations()
RETURNS TABLE (clinic_id uuid, address text)
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $function$
DECLARE
    directory jsonb;
BEGIN
    -- The existing directory checks the authenticated active Patient and session
    -- and returns only clinics with eligible published Doctor offerings.
    directory := public.list_patient_services_and_availability();

    RETURN QUERY
    SELECT clinic.id, clinic.address
    FROM pg_catalog.jsonb_to_recordset(directory -> 'clinics') AS eligible(id uuid)
    JOIN public.clinics clinic ON clinic.id = eligible.id
    WHERE clinic.status = 'active'
      AND nullif(btrim(clinic.address), '') IS NOT NULL
    ORDER BY clinic.id;
END;
$function$;

ALTER FUNCTION public.list_patient_clinic_locations() OWNER TO postgres;
REVOKE ALL ON FUNCTION public.list_patient_clinic_locations() FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.list_patient_clinic_locations() TO authenticated;

COMMIT;
