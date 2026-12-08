begin;

create function public.get_patient_appointments(appointment uuid default null)
returns table(id uuid, appointment_code text, doctor text, clinic text, service text, timezone text,
    starts timestamptz, ends timestamptz, status text, version integer, booking_reason text,
    cancellation_reason text, consultation_id uuid)
language sql stable security definer set search_path = '' as $$
    select a.id,a.appointment_code,d.full_name,c.name,h.name,c.timezone,a.appointment_start,a.appointment_end,
        a.status,a.version,a.booking_reason,a.cancellation_reason,cv.id
    from public.appointments a join public.doctor_profiles d on d.id=a.doctor_id
    join public.clinics c on c.id=a.clinic_id
    join public.clinic_services cs on cs.id=a.clinic_service_id
    join public.healthcare_services h on h.id=cs.service_id
    left join public.consultations cv on cv.appointment_id=a.id and cv.status='completed'
    where doctor_internal.owns_patient(a.patient_id) and (appointment is null or a.id=appointment)
    order by a.appointment_start desc,a.id
$$;

create function public.cancel_patient_appointment(appointment uuid, expected_version integer, reason text)
returns void language plpgsql security definer set search_path = '' as $$
declare previous public.appointments; changed public.appointments; r public.appointment_reschedule_requests;
begin
    select * into previous from public.appointments where id=appointment;
    if not coalesce(doctor_internal.owns_patient(previous.patient_id),false) then
        raise exception 'Access denied' using errcode='42501';
    end if;
    perform doctor_internal.lock_doctor(previous.doctor_id);
    select * into previous from public.appointments where id=appointment for update;
    if previous.version is distinct from expected_version then
        raise exception 'Stale appointment' using errcode='40001';
    end if;
    reason := regexp_replace(reason, '^[[:space:]]+|[[:space:]]+$', '', 'g');
    if previous.status not in ('pending','confirmed') or nullif(reason,'') is null or char_length(reason)>500 then
        raise exception 'Invalid cancellation' using errcode='22023';
    end if;
    perform 1 from public.appointment_slots where id=previous.slot_id and status='booked' for update;
    if not found or previous.appointment_start <= clock_timestamp() then
        raise exception 'Appointment unavailable for cancellation' using errcode='40001';
    end if;
    perform doctor_internal.expire_doctor_requests(previous.doctor_id, appointment);
    select * into r from public.appointment_reschedule_requests where appointment_id=appointment and status='pending' for update;
    if found then perform doctor_internal.close_reschedule(r,'cancelled',auth.uid()); end if;
    update public.appointments set status='cancelled',cancelled_at=clock_timestamp(),
        cancellation_reason=reason,version=version+1 where id=appointment returning * into changed;
    perform doctor_internal.release_slot(changed.slot_id,'booked');
    perform doctor_internal.appointment_event(changed,previous,'appointment_cancelled',reason);
end
$$;

create function public.complete_doctor_consultation(version_id uuid, expected_updated_at timestamptz,
    symptoms text, diagnosis text, clinical_notes text, patient_summary text, medical_advice text,
    follow_up_date date, prescriptions jsonb) returns void
language plpgsql security invoker set search_path = '' as $$
declare saved_at timestamptz;
begin
    saved_at := public.save_doctor_consultation_draft(version_id,expected_updated_at,symptoms,diagnosis,
        clinical_notes,patient_summary,medical_advice,follow_up_date,prescriptions);
    perform public.publish_doctor_consultation_version(version_id,saved_at);
end
$$;

revoke all on function public.get_patient_appointments(uuid), public.cancel_patient_appointment(uuid,integer,text),
    public.complete_doctor_consultation(uuid,timestamptz,text,text,text,text,text,date,jsonb)
    from public,anon,authenticated,service_role;
grant execute on function public.get_patient_appointments(uuid), public.cancel_patient_appointment(uuid,integer,text),
    public.complete_doctor_consultation(uuid,timestamptz,text,text,text,text,text,date,jsonb) to authenticated;

commit;
