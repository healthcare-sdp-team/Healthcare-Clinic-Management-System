begin;

create function public.list_eligible_clinic_services()
returns table(clinic_service_id uuid, clinic_name text, service_name text)
language sql stable security definer set search_path = '' as $$
    select distinct cs.id,c.name,s.name
    from public.clinic_services cs
    join public.clinics c on c.id = cs.clinic_id
    join public.healthcare_services s on s.id = cs.service_id
    join public.doctor_clinic_assignments a on a.clinic_service_id = cs.id
    join public.doctor_profiles d on d.id = a.doctor_id
    join public.user_accounts u on u.id = d.account_id
    where doctor_internal.role() = 'patient' and d.is_public and u.role = 'doctor' and u.status = 'active'
        and not u.must_change_password and a.status = 'active' and cs.status = 'active'
        and c.status = 'active' and s.status = 'active'
    order by c.name,s.name,cs.id
$$;

create function public.get_doctor_appointment_patient(appointment uuid)
returns table(patient_code text, full_name text)
language sql stable security definer set search_path = '' as $$
    select p.patient_code,p.full_name
    from public.patient_profiles p join public.appointments a on a.patient_id = p.id
    where a.id = appointment and doctor_internal.owns_doctor(a.doctor_id)
$$;

create function public.list_patient_consultations()
returns table(consultation_id uuid, consultation_code text, appointment_id uuid, published_at timestamptz)
language sql stable security definer set search_path = '' as $$
    select c.id,c.consultation_code,a.id,c.completed_at
    from public.consultations c join public.appointments a on a.id = c.appointment_id
    where c.status = 'completed' and doctor_internal.owns_patient(a.patient_id)
    order by c.completed_at desc,c.id
$$;

create function public.set_doctor_clinic_assignment(doctor uuid, clinic_service uuid, enable boolean)
returns uuid language plpgsql security definer set search_path = '' as $$
declare result uuid;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    if enable is null then raise exception 'Assignment action required' using errcode = '22023'; end if;
    perform doctor_internal.lock_doctor(doctor);
    select id into result from public.doctor_clinic_assignments
    where doctor_id = doctor and clinic_service_id = clinic_service and status = 'active' for update;
    if enable and result is null then
        if not exists (select 1 from public.clinic_services cs join public.clinics c on c.id = cs.clinic_id
            join public.healthcare_services h on h.id = cs.service_id
            where cs.id = clinic_service and cs.status = 'active' and c.status = 'active' and h.status = 'active') then
            raise exception 'Clinic service is unavailable' using errcode = '22023';
        end if;
        if not exists (select 1 from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
            where d.id = doctor and u.role = 'doctor' and u.status = 'active') then
            raise exception 'Doctor is unavailable' using errcode = '22023';
        end if;
        insert into public.doctor_clinic_assignments(doctor_id,clinic_service_id,assigned_by)
        values(doctor,clinic_service,auth.uid()) returning id into result;
        perform doctor_internal.audit('assignment_created','doctor_assignment',result);
    elsif not enable and result is not null then
        update public.doctor_clinic_assignments set status = 'inactive',ended_at = now() where id = result;
        perform doctor_internal.audit('assignment_ended','doctor_assignment',result,array['status','ended_at']);
    else
        return result;
    end if;
    perform doctor_internal.refresh_slots(doctor,now());
    return result;
end
$$;

revoke execute on function public.list_eligible_clinic_services(),
    public.get_doctor_appointment_patient(uuid),public.list_patient_consultations(),
    public.set_doctor_clinic_assignment(uuid,uuid,boolean) from public, anon, authenticated, service_role;
grant execute on function public.list_eligible_clinic_services(),
    public.get_doctor_appointment_patient(uuid),public.list_patient_consultations(),
    public.set_doctor_clinic_assignment(uuid,uuid,boolean) to authenticated;

commit;
