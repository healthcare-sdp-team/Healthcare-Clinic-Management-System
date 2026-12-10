-- Package F. Empty catalog by design. Review candidate only.
CREATE TABLE public.consultation_types (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    code text NOT NULL UNIQUE CHECK (code ~ '^[a-z][a-z0-9_-]{0,49}$'),
    name text NOT NULL CHECK (name = btrim(name) AND char_length(name) BETWEEN 1 AND 100),
    active boolean NOT NULL DEFAULT true
);

CREATE TABLE public.doctor_consultation_type_eligibility (
    doctor_id uuid NOT NULL REFERENCES public.doctor_profiles(id),
    clinic_service_id uuid NOT NULL REFERENCES public.clinic_services(id),
    consultation_type_id uuid NOT NULL REFERENCES public.consultation_types(id),
    PRIMARY KEY (doctor_id, clinic_service_id, consultation_type_id)
);

ALTER TABLE public.consultation_types ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.doctor_consultation_type_eligibility ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.consultation_types, public.doctor_consultation_type_eligibility FROM public, anon, authenticated;

ALTER TABLE public.appointments
    ADD COLUMN consultation_type_id uuid REFERENCES public.consultation_types(id),
    ADD COLUMN consultation_type_name text,
    ADD CONSTRAINT appointment_consultation_type_snapshot
        CHECK ((consultation_type_id IS NULL) = (consultation_type_name IS NULL));

CREATE FUNCTION public.list_patient_consultation_types()
RETURNS TABLE(doctor_code text, clinic_service_id uuid, consultation_type_id uuid, consultation_type_name text)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = '' AS $$
    SELECT d.doctor_code, cs.id, t.id, t.name
    FROM public.doctor_consultation_type_eligibility e
    JOIN public.consultation_types t ON t.id = e.consultation_type_id AND t.active
    JOIN public.doctor_profiles d ON d.id = e.doctor_id AND doctor_internal.is_directory_doctor(d)
    JOIN public.clinic_services cs ON cs.id = e.clinic_service_id AND cs.status = 'active'
    JOIN public.clinics c ON c.id = cs.clinic_id AND c.status = 'active'
    JOIN public.healthcare_services h ON h.id = cs.service_id AND h.status = 'active'
    WHERE doctor_internal.role() = 'patient' AND EXISTS (
        SELECT 1 FROM public.doctor_clinic_assignments a
        WHERE a.doctor_id = d.id AND a.clinic_service_id = cs.id AND a.status = 'active'
    )
    ORDER BY d.doctor_code, cs.id, t.name, t.id
$$;

CREATE FUNCTION public.set_consultation_type(p_code text, p_name text, p_active boolean)
RETURNS uuid LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $$
DECLARE type_id uuid;
BEGIN
    IF doctor_internal.role() IS DISTINCT FROM 'admin' OR NOT EXISTS (
        SELECT 1 FROM public.admin_profiles WHERE account_id = auth.uid() AND admin_level = 'system'
    ) THEN RAISE EXCEPTION 'System administrator required' USING ERRCODE = '42501'; END IF;
    INSERT INTO public.consultation_types(code,name,active) VALUES (p_code,btrim(p_name),p_active)
    ON CONFLICT (code) DO UPDATE SET name=excluded.name, active=excluded.active
    RETURNING id INTO type_id;
    PERFORM doctor_internal.audit('consultation_type_saved','consultation_type',type_id,ARRAY['name','active']);
    RETURN type_id;
END
$$;

CREATE FUNCTION public.set_doctor_consultation_type_eligibility(
    p_doctor uuid, p_clinic_service uuid, p_type uuid, p_eligible boolean
) RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $$
BEGIN
    IF doctor_internal.role() IS DISTINCT FROM 'admin' OR NOT EXISTS (
        SELECT 1 FROM public.admin_profiles WHERE account_id = auth.uid() AND admin_level = 'system'
    ) THEN RAISE EXCEPTION 'System administrator required' USING ERRCODE = '42501'; END IF;
    IF p_eligible IS NULL THEN
        RAISE EXCEPTION 'Eligibility is required' USING ERRCODE = '22023';
    END IF;
    PERFORM doctor_internal.lock_doctor(p_doctor);
    IF p_eligible THEN
        IF NOT EXISTS (SELECT 1 FROM public.doctor_clinic_assignments
            WHERE doctor_id = p_doctor AND clinic_service_id = p_clinic_service AND status = 'active')
        THEN RAISE EXCEPTION 'Active Doctor offering required' USING ERRCODE = '22023'; END IF;
        INSERT INTO public.doctor_consultation_type_eligibility
        VALUES (p_doctor,p_clinic_service,p_type) ON CONFLICT DO NOTHING;
    ELSE
        DELETE FROM public.doctor_consultation_type_eligibility
        WHERE doctor_id = p_doctor AND clinic_service_id = p_clinic_service AND consultation_type_id = p_type;
    END IF;
    PERFORM doctor_internal.audit('consultation_type_eligibility_changed','doctor_profile',p_doctor,
        ARRAY['clinic_service_id','consultation_type_id']);
