BEGIN;

CREATE FUNCTION public.list_patient_support_status_history(p_submission_id uuid)
RETURNS TABLE (from_status text, to_status text, created_at timestamptz)
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
    SELECT e.from_status, e.to_status, e.created_at
    FROM public.support_status_events e
    JOIN public.support_submissions s ON s.id = e.submission_id
    JOIN public.patient_profiles p ON p.id = s.patient_id
    WHERE s.id = p_submission_id
      AND p.account_id = auth.uid()
      AND doctor_internal.role() = 'patient'
      AND public.has_application_access()
    ORDER BY e.created_at, e.id
$$;

REVOKE ALL ON FUNCTION public.list_patient_support_status_history(uuid) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.list_patient_support_status_history(uuid) TO authenticated;

COMMIT;
