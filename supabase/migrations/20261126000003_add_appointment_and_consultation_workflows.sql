begin;

create function doctor_internal.appointment_event(a public.appointments, previous public.appointments, kind text, note text default null)
returns void language plpgsql set search_path = '' as $$
declare recipient uuid; doctor_account uuid;
begin
    insert into public.appointment_history(appointment_id,action,old_values,new_values,reason,changed_by)
    values(a.id,kind,case when previous.id is not null then
        jsonb_build_object('status',previous.status,'slot_id',previous.slot_id,'version',previous.version) end,
        jsonb_build_object('status',a.status,'slot_id',a.slot_id,'version',a.version),note,auth.uid());
    perform doctor_internal.audit(kind,'appointment',a.id,array['status','slot_id','version']);
    select account_id into recipient from public.patient_profiles where id = a.patient_id;
    select account_id into doctor_account from public.doctor_profiles where id = a.doctor_id;
    perform doctor_internal.notify(recipient,'appointment:' || a.id || ':' || a.version,kind,
        'Appointment update','Your appointment has been updated.','appointment',a.id);
    perform doctor_internal.notify(doctor_account,'appointment:' || a.id || ':' || a.version,kind,
        'Appointment update','An assigned appointment has been updated.','appointment',a.id);
end
$$;

create function doctor_internal.bookable_slot(slot public.appointment_slots, service uuid, allow_hold boolean default false)
returns boolean language sql stable set search_path = '' as $$
    select slot.start_at > now()
       and (slot.status = 'available' or (allow_hold and slot.status = 'held' and slot.hold_expires_at > now()))
       and exists (select 1 from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
           where d.id = slot.doctor_id and d.is_public and u.role = 'doctor' and u.status = 'active' and not u.must_change_password)
       and doctor_internal.eligible_service(slot.doctor_id,slot.clinic_id,service)
       and exists (select 1 from public.doctor_schedules s where s.id = slot.schedule_id
           and (cardinality(s.clinic_service_ids) = 0 or service = any(s.clinic_service_ids)))
       and exists (select 1 from doctor_internal.slot_candidates(slot.doctor_id,now()) c
           where (c.schedule_id,c.start_at,c.end_at) = (slot.schedule_id,slot.start_at,slot.end_at))
$$;

create function public.list_doctor_booking_slots(clinic_service uuid, cursor_at timestamptz default now(), page_size integer default 25)
returns table(slot_id uuid, doctor_code text, clinic_name text, service_name text, start_at timestamptz, end_at timestamptz)
language sql stable security definer set search_path = '' as $$
    select s.id,d.doctor_code,c.name,h.name,s.start_at,s.end_at
    from public.appointment_slots s join public.doctor_profiles d on d.id = s.doctor_id
    join public.clinics c on c.id = s.clinic_id join public.clinic_services cs on cs.id = clinic_service and cs.clinic_id = c.id
    join public.healthcare_services h on h.id = cs.service_id
    where doctor_internal.role() = 'patient' and s.status = 'available' and s.start_at >= cursor_at
      and doctor_internal.bookable_slot(s,clinic_service)
    order by s.start_at,s.id limit greatest(0, least(page_size,100))
$$;

create function public.book_doctor_appointment(request_id uuid, slot uuid, clinic_service uuid, reason text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare patient uuid; s public.appointment_slots; a public.appointments;
begin
    if doctor_internal.role() is distinct from 'patient' then raise exception 'Access denied' using errcode = '42501'; end if;
    select id into patient from public.patient_profiles where account_id = auth.uid();
    if patient is null or request_id is null then raise exception 'Patient and request ID required' using errcode = '22023'; end if;
    perform pg_advisory_xact_lock(hashtextextended(request_id::text,17674));
    select * into a from public.appointments where id = request_id;
    if found then
        if a.created_by = auth.uid() and a.patient_id = patient and a.slot_id = slot and a.clinic_service_id = clinic_service
           and a.booking_reason is not distinct from reason then return a.id; end if;
        raise exception 'Request ID already used' using errcode = '23505';
    end if;
    select * into s from public.appointment_slots where id = slot;
    if s.id is null then raise exception 'Slot unavailable' using errcode = '40001'; end if;
    perform doctor_internal.lock_doctor(s.doctor_id);
    select * into s from public.appointment_slots where id = slot for update;
    if not coalesce(doctor_internal.bookable_slot(s,clinic_service),false) then raise exception 'Slot unavailable' using errcode = '40001'; end if;
    insert into public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
        appointment_start,appointment_end,booking_reason,created_by)
    values(request_id,patient,s.doctor_id,s.clinic_id,clinic_service,s.id,s.start_at,s.end_at,reason,auth.uid()) returning * into a;
    update public.appointment_slots set status = 'booked',version = version + 1 where id = s.id;
    perform doctor_internal.appointment_event(a,null,'appointment_created');
    return a.id;
