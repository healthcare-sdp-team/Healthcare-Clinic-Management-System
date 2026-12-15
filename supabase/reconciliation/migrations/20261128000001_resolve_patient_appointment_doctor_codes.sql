begin;

-- Patients cannot read doctor_profiles directly. Keep the privileged read scoped
-- to owned appointments and doctors who meet the public directory rules.
create function public.resolve_patient_appointment_doctor_codes(appointment_ids uuid[])
returns table(appointment_id uuid, doctor_code text)
language plpgsql stable security definer set search_path = '' as $$
begin
    if doctor_internal.role() is distinct from 'patient' then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if coalesce(pg_catalog.cardinality(appointment_ids), 0) = 0 then
        return;
    end if;

    if pg_catalog.cardinality(appointment_ids) > 100 then
        raise exception 'Provide at most 100 appointment IDs' using errcode = '22023';
    end if;

    return query
        select a.id, d.doctor_code
        from public.appointments a
        join public.doctor_profiles d on d.id = a.doctor_id
        where a.id = any(appointment_ids)
            and doctor_internal.owns_patient(a.patient_id)
            and doctor_internal.is_directory_doctor(d);
end;
$$;

revoke execute on function public.resolve_patient_appointment_doctor_codes(uuid[])
    from public, anon, authenticated, service_role;
grant execute on function public.resolve_patient_appointment_doctor_codes(uuid[])
    to authenticated;

commit;
