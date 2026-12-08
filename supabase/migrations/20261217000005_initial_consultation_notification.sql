-- Package E. Review candidate, intentionally outside automatic migration discovery.
-- Abort if the reviewed deployed publication body or security contract has drifted.
DO $preflight$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_catalog.pg_proc
        WHERE oid = 'public.publish_doctor_consultation_version(uuid,timestamptz)'::regprocedure
          AND md5(replace(prosrc, chr(13), '')) = 'ab3231f363398b2a9a4690b826e10069'
          AND prosecdef AND proconfig = ARRAY['search_path=""']
          AND pg_get_userbyid(proowner) = 'postgres'
          AND proacl = ARRAY['postgres=X/postgres', 'authenticated=X/postgres']::aclitem[]
    ) THEN
        RAISE EXCEPTION 'Package E publication baseline changed; review the deployed definition';
    END IF;
END
$preflight$;

CREATE OR REPLACE FUNCTION public.publish_doctor_consultation_version(version_id uuid, expected_updated_at timestamp with time zone)
 RETURNS void
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare doctor uuid; v public.consultation_versions; c public.consultations; previous public.appointments;
    a public.appointments; recipient uuid; publication_time timestamptz;
begin
    doctor := doctor_internal.consultation_doctor(version_id);
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    select * into v from public.consultation_versions where id = version_id for update;
    select * into c from public.consultations where id = v.consultation_id for update;
    select * into previous from public.appointments where id = c.appointment_id for update;
    publication_time := clock_timestamp();
    if previous.appointment_start > publication_time or v.status is distinct from 'draft' or v.updated_at is distinct from expected_updated_at
        or (v.version_number = 1 and (c.status <> 'draft' or previous.status <> 'in_progress'))
        or (v.version_number > 1 and (c.status <> 'completed' or previous.status <> 'completed')) then
        raise exception 'Version unavailable or stale' using errcode = '40001';
    end if;
    if coalesce(v.symptoms, '') !~ '[^[:space:]]' or coalesce(v.diagnosis, '') !~ '[^[:space:]]' then
        raise exception 'Symptoms and diagnosis are required' using errcode = '22023';
    end if;
    update public.consultation_versions set status = 'published',published_at = publication_time where id = version_id;
    if v.version_number = 1 then
        update public.consultations set status = 'completed',completed_at = publication_time where id = c.id;
        update public.appointments set status = 'completed',completed_at = publication_time,version = version + 1
        where id = previous.id returning * into a;
        perform doctor_internal.appointment_event(a,previous,'appointment_completed');
        select account_id into strict recipient from public.patient_profiles where id = previous.patient_id;
        perform doctor_internal.notify(recipient,'consultation_version:' || v.id,'consultation_published',
            'Consultation summary available','Your consultation summary is available.','consultation',c.id);
    else
        begin
            select account_id into recipient from public.patient_profiles where id = previous.patient_id;
            perform doctor_internal.notify(recipient,'consultation_version:' || v.id,'consultation_amended',
                'Consultation summary updated','A revised consultation summary is available.','consultation',c.id);
        exception when others then
            raise log 'Consultation amendment notification failed. SQLSTATE %', SQLSTATE;
        end;
    end if;
    perform doctor_internal.audit(case when v.version_number = 1 then 'consultation_completed' else 'consultation_amended' end,
        'consultation_version',version_id);
end
$function$
;