end
$$;

create function doctor_internal.release_slot(slot uuid, required_status text) returns void
language sql set search_path = '' as $$
    update public.appointment_slots s set status = case when exists (
        select 1 from doctor_internal.slot_candidates(s.doctor_id,now()) c
        where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at)
    ) then 'available' else 'expired' end, hold_expires_at = null, version = s.version + 1
    where s.id = slot and s.status = required_status
$$;

create function doctor_internal.close_reschedule(r public.appointment_reschedule_requests, outcome text, actor uuid)
returns void language plpgsql set search_path = '' as $$
declare a public.appointments; recipient uuid;
begin
    update public.appointment_reschedule_requests set status = outcome, responded_at = now(), responded_by = actor
    where id = r.id and status = 'pending';
    if not found then raise exception 'Request no longer pending' using errcode = '40001'; end if;
    if outcome <> 'accepted' then perform doctor_internal.release_slot(r.proposed_slot_id,'held'); end if;
    select * into a from public.appointments where id = r.appointment_id;
    select account_id into recipient from public.doctor_profiles where id = a.doctor_id;
    perform doctor_internal.notify(recipient,'reschedule:' || r.id || ':' || outcome,'reschedule_' || outcome,
        'Reschedule request updated','A reschedule decision is available.','appointment',a.id);
    select account_id into recipient from public.patient_profiles where id = a.patient_id;
    perform doctor_internal.notify(recipient,'reschedule:' || r.id || ':' || outcome,'reschedule_' || outcome,
        'Reschedule request updated','A reschedule decision is available.','appointment',a.id);
    if actor is not null then perform doctor_internal.audit('reschedule_' || outcome,'appointment_reschedule',r.id); end if;
end
$$;