END
$$;

CREATE OR REPLACE FUNCTION doctor_internal.book_appointment_with_type(request_id uuid, slot uuid, clinic_service uuid, reason text, requested_type uuid)
 RETURNS uuid
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare patient uuid; s public.appointment_slots; a public.appointments; offered_type record; type_name text; typing_enabled boolean := false;
begin
    if doctor_internal.role() is distinct from 'patient' then raise exception 'Access denied' using errcode = '42501'; end if;
    select id into patient from public.patient_profiles where account_id = auth.uid();
    if patient is null or request_id is null then raise exception 'Patient and request ID required' using errcode = '22023'; end if;
    perform pg_advisory_xact_lock(hashtextextended(request_id::text,17674));
    select * into a from public.appointments where id = request_id;
    if found then
        if a.created_by = auth.uid() and a.patient_id = patient and a.slot_id = slot and a.clinic_service_id = clinic_service
           and a.booking_reason is not distinct from reason
           and a.consultation_type_id is not distinct from requested_type then return a.id; end if;
        raise exception 'Request ID already used' using errcode = '23505';
    end if;
    select * into s from public.appointment_slots where id = slot;
    if s.id is null then raise exception 'Slot unavailable' using errcode = '40001'; end if;
    perform doctor_internal.lock_doctor(s.doctor_id);
    select * into s from public.appointment_slots where id = slot for update;
    perform doctor_internal.expire_doctor_requests(s.doctor_id, null);
    select * into s from public.appointment_slots where id = slot;
    if s.start_at <= clock_timestamp() or not coalesce(doctor_internal.bookable_slot(s,clinic_service),false) then raise exception 'Slot unavailable' using errcode = '40001'; end if;
    -- All eligibility administration uses the same Doctor lock. Lock the catalog rows so
    -- a concurrent catalog deactivation cannot invalidate an accepted selection.
    FOR offered_type IN
        SELECT t.id, t.name, t.active
        FROM public.doctor_consultation_type_eligibility e
        JOIN public.consultation_types t ON t.id = e.consultation_type_id
        WHERE e.doctor_id = s.doctor_id AND e.clinic_service_id = clinic_service
        ORDER BY t.id FOR SHARE OF t
    LOOP
        typing_enabled := true;
        IF offered_type.id = requested_type AND offered_type.active THEN
            type_name := offered_type.name;
        END IF;
    END LOOP;
    IF (typing_enabled OR requested_type IS NOT NULL) AND type_name IS NULL THEN
        RAISE EXCEPTION 'Select an available consultation type for this offering' USING ERRCODE = '22023';
    END IF;
    insert into public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
        appointment_start,appointment_end,booking_reason,created_by,consultation_type_id,consultation_type_name)
    values(request_id,patient,s.doctor_id,s.clinic_id,clinic_service,s.id,s.start_at,s.end_at,reason,auth.uid(),requested_type,type_name) returning * into a;
    update public.appointment_slots set status = 'booked',version = version + 1 where id = s.id;
    perform doctor_internal.appointment_event(a,null,'appointment_created');
    return a.id;
end
$function$;

CREATE OR REPLACE FUNCTION public.book_doctor_appointment(request_id uuid, slot uuid, clinic_service uuid, reason text)
RETURNS uuid LANGUAGE sql SECURITY DEFINER SET search_path = '' AS $$
    SELECT doctor_internal.book_appointment_with_type(request_id, slot, clinic_service, reason, NULL)
$$;

CREATE FUNCTION public.book_doctor_appointment_with_type(
    request_id uuid, slot uuid, clinic_service uuid, reason text, consultation_type uuid
) RETURNS uuid LANGUAGE sql SECURITY DEFINER SET search_path = '' AS $$
    SELECT doctor_internal.book_appointment_with_type(request_id, slot, clinic_service, reason, consultation_type)
$$;

REVOKE ALL ON FUNCTION doctor_internal.book_appointment_with_type(uuid,uuid,uuid,text,uuid)
FROM public, anon, authenticated, service_role;
REVOKE ALL ON FUNCTION public.list_patient_consultation_types(),
    public.set_consultation_type(text,text,boolean),
    public.set_doctor_consultation_type_eligibility(uuid,uuid,uuid,boolean),
    public.book_doctor_appointment_with_type(uuid,uuid,uuid,text,uuid) FROM public, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.list_patient_consultation_types(),
    public.set_consultation_type(text,text,boolean),
    public.set_doctor_consultation_type_eligibility(uuid,uuid,uuid,boolean),
    public.book_doctor_appointment_with_type(uuid,uuid,uuid,text,uuid) TO authenticated;