create function public.change_doctor_appointment_status(appointment uuid, expected_version integer, next_status text, reason text default null)
returns integer language plpgsql security definer set search_path = '' as $$
declare old_a public.appointments; a public.appointments; r public.appointment_reschedule_requests;
begin
    select * into old_a from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(old_a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(old_a.doctor_id);
    select * into old_a from public.appointments where id = appointment for update;
    if old_a.version is distinct from expected_version then raise exception 'Stale appointment' using errcode = '40001'; end if;
    if next_status is null or next_status not in ('confirmed','cancelled') or next_status = old_a.status
        or (next_status = 'cancelled' and nullif(btrim(reason),'') is null) then
        raise exception 'Invalid appointment action' using errcode = '22023';
    end if;
    if next_status = 'cancelled' then
        select * into r from public.appointment_reschedule_requests where appointment_id = appointment and status = 'pending' for update;
        if found then perform doctor_internal.close_reschedule(r,'cancelled',auth.uid()); end if;
    end if;
    update public.appointments set status = next_status, version = version + 1,
        confirmed_at = case when next_status = 'confirmed' then now() else confirmed_at end,
        cancelled_at = case when next_status = 'cancelled' then now() end,
        cancellation_reason = case when next_status = 'cancelled' then reason end
    where id = appointment returning * into a;
    if next_status = 'cancelled' then perform doctor_internal.release_slot(a.slot_id,'booked'); end if;
    perform doctor_internal.appointment_event(a,old_a,'appointment_' || next_status,reason);
    return a.version;
end
$$;

-- Hold duration is an operational decision. A reviewed migration can enable it.
create function doctor_internal.reschedule_hold() returns interval
language sql immutable set search_path = '' as $$ select null::interval $$;

create function public.request_doctor_appointment_reschedule(appointment uuid, proposed_slot uuid, expected_version integer, reason text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare a public.appointments; s public.appointment_slots; recipient uuid; result uuid; deadline timestamptz;
begin
    select * into a from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into a from public.appointments where id = appointment for update;
    select * into s from public.appointment_slots where id = proposed_slot and doctor_id = a.doctor_id for update;
    select account_id into recipient from public.patient_profiles where id = a.patient_id;
    deadline := least(now() + doctor_internal.reschedule_hold(), a.appointment_start, s.start_at);
    if doctor_internal.reschedule_hold() is null or deadline is null or deadline <= now() or recipient is null
        or a.version is distinct from expected_version or a.status <> 'confirmed' or s.clinic_id is distinct from a.clinic_id
        or not coalesce(doctor_internal.bookable_slot(s,a.clinic_service_id),false)
        or nullif(btrim(reason),'') is null then raise exception 'Rescheduling unavailable' using errcode = '22023'; end if;
    insert into public.appointment_reschedule_requests(appointment_id,original_slot_id,proposed_slot_id,
        requested_by,reason,expected_version,expires_at)
    values(a.id,a.slot_id,s.id,auth.uid(),reason,a.version,deadline) returning id into result;
    update public.appointment_slots set status = 'held',hold_expires_at = deadline,version = version + 1 where id = s.id;
    perform doctor_internal.audit('reschedule_requested','appointment_reschedule',result);
    perform doctor_internal.notify(recipient,'reschedule:' || result,'reschedule_requested',
        'Appointment reschedule requested','Review the proposed appointment time.','appointment',a.id);
    return result;
end
$$;

create function public.respond_to_doctor_appointment_reschedule(request uuid, accept boolean)
returns text language plpgsql security definer set search_path = '' as $$
declare r public.appointment_reschedule_requests; a public.appointments; previous public.appointments; s public.appointment_slots;
begin
    select * into r from public.appointment_reschedule_requests where id = request;
    select * into a from public.appointments where id = r.appointment_id;
    if not coalesce(doctor_internal.owns_patient(a.patient_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into a from public.appointments where id = r.appointment_id for update;
    select * into r from public.appointment_reschedule_requests where id = request for update;
    if r.status <> 'pending' or accept is null then raise exception 'Request unavailable' using errcode = '22023'; end if;
    if r.expires_at <= now() then
        perform doctor_internal.close_reschedule(r,'expired',null);
        return 'expired';
    end if;
    if not accept then
        perform doctor_internal.close_reschedule(r,'rejected',auth.uid());
        return 'rejected';
    end if;
    select * into s from public.appointment_slots where id = r.proposed_slot_id for update;
    if a.version <> r.expected_version or a.status <> 'confirmed' or a.slot_id <> r.original_slot_id
        or (s.doctor_id,s.clinic_id) is distinct from (a.doctor_id,a.clinic_id)
        or s.status is distinct from 'held' or s.hold_expires_at is distinct from r.expires_at
        or not coalesce(doctor_internal.bookable_slot(s,a.clinic_service_id,true),false) then
        raise exception 'Appointment or held slot no longer eligible' using errcode = '40001';
    end if;
    previous := a;
    update public.appointments set slot_id = s.id, appointment_start = s.start_at, appointment_end = s.end_at,
        version = version + 1 where id = a.id returning * into a;
    update public.appointment_slots set status = 'booked',hold_expires_at = null,version = version + 1 where id = s.id;
    perform doctor_internal.release_slot(previous.slot_id,'booked');
    perform doctor_internal.close_reschedule(r,'accepted',auth.uid());
    perform doctor_internal.appointment_event(a,previous,'appointment_rescheduled');
    return 'accepted';
end
$$;

create function public.release_expired_doctor_reschedules() returns integer
language plpgsql security definer set search_path = '' as $$
declare target record; r public.appointment_reschedule_requests; released integer := 0;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    for target in select a.doctor_id,rq.id from public.appointment_reschedule_requests rq
        join public.appointments a on a.id = rq.appointment_id
        where rq.status = 'pending' and rq.expires_at <= now()
        order by a.doctor_id,rq.id limit 100
    loop
        perform doctor_internal.lock_doctor(target.doctor_id);
        select * into r from public.appointment_reschedule_requests where id = target.id and status = 'pending' for update;
        if found then
            perform doctor_internal.close_reschedule(r,'expired',auth.uid());
            released := released + 1;
        end if;
    end loop;
    return released;
end
$$;

create function doctor_internal.new_consultation_version(c public.consultations, a public.appointments,
    previous public.consultation_versions, reason text) returns uuid
language plpgsql set search_path = '' as $$
declare result uuid;
begin
    insert into public.consultation_versions(consultation_id,version_number,symptoms,diagnosis,clinical_notes,
        patient_summary,medical_advice,follow_up_date,amendment_reason,previous_version_id,doctor_snapshot,clinic_snapshot,created_by)
    select c.id,coalesce(previous.version_number + 1,1),previous.symptoms,previous.diagnosis,previous.clinical_notes,
        previous.patient_summary,previous.medical_advice,previous.follow_up_date,reason,previous.id,
        jsonb_build_object('code',d.doctor_code,'name',d.full_name),jsonb_build_object('code',cl.clinic_code,'name',cl.name),auth.uid()
    from public.doctor_profiles d cross join public.clinics cl where d.id = a.doctor_id and cl.id = a.clinic_id
    returning id into result;
    if previous.id is not null then
        insert into public.prescription_items(consultation_version_id,medicine_name,dosage,frequency,duration,instructions,display_order)
        select result,medicine_name,dosage,frequency,duration,instructions,display_order
        from public.prescription_items where consultation_version_id = previous.id;
    end if;
    return result;
end
$$;

create function public.start_doctor_consultation(appointment uuid, expected_version integer)
returns uuid language plpgsql security definer set search_path = '' as $$
declare previous public.appointments; a public.appointments; c public.consultations;
begin
    select * into previous from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(previous.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(previous.doctor_id);
    select * into previous from public.appointments where id = appointment for update;
    if previous.version is distinct from expected_version or previous.status <> 'confirmed'
        or exists (select 1 from public.appointment_reschedule_requests r where r.appointment_id = appointment and r.status = 'pending') then
        raise exception 'Appointment unavailable for consultation' using errcode = '40001';
    end if;
    insert into public.consultations(appointment_id) values(appointment) returning * into c;
    update public.appointments set status = 'in_progress',version = version + 1 where id = appointment returning * into a;
    perform doctor_internal.appointment_event(a,previous,'consultation_started');
    perform doctor_internal.audit('consultation_started','consultation',c.id);
    return doctor_internal.new_consultation_version(c,a,null,null);
end
$$;

create function doctor_internal.consultation_doctor(version_id uuid) returns uuid
language sql stable set search_path = '' as $$
    select a.doctor_id from public.consultation_versions v join public.consultations c on c.id = v.consultation_id
    join public.appointments a on a.id = c.appointment_id where v.id = version_id
$$;

create function public.save_doctor_consultation_draft(version_id uuid, expected_updated_at timestamptz,
    symptoms text, diagnosis text, clinical_notes text, patient_summary text, medical_advice text, follow_up_date date,
    prescriptions jsonb) returns timestamptz
language plpgsql security definer set search_path = '' as $$
declare doctor uuid; v public.consultation_versions; item jsonb; item_order integer := 0;
begin
    doctor := doctor_internal.consultation_doctor(version_id);
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    select * into v from public.consultation_versions where id = version_id for update;
    if v.status is distinct from 'draft' or v.updated_at is distinct from expected_updated_at then
        raise exception 'Draft unavailable or stale' using errcode = '40001'; end if;
    if jsonb_typeof(prescriptions) is distinct from 'array' then raise exception 'Invalid prescriptions' using errcode = '22023'; end if;
    delete from public.prescription_items where consultation_version_id = version_id;
    for item in select value from jsonb_array_elements(prescriptions) loop
        if jsonb_typeof(item) <> 'object' or item - 'medicine_name' - 'dosage' - 'frequency' - 'duration' - 'instructions' <> '{}'
            or jsonb_typeof(item->'medicine_name') is distinct from 'string'
            or exists (select 1 from jsonb_each(item) x where jsonb_typeof(x.value) not in ('string','null')) then
            raise exception 'Invalid prescription item' using errcode = '22023'; end if;
        item_order := item_order + 1;
        insert into public.prescription_items(consultation_version_id,medicine_name,dosage,frequency,duration,instructions,display_order)
        values(version_id,item->>'medicine_name',item->>'dosage',item->>'frequency',item->>'duration',item->>'instructions',item_order);
    end loop;
    update public.consultation_versions v2 set symptoms = save_doctor_consultation_draft.symptoms,
        diagnosis = save_doctor_consultation_draft.diagnosis,clinical_notes = save_doctor_consultation_draft.clinical_notes,
        patient_summary = save_doctor_consultation_draft.patient_summary,medical_advice = save_doctor_consultation_draft.medical_advice,
        follow_up_date = save_doctor_consultation_draft.follow_up_date where id = version_id returning v2.* into v;
    perform doctor_internal.audit('consultation_draft_saved','consultation_version',version_id);
    return v.updated_at;
end
$$;

create function public.publish_doctor_consultation_version(version_id uuid, expected_updated_at timestamptz)
returns void language plpgsql security definer set search_path = '' as $$
declare doctor uuid; v public.consultation_versions; c public.consultations; previous public.appointments; a public.appointments; recipient uuid;
begin
    doctor := doctor_internal.consultation_doctor(version_id);
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    select * into v from public.consultation_versions where id = version_id for update;
    select * into c from public.consultations where id = v.consultation_id for update;
    select * into previous from public.appointments where id = c.appointment_id for update;
    if v.status is distinct from 'draft' or v.updated_at is distinct from expected_updated_at
        or (v.version_number = 1 and (c.status <> 'draft' or previous.status <> 'in_progress'))
        or (v.version_number > 1 and (c.status <> 'completed' or previous.status <> 'completed')) then
        raise exception 'Version unavailable or stale' using errcode = '40001';
    end if;
    update public.consultation_versions set status = 'published',published_at = now() where id = version_id;
    if v.version_number = 1 then
        update public.consultations set status = 'completed',completed_at = now() where id = c.id;
        update public.appointments set status = 'completed',completed_at = now(),version = version + 1
        where id = previous.id returning * into a;
        perform doctor_internal.appointment_event(a,previous,'appointment_completed');
    else
        select account_id into recipient from public.patient_profiles where id = previous.patient_id;
        perform doctor_internal.notify(recipient,'consultation_version:' || v.id,'consultation_amended',
            'Consultation summary updated','A revised consultation summary is available.','consultation',c.id);
    end if;
    perform doctor_internal.audit(case when v.version_number = 1 then 'consultation_completed' else 'consultation_amended' end,
        'consultation_version',version_id);
end
$$;

create function public.amend_doctor_consultation(consultation uuid, expected_version integer, reason text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare c public.consultations; a public.appointments; previous public.consultation_versions;
begin
    select * into c from public.consultations where id = consultation;
    select * into a from public.appointments where id = c.appointment_id;
    if not coalesce(doctor_internal.owns_doctor(a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into c from public.consultations where id = consultation for update;
    select * into previous from public.consultation_versions where consultation_id = consultation
        order by version_number desc limit 1 for update;
    if c.status <> 'completed' or previous.status is distinct from 'published'
        or previous.version_number is distinct from expected_version or nullif(btrim(reason),'') is null then
        raise exception 'Amendment unavailable, stale or reason missing' using errcode = '22023';
    end if;
    return doctor_internal.new_consultation_version(c,a,previous,reason);
end
$$;

create function public.get_patient_consultation_summary(consultation uuid) returns jsonb
language sql stable security definer set search_path = '' as $$
    select jsonb_build_object('consultation_code',c.consultation_code,'version',v.version_number,
       'patient_summary',v.patient_summary,'medical_advice',v.medical_advice,'follow_up_date',v.follow_up_date,
       'published_at',v.published_at,'prescriptions',coalesce((
           select jsonb_agg(jsonb_build_object('medicine_name',p.medicine_name,'dosage',p.dosage,'frequency',p.frequency,
             'duration',p.duration,'instructions',p.instructions) order by p.display_order)
           from public.prescription_items p where p.consultation_version_id = v.id
       ),'[]'::jsonb))
    from public.consultations c join public.appointments a on a.id = c.appointment_id
    join public.consultation_versions v on v.consultation_id = c.id
    where c.id = consultation and c.status = 'completed' and v.status = 'published'
       and doctor_internal.owns_patient(a.patient_id)
    order by v.version_number desc limit 1
$$;

revoke execute on all functions in schema doctor_internal from public;
do $$
declare routine regprocedure;
begin
    for routine in select p.oid::regprocedure from pg_proc p join pg_namespace n on n.oid = p.pronamespace
        where n.nspname = 'public' and p.proname in ('list_doctor_booking_slots','book_doctor_appointment',
        'change_doctor_appointment_status','request_doctor_appointment_reschedule','respond_to_doctor_appointment_reschedule',
        'release_expired_doctor_reschedules','start_doctor_consultation','save_doctor_consultation_draft',
        'publish_doctor_consultation_version','amend_doctor_consultation','get_patient_consultation_summary')
    loop
        execute format('revoke execute on function %s from public, anon, authenticated, service_role',routine);
        execute format('grant execute on function %s to authenticated',routine);
    end loop;
end
$$;
commit;
