begin;

-- Preserve older migrations and all twenty entities.
alter table public.clinics add constraint clinic_colombo_timezone check (timezone = 'Asia/Colombo');
alter table public.prescription_items
    alter column dosage set not null, alter column frequency set not null,
    add constraint prescription_details_nonblank check (btrim(dosage) <> '' and btrim(frequency) <> '');

create or replace function public.update_doctor_profile(expected_version integer, changes jsonb)
returns integer language plpgsql security definer set search_path = '' as $$
declare profile public.doctor_profiles; fields text[];
begin
    if doctor_internal.role() is distinct from 'doctor' then raise exception 'Access denied' using errcode = '42501'; end if;
    if jsonb_typeof(changes) is distinct from 'object' or changes = '{}' then
        raise exception 'Invalid profile update' using errcode = '22023';
    end if;
    if exists (select 1 from jsonb_each(changes) x where x.key not in ('contact_number','biography','languages')
        or case when x.key = 'languages' then case when jsonb_typeof(x.value) = 'array' then
            not doctor_internal.text_list(array(select jsonb_array_elements_text(x.value)))
            or exists (select 1 from jsonb_array_elements(x.value) e where jsonb_typeof(e) <> 'string')
          else true end else jsonb_typeof(x.value) not in ('string','null') end) then
        raise exception 'Invalid or restricted profile field' using errcode = '22023';
    end if;
    select * into profile from public.doctor_profiles where account_id = auth.uid() for update;
    if profile.version is distinct from expected_version or profile.id is null then
        raise exception 'Profile unavailable or stale' using errcode = '40001';
    end if;
    select array_agg(key order by key) into fields from jsonb_each(changes)
    where value is distinct from coalesce(to_jsonb(profile)->key,'null'::jsonb);
    if fields is null then return profile.version; end if;
    update public.doctor_profiles set
        contact_number = case when changes ? 'contact_number' then changes->>'contact_number' else profile.contact_number end,
        biography = case when changes ? 'biography' then changes->>'biography' else profile.biography end,
        languages = case when changes ? 'languages' then array(select jsonb_array_elements_text(changes->'languages'))
            else profile.languages end,
        version = version + 1 where id = profile.id;
    perform doctor_internal.audit('profile_updated','doctor_profile',profile.id,fields);
    return profile.version + 1;
end
$$;

create or replace function doctor_internal.correction_enabled(field text) returns boolean
language sql immutable set search_path = '' as $$ select field in ('full_name','registration_number','designation','specialisations','qualifications') $$;

create or replace function public.review_doctor_profile_correction(request uuid, approve boolean, notes text)
returns text language plpgsql security definer set search_path = '' as $$
declare r public.profile_correction_requests; p public.doctor_profiles; outcome text;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    select * into r from public.profile_correction_requests where id = request for update;
    if r.status is distinct from 'pending' or approve is null then raise exception 'Invalid correction decision' using errcode = '22023'; end if;
    select * into p from public.doctor_profiles where id = r.doctor_id for update;
    if approve and (not doctor_internal.correction_enabled(r.field_name)
        or (to_jsonb(p)->r.field_name) is distinct from r.current_value) then
        raise exception 'Correction is unavailable or stale' using errcode = '40001';
    end if;
    outcome := case when approve then 'approved' else 'rejected' end;
    if approve then
        update public.doctor_profiles set
            full_name = case when r.field_name = 'full_name' then r.proposed_value #>> '{}' else p.full_name end,
            registration_number = case when r.field_name = 'registration_number' then r.proposed_value #>> '{}' else p.registration_number end,
            designation = case when r.field_name = 'designation' then r.proposed_value #>> '{}' else p.designation end,
            specialisations = case when r.field_name = 'specialisations' then array(select jsonb_array_elements_text(r.proposed_value)) else p.specialisations end,
            qualifications = case when r.field_name = 'qualifications' then r.proposed_value else p.qualifications end,
            version = version + 1 where id = p.id;
    end if;
    update public.profile_correction_requests set status = outcome, reviewed_by = auth.uid(),
        review_notes = notes, reviewed_at = now() where id = r.id;
    perform doctor_internal.audit('correction_' || outcome,'profile_correction',r.id);
    perform doctor_internal.notify(p.account_id,'correction:' || r.id,'profile_correction',
        'Profile correction reviewed','A profile correction decision is available.','profile_correction',r.id);
    return outcome;
end
$$;

create or replace function doctor_internal.validate_schedule() returns trigger
language plpgsql set search_path = '' as $$
declare clinic public.clinics; weekday integer;
begin
    perform doctor_internal.lock_doctor(new.doctor_id);
    if tg_op = 'UPDATE' and (new.doctor_id,new.clinic_id) is distinct from (old.doctor_id,old.clinic_id) then
        raise exception 'Schedule owner and clinic are immutable' using errcode = '23514';
    end if;
    if not new.is_active then return new; end if;
    select * into clinic from public.clinics where id = new.clinic_id;
    if new.schedule_date < (now() at time zone clinic.timezone)::date then
        raise exception 'Cannot create past availability' using errcode = '23514';
    end if;
    if not exists (select 1 from public.clinic_services s where s.clinic_id = new.clinic_id
        and doctor_internal.eligible_service(new.doctor_id,new.clinic_id,s.id)) then
        raise exception 'Active clinic assignment required' using errcode = '23514';
    end if;
    if cardinality(new.clinic_service_ids) <> (select count(distinct x) from unnest(new.clinic_service_ids) as t(x))
        or exists (select 1 from unnest(new.clinic_service_ids) as t(x)
        where not doctor_internal.eligible_service(new.doctor_id,new.clinic_id,x)) then
        raise exception 'Invalid schedule service selection' using errcode = '23514';
    end if;
    weekday := coalesce(new.day_of_week,extract(isodow from new.schedule_date)::integer);
    if new.is_working and not exists (
        select 1 from jsonb_array_elements(coalesce(clinic.operating_hours->weekday::text,'[]')) h
        where (h->>'start')::time <= new.start_time and (h->>'end')::time >= new.end_time
    ) then raise exception 'Schedule outside clinic operating hours' using errcode = '23514'; end if;
    if exists (select 1 from jsonb_array_elements(new.break_times) b
        where (b->>'start')::time < new.start_time or (b->>'end')::time > new.end_time) then
        raise exception 'Break outside working hours' using errcode = '23514';
    end if;
    if exists (
        select 1 from public.doctor_schedules s
        where s.doctor_id = new.doctor_id and s.id <> new.id and s.is_active
        and s.schedule_type = new.schedule_type
        and case when new.schedule_type = 'weekly' then s.day_of_week = new.day_of_week else s.schedule_date = new.schedule_date end
        and ((s.clinic_id = new.clinic_id and (not s.is_working or not new.is_working))
            or (s.is_working and new.is_working and s.start_time < new.end_time and new.start_time < s.end_time))
    ) then raise exception 'Conflicting schedule' using errcode = '23514'; end if;
    if new.is_working and exists (
        select 1 from public.doctor_schedules s
        where s.doctor_id = new.doctor_id and s.clinic_id <> new.clinic_id
          and s.is_active and s.is_working and s.schedule_type <> new.schedule_type
          and s.start_time < new.end_time and new.start_time < s.end_time
          and ((new.schedule_type = 'exception' and s.day_of_week = weekday
              and not exists (select 1 from public.doctor_schedules e where e.doctor_id = new.doctor_id
                  and e.clinic_id = s.clinic_id and e.is_active and e.schedule_date = new.schedule_date))
            or (new.schedule_type = 'weekly' and extract(isodow from s.schedule_date) = weekday
              and s.schedule_date >= (clock_timestamp() at time zone 'Asia/Colombo')::date
              and not exists (select 1 from public.doctor_schedules e where e.doctor_id = new.doctor_id
                  and e.clinic_id = new.clinic_id and e.is_active and e.schedule_date = s.schedule_date)))
    ) then raise exception 'Schedule conflicts with another clinic date override' using errcode = '23514'; end if;
    return new;
end
$$;

create function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz, target_day date)
returns table(schedule_id uuid, clinic_id uuid, start_at timestamptz, end_at timestamptz)
language sql stable set search_path = '' as $$
    select s.id,c.id, starts.at, starts.at + make_interval(mins => s.slot_duration)
    from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
    cross join lateral generate_series(coalesce(target_day - (anchor at time zone c.timezone)::date,0),
        coalesce(target_day - (anchor at time zone c.timezone)::date,29)) offsets(day_offset)
    cross join lateral (select (anchor at time zone c.timezone)::date + offsets.day_offset as day) dates
    cross join lateral generate_series(
        (dates.day + s.start_time) at time zone c.timezone,
        ((dates.day + s.end_time) at time zone c.timezone) - make_interval(mins => s.slot_duration),
        make_interval(mins => s.slot_duration)
    ) starts(at)
    where offsets.day_offset between 0 and 29 and s.doctor_id = doctor and s.is_active and s.is_working and c.status = 'active' and starts.at >= anchor
      and exists (select 1 from public.doctor_profiles p join public.user_accounts u on u.id=p.account_id
          where p.id=doctor and u.role='doctor' and u.status='active' and not u.must_change_password)
      and (s.schedule_date = dates.day or (s.schedule_type = 'weekly' and s.day_of_week = extract(isodow from dates.day)
           and not exists (select 1 from public.doctor_schedules e where e.doctor_id = doctor and e.clinic_id = s.clinic_id and e.is_active
               and e.schedule_date = dates.day)))
      and exists (select 1 from public.clinic_services cs where cs.clinic_id = c.id
          and doctor_internal.eligible_service(doctor,c.id,cs.id)
          and (cardinality(s.clinic_service_ids) = 0 or cs.id = any(s.clinic_service_ids)))
      and exists (select 1 from jsonb_array_elements(coalesce(c.operating_hours->(extract(isodow from dates.day)::int::text),'[]')) h
          where starts.at >= ((dates.day + (h->>'start')::time) at time zone c.timezone)
          and starts.at + make_interval(mins => s.slot_duration) <= ((dates.day + (h->>'end')::time) at time zone c.timezone))
      and not exists (select 1 from public.doctor_leaves l where l.doctor_id = doctor and l.status = 'active'
          and dates.day between l.start_date and l.end_date)
      and not exists (select 1 from jsonb_array_elements(s.break_times) b
          where starts.at < ((dates.day + (b->>'end')::time) at time zone c.timezone)
          and starts.at + make_interval(mins => s.slot_duration) > ((dates.day + (b->>'start')::time) at time zone c.timezone))
$$;

create or replace function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz)
returns table(schedule_id uuid, clinic_id uuid, start_at timestamptz, end_at timestamptz)
language sql stable set search_path = '' as $$
    select * from doctor_internal.slot_candidates(doctor,anchor,null)
$$;

create or replace function doctor_internal.appointment_event(a public.appointments, previous public.appointments, kind text, note text default null)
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
    if kind in ('appointment_confirmed','appointment_cancelled') then
    perform doctor_internal.notify(recipient,'appointment:' || a.id || ':' || a.version,kind,
        'Appointment update','Your appointment has been updated.','appointment',a.id);
    end if;
    if kind in ('appointment_created','appointment_cancelled') then
    perform doctor_internal.notify(doctor_account,'appointment:' || a.id || ':' || a.version,kind,
        'Appointment update','An assigned appointment has been updated.','appointment',a.id);
    end if;
end
$$;

create function doctor_internal.is_directory_doctor(d public.doctor_profiles)
returns boolean language sql stable set search_path = '' as $$
    select d.is_public and exists (select 1 from public.user_accounts u where u.id = d.account_id
        and u.role = 'doctor' and u.status = 'active' and not u.must_change_password)
$$;

create or replace function doctor_internal.bookable_slot(slot public.appointment_slots, service uuid, allow_hold boolean default false)
returns boolean language sql stable set search_path = '' as $$
    select slot.start_at > statement_timestamp()
       and (slot.status = 'available' or (allow_hold and slot.status = 'held' and slot.hold_expires_at > statement_timestamp()))
       and exists (select 1 from public.doctor_profiles d
           where d.id = slot.doctor_id and doctor_internal.is_directory_doctor(d))
       and doctor_internal.eligible_service(slot.doctor_id,slot.clinic_id,service)
       and exists (select 1 from public.doctor_schedules s where s.id = slot.schedule_id
           and (cardinality(s.clinic_service_ids) = 0 or service = any(s.clinic_service_ids)))
       and exists (select 1 from doctor_internal.slot_candidates(slot.doctor_id,statement_timestamp(),(slot.start_at at time zone 'Asia/Colombo')::date) c
           where (c.schedule_id,c.start_at,c.end_at) = (slot.schedule_id,slot.start_at,slot.end_at))
$$;

create or replace function public.book_doctor_appointment(request_id uuid, slot uuid, clinic_service uuid, reason text)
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
    perform doctor_internal.expire_doctor_requests(s.doctor_id, null);
    select * into s from public.appointment_slots where id = slot;
    if s.start_at <= clock_timestamp() or not coalesce(doctor_internal.bookable_slot(s,clinic_service),false) then raise exception 'Slot unavailable' using errcode = '40001'; end if;
    insert into public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
        appointment_start,appointment_end,booking_reason,created_by)
    values(request_id,patient,s.doctor_id,s.clinic_id,clinic_service,s.id,s.start_at,s.end_at,reason,auth.uid()) returning * into a;
    update public.appointment_slots set status = 'booked',version = version + 1 where id = s.id;
    perform doctor_internal.appointment_event(a,null,'appointment_created');
    return a.id;
end
$$;

create or replace function doctor_internal.release_slot(slot uuid, required_status text) returns void
language sql volatile set search_path = '' as $$
    update public.appointment_slots s set status = case when s.start_at > clock_timestamp() and exists (
        select 1 from doctor_internal.slot_candidates(s.doctor_id,statement_timestamp(),(s.start_at at time zone 'Asia/Colombo')::date) c
        where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at)
    ) then 'available' else 'expired' end, hold_expires_at = null, version = s.version + 1
    where s.id = slot and s.status = required_status
$$;

create or replace function doctor_internal.close_reschedule(r public.appointment_reschedule_requests, outcome text, actor uuid)
returns void language plpgsql set search_path = '' as $$
declare a public.appointments; recipient uuid;
begin
    update public.appointment_reschedule_requests set status = outcome, responded_at = clock_timestamp(), responded_by = actor
    where id = r.id and status = 'pending';
    if not found then raise exception 'Request no longer pending' using errcode = '40001'; end if;
    if outcome <> 'accepted' then perform doctor_internal.release_slot(r.proposed_slot_id,'held'); end if;
    select * into a from public.appointments where id = r.appointment_id;
    select account_id into recipient from public.doctor_profiles where id = a.doctor_id;
    if outcome in ('accepted','rejected') then
        perform doctor_internal.notify(recipient,'reschedule:' || r.id || ':' || outcome,'reschedule_' || outcome,
            'Reschedule request updated','The Patient has responded.','appointment',a.id);
    end if;
    if actor is not null then perform doctor_internal.audit('reschedule_' || outcome,'appointment_reschedule',r.id); end if;
end
$$;

create function doctor_internal.expire_doctor_requests(doctor uuid, appointment uuid) returns integer
language plpgsql set search_path = '' as $$
declare r public.appointment_reschedule_requests; expired integer := 0;
begin
    perform doctor_internal.lock_doctor(doctor);
    for r in select req.* from public.appointment_reschedule_requests req
        join public.appointments ap on ap.id = req.appointment_id
        where ap.doctor_id = doctor and (appointment is null or ap.id = appointment)
          and req.status = 'pending' and req.expires_at <= clock_timestamp()
        order by req.expires_at,req.id limit 100 for update of req
    loop
        perform doctor_internal.close_reschedule(r,'expired',null);
        expired := expired + 1;
    end loop;
    return expired;
end
$$;

create or replace function public.change_doctor_appointment_status(appointment uuid, expected_version integer, next_status text, reason text default null)
returns integer language plpgsql security definer set search_path = '' as $$
declare old_a public.appointments; a public.appointments; r public.appointment_reschedule_requests;
begin
    select * into old_a from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(old_a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(old_a.doctor_id);
    select * into old_a from public.appointments where id = appointment for update;
    perform doctor_internal.expire_doctor_requests(old_a.doctor_id, appointment);
    if old_a.version is distinct from expected_version then raise exception 'Stale appointment' using errcode = '40001'; end if;
    if next_status is null or next_status not in ('confirmed','cancelled','no_show') or next_status = old_a.status
        or (next_status = 'cancelled' and nullif(btrim(reason),'') is null) then
        raise exception 'Invalid appointment action' using errcode = '22023';
    end if;
    if next_status = 'no_show' and (old_a.status <> 'confirmed'
        or clock_timestamp() < old_a.appointment_start + interval '15 minutes'
        or exists (select 1 from public.consultations c where c.appointment_id = appointment)) then
        raise exception 'No-show requires a confirmed appointment at least 15 minutes past its start' using errcode = '22023';
    end if;
    if next_status in ('cancelled','no_show') then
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

create or replace function doctor_internal.reschedule_hold() returns interval
language sql immutable set search_path = '' as $$ select interval '24 hours' $$;

create or replace function public.request_doctor_appointment_reschedule(appointment uuid, proposed_slot uuid, expected_version integer, reason text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare a public.appointments; s public.appointment_slots; recipient uuid; result uuid; deadline timestamptz; created timestamptz;
begin
    select * into a from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into a from public.appointments where id = appointment for update;
    perform doctor_internal.expire_doctor_requests(a.doctor_id, null);
    select * into s from public.appointment_slots where id = proposed_slot and doctor_id = a.doctor_id for update;
    select account_id into recipient from public.patient_profiles where id = a.patient_id;
    created := clock_timestamp();
    deadline := least(created + doctor_internal.reschedule_hold(), a.appointment_start, s.start_at);
    if doctor_internal.reschedule_hold() is null or deadline is null or deadline <= created or s.id is null or s.id = a.slot_id or recipient is null
        or a.version is distinct from expected_version or a.status not in ('pending','confirmed') or s.clinic_id is distinct from a.clinic_id
        or not coalesce(doctor_internal.bookable_slot(s,a.clinic_service_id),false)
        or nullif(btrim(reason),'') is null then raise exception 'Rescheduling unavailable' using errcode = '22023'; end if;
    insert into public.appointment_reschedule_requests(appointment_id,original_slot_id,proposed_slot_id,
        requested_by,reason,expected_version,expires_at,created_at)
    values(a.id,a.slot_id,s.id,auth.uid(),reason,a.version,deadline,created) returning id into result;
    update public.appointment_slots set status = 'held',hold_expires_at = deadline,version = version + 1 where id = s.id;
    perform doctor_internal.audit('reschedule_requested','appointment_reschedule',result);
    perform doctor_internal.notify(recipient,'reschedule:' || result,'reschedule_requested',
        'Appointment reschedule requested','Review the proposed appointment time.','appointment',a.id);
    return result;
end
$$;

create or replace function public.respond_to_doctor_appointment_reschedule(request uuid, accept boolean)
returns text language plpgsql security definer set search_path = '' as $$
declare r public.appointment_reschedule_requests; a public.appointments; previous public.appointments;
    s public.appointment_slots; checked_at timestamptz;
begin
    select * into r from public.appointment_reschedule_requests where id = request;
    select * into a from public.appointments where id = r.appointment_id;
    if not coalesce(doctor_internal.owns_patient(a.patient_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into a from public.appointments where id = r.appointment_id for update;
    select * into r from public.appointment_reschedule_requests where id = request for update;
    if r.status <> 'pending' or accept is null then raise exception 'Request unavailable' using errcode = '22023'; end if;
    select * into s from public.appointment_slots where id = r.proposed_slot_id for update;
    perform 1 from public.appointment_slots where id = a.slot_id for update;
    checked_at := clock_timestamp();
    if r.expires_at <= checked_at or a.appointment_start <= checked_at
        or s.start_at <= checked_at then
        perform doctor_internal.close_reschedule(r,'expired',null);
        return 'expired';
    end if;
    if not accept then
        perform doctor_internal.close_reschedule(r,'rejected',auth.uid());
        return 'rejected';
    end if;
    if a.version <> r.expected_version or a.status not in ('pending','confirmed') or a.slot_id <> r.original_slot_id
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

create or replace function public.start_doctor_consultation(appointment uuid, expected_version integer)
returns uuid language plpgsql security definer set search_path = '' as $$
declare previous public.appointments; a public.appointments; c public.consultations;
begin
    select * into previous from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(previous.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(previous.doctor_id);
    select * into previous from public.appointments where id = appointment for update;
    perform doctor_internal.expire_doctor_requests(previous.doctor_id, appointment);
    if previous.version is distinct from expected_version or previous.status <> 'confirmed'
        or previous.appointment_start > clock_timestamp()
        or exists (select 1 from public.consultations existing where existing.appointment_id = appointment)
        or exists (select 1 from public.appointment_reschedule_requests r where r.appointment_id = appointment and r.status = 'pending') then
        raise exception 'Appointment unavailable for consultation' using errcode = '40001';
    end if;
    insert into public.consultations(appointment_id,started_at)
    values(appointment,clock_timestamp()) returning * into c;
    update public.appointments set status = 'in_progress',version = version + 1 where id = appointment returning * into a;
    perform doctor_internal.appointment_event(a,previous,'consultation_started');
    perform doctor_internal.audit('consultation_started','consultation',c.id);
    return doctor_internal.new_consultation_version(c,a,null,null);
end
$$;

create or replace function public.publish_doctor_consultation_version(version_id uuid, expected_updated_at timestamptz)
returns void language plpgsql security definer set search_path = '' as $$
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
    update public.consultation_versions set status = 'published',published_at = publication_time where id = version_id;
    if v.version_number = 1 then
        update public.consultations set status = 'completed',completed_at = publication_time where id = c.id;
        update public.appointments set status = 'completed',completed_at = publication_time,version = version + 1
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

create or replace function doctor_internal.refresh_slots(doctor uuid, anchor timestamptz) returns integer
language plpgsql set search_path = '' as $$
declare inserted integer;
begin
    perform doctor_internal.lock_doctor(doctor);
    with candidates as materialized (select * from doctor_internal.slot_candidates(doctor,anchor))
    update public.appointment_slots s set status = 'expired', version = version + 1
    where s.doctor_id = doctor and s.status = 'available'
        and not exists (select 1 from candidates c
            where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at));
    insert into public.appointment_slots(doctor_id,clinic_id,schedule_id,start_at,end_at)
    select doctor,c.clinic_id,c.schedule_id,c.start_at,c.end_at from doctor_internal.slot_candidates(doctor,anchor) c
    where not exists (select 1 from public.appointment_slots s where s.doctor_id = doctor and s.status <> 'expired'
        and tstzrange(s.start_at,s.end_at,'[)') && tstzrange(c.start_at,c.end_at,'[)'))
    order by c.start_at,c.schedule_id
    on conflict do nothing;
    get diagnostics inserted = row_count;
    return inserted;
end
$$;

-- Dedicated scheduler entry points. Only the migration owner may invoke them.
create function doctor_internal.expire_due_doctor_requests() returns integer
language plpgsql security definer set search_path = '' as $$
declare d uuid; processed integer := 0;
begin
    for d in select distinct a.doctor_id from public.appointment_reschedule_requests r
        join public.appointments a on a.id=r.appointment_id
        where r.status='pending' and r.expires_at <= clock_timestamp()
        order by a.doctor_id limit 25
    loop
        processed := processed + doctor_internal.expire_doctor_requests(d,null);
    end loop;
    return processed;
end
$$;

create function doctor_internal.maintain_doctor_availability(after_doctor uuid default null, batch_size integer default 25)
returns table(last_doctor uuid, processed integer, expired_requests integer)
language plpgsql security definer set search_path = '' as $$
declare d uuid;
begin
    last_doctor := null;
    processed := 0;
    expired_requests := 0;
    for d in select p.id from public.doctor_profiles p
        where after_doctor is null or p.id > after_doctor
        order by p.id limit greatest(1,least(coalesce(batch_size,25),100))
    loop
        perform doctor_internal.lock_doctor(d);
        expired_requests := expired_requests + doctor_internal.expire_doctor_requests(d,null);
        perform doctor_internal.refresh_slots(d,clock_timestamp());
        processed := processed + 1;
        last_doctor := d;
    end loop;
    return next;
end
$$;

drop function public.list_doctor_booking_slots(uuid,timestamptz,integer);
create function public.list_doctor_booking_slots(clinic_service uuid, cursor_at timestamptz default null,
    cursor_slot uuid default null, page_size integer default 25)
returns table(slot_id uuid, doctor_code text, clinic_name text, service_name text, start_at timestamptz, end_at timestamptz)
language sql stable security definer set search_path = '' as $$
    select s.id,d.doctor_code,c.name,h.name,s.start_at,s.end_at
    from public.appointment_slots s join public.doctor_profiles d on d.id = s.doctor_id
    join public.clinics c on c.id = s.clinic_id
    join public.clinic_services cs on cs.id = clinic_service and cs.clinic_id = c.id
    join public.healthcare_services h on h.id = cs.service_id
    where doctor_internal.role() = 'patient' and s.status = 'available'
        and ((cursor_at is null and cursor_slot is null) or (s.start_at,s.id) > (cursor_at,cursor_slot))
        and doctor_internal.bookable_slot(s,clinic_service)
    order by s.start_at,s.id limit greatest(0,least(coalesce(page_size,25),100))
$$;

drop function public.list_patient_consultations();
create function public.list_patient_consultations()
returns table(consultation_id uuid, consultation_code text, appointment_id uuid, completed_at timestamptz, published_at timestamptz)
language sql stable security definer set search_path = '' as $$
    select c.id,c.consultation_code,a.id,c.completed_at,v.published_at
    from public.consultations c join public.appointments a on a.id = c.appointment_id
    join lateral (select cv.published_at from public.consultation_versions cv
        where cv.consultation_id = c.id and cv.status = 'published' order by cv.version_number desc limit 1) v on true
    where c.status = 'completed' and doctor_internal.owns_patient(a.patient_id)
    order by c.completed_at desc,c.id
$$;

create function public.list_doctor_care_history(appointment uuid)
returns table(consultation_code text, published_at timestamptz, patient_summary text, medical_advice text, prescriptions jsonb)
language sql stable security definer set search_path = '' as $$
    select c.consultation_code,v.published_at,v.patient_summary,v.medical_advice,coalesce((
        select jsonb_agg(jsonb_build_object('medicine_name',p.medicine_name,'dosage',p.dosage,
            'frequency',p.frequency,'duration',p.duration,'instructions',p.instructions) order by p.display_order)
        from public.prescription_items p where p.consultation_version_id = v.id
    ),'[]'::jsonb)
    from public.appointments care
    join public.appointments historical on historical.patient_id = care.patient_id
    join public.consultations c on c.appointment_id = historical.id and c.status = 'completed'
    join lateral (select cv.* from public.consultation_versions cv where cv.consultation_id = c.id
        and cv.status = 'published' order by cv.version_number desc limit 1) v on true
    where care.id = appointment and doctor_internal.owns_doctor(care.doctor_id)
        and (historical.doctor_id = care.doctor_id or care.status in ('confirmed','in_progress'))
    order by v.published_at desc,c.id
$$;

revoke select on public.profile_correction_requests,public.appointment_reschedule_requests from authenticated;
grant select (id,doctor_id,field_name,current_value,proposed_value,reason,supporting_documents,status,
    expected_version,reviewed_at,created_at,updated_at) on public.profile_correction_requests to authenticated;
grant select (id,appointment_id,original_slot_id,proposed_slot_id,reason,status,expected_version,expires_at,responded_at,created_at)
    on public.appointment_reschedule_requests to authenticated;


alter table public.doctor_profiles drop constraint doctor_profiles_check;
alter table public.doctor_profiles add constraint doctor_profile_picture_key_shape check (
    profile_picture_path ~ '^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'
    or profile_picture_path ~ ('^' || account_id::text || '/[0-9a-f-]{36}$'));
create unique index doctor_active_picture_key on public.doctor_profiles(profile_picture_path)
    where profile_picture_path is not null;

drop function public.list_public_doctors(text,integer);
create function public.list_public_doctors(after_code text default '', page_size integer default 25)
returns table(doctor_code text, full_name text, picture_id uuid, designation text, specialisations text[],
    qualifications jsonb, languages text[], biography text, assignments jsonb)
language sql stable security definer set search_path = '' as $$
    select d.doctor_code,d.full_name,
        case when d.profile_picture_path ~ '^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'
            then d.profile_picture_path::uuid end,
        d.designation,d.specialisations,d.qualifications,d.languages,d.biography,
        coalesce((select jsonb_agg(jsonb_build_object('clinic_code',c.clinic_code,'clinic',c.name,
                'service_code',h.service_code,'service',h.name) order by c.name,h.name,c.id,h.id)
            from public.doctor_clinic_assignments a
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.clinics c on c.id = cs.clinic_id
            join public.healthcare_services h on h.id = cs.service_id
            where a.doctor_id = d.id and a.status = 'active' and cs.status = 'active'
                and c.status = 'active' and h.status = 'active'),'[]'::jsonb)
    from public.doctor_profiles d where doctor_internal.role() = 'patient'
        and doctor_internal.is_directory_doctor(d) and d.doctor_code > after_code
    order by d.doctor_code limit greatest(0,least(coalesce(page_size,25),100))
$$;

-- The directory issues an opaque identifier; the trusted download path must
-- recheck this eligibility before signing. Patient bucket SELECT stays closed.
create function public.can_read_public_doctor_picture(picture_id uuid) returns boolean
language sql stable security definer set search_path = '' as $$
    select coalesce(doctor_internal.role() = 'patient',false) and exists (
        select 1 from public.doctor_profiles d where d.profile_picture_path = picture_id::text
            and doctor_internal.is_directory_doctor(d))
$$;

create or replace function doctor_internal.can_read_doctor_object(bucket text, object_key text)
returns boolean language sql stable security definer set search_path = '' as $$
    select case
      when bucket = 'doctor-profile-pictures' then exists (
          select 1 from public.doctor_profiles d
          where d.profile_picture_path = object_key and doctor_internal.owns_doctor(d.id)
      )
      when bucket = 'profile-correction-documents' then exists (
          select 1 from public.profile_correction_requests r
          join public.doctor_profiles d on d.id = r.doctor_id
          cross join lateral jsonb_array_elements(r.supporting_documents) doc
          where doc->>'path' = object_key and split_part(object_key,'/',1) = d.account_id::text
            and (doctor_internal.owns_doctor(r.doctor_id) or doctor_internal.role() = 'admin')
      )
      else false end
$$;

update storage.buckets set file_size_limit = 5242880,
    allowed_mime_types = array['image/jpeg','image/png','image/webp']
where id = 'doctor-profile-pictures';
update storage.buckets set file_size_limit = 10485760,
    allowed_mime_types = array['application/pdf','image/jpeg','image/png']
where id = 'profile-correction-documents';

create function doctor_internal.approved_evidence(items jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
begin
    if not doctor_internal.documents(items) then return false; end if;
    return jsonb_array_length(items) <= 3 and not exists (
        select 1 from jsonb_array_elements(items) e
        where e->>'mime_type' not in ('application/pdf','image/jpeg','image/png')
           or (e->>'size_bytes')::bigint > 10485760);
end
$$;
alter table public.profile_correction_requests add constraint approved_correction_evidence
    check (doctor_internal.approved_evidence(supporting_documents));

-- Only a future trusted backend may call these routines after validating bytes.
-- Compare Supabase's persisted owner_id and metadata as independent checks.
create function doctor_internal.verified_object(bucket text, object_key text, owner uuid, mime text, bytes bigint)
returns boolean language sql stable set search_path = '' as $$
    select exists (select 1 from storage.objects o where o.bucket_id = bucket and o.name = object_key
        and to_jsonb(o)->>'owner_id' = owner::text
        and to_jsonb(o)->'metadata'->>'mimetype' = mime
        and to_jsonb(o)->'metadata'->>'size' = bytes::text)
$$;

create function doctor_internal.replace_validated_doctor_picture(expected_version integer, object_id uuid,
    mime text default null, bytes bigint default null) returns text
language plpgsql security definer set search_path = '' as $$
declare p public.doctor_profiles;
begin
    if doctor_internal.role() is distinct from 'doctor' then raise exception 'Access denied' using errcode = '42501'; end if;
    select * into p from public.doctor_profiles where account_id = auth.uid() for update;
    if p.id is null or p.version is distinct from expected_version then raise exception 'Stale profile' using errcode = '40001'; end if;
    if object_id is not null and (mime is null or mime not in ('image/jpeg','image/png','image/webp')
        or bytes is null or bytes not between 1 and 5242880
        or not doctor_internal.verified_object('doctor-profile-pictures',object_id::text,p.account_id,mime,bytes)) then
        raise exception 'Invalid or unowned picture' using errcode = '22023';
    end if;
    if p.profile_picture_path is not distinct from object_id::text then return null; end if;
    update public.doctor_profiles set profile_picture_path = object_id::text,version = version+1 where id = p.id;
    perform doctor_internal.audit('picture_changed','doctor_profile',p.id,array['profile_picture_path']);
    return p.profile_picture_path;
end
$$;

create function doctor_internal.attach_validated_correction_evidence(request uuid, items jsonb) returns void
language plpgsql security definer set search_path = '' as $$
declare r public.profile_correction_requests;
begin
    perform doctor_internal.lock_doctor((select id from public.doctor_profiles where account_id = auth.uid()));
    select * into r from public.profile_correction_requests where id = request for update;
    if r.id is null or not coalesce(doctor_internal.owns_doctor(r.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    if r.status <> 'pending' or not doctor_internal.approved_evidence(items) or exists (
        select 1 from jsonb_array_elements(items) e where split_part(e->>'path','/',1) <> auth.uid()::text
        or not doctor_internal.verified_object('profile-correction-documents',e->>'path',auth.uid(),
              e->>'mime_type',(e->>'size_bytes')::bigint)
        or exists (select 1 from public.profile_correction_requests other,
              lateral jsonb_array_elements(other.supporting_documents) doc
              where other.id <> request and doc->>'path' = e->>'path')
    ) then raise exception 'Invalid evidence' using errcode = '22023'; end if;
    update public.profile_correction_requests set supporting_documents = items where id = r.id;
    perform doctor_internal.audit('correction_evidence_attached','profile_correction',r.id,array['supporting_documents']);
end
$$;

revoke all on function doctor_internal.slot_candidates(uuid,timestamptz,date),
    doctor_internal.expire_due_doctor_requests(),
    doctor_internal.expire_doctor_requests(uuid,uuid),doctor_internal.maintain_doctor_availability(uuid,integer),
    doctor_internal.is_directory_doctor(public.doctor_profiles),doctor_internal.approved_evidence(jsonb),
    doctor_internal.verified_object(text,text,uuid,text,bigint),
    doctor_internal.replace_validated_doctor_picture(integer,uuid,text,bigint),
    doctor_internal.attach_validated_correction_evidence(uuid,jsonb) from public, anon, authenticated, service_role;
revoke all on function public.list_doctor_booking_slots(uuid,timestamptz,uuid,integer),
    public.list_patient_consultations(),public.list_doctor_care_history(uuid),
    public.list_public_doctors(text,integer),public.can_read_public_doctor_picture(uuid)
    from public, anon, authenticated, service_role;
grant execute on function public.list_doctor_booking_slots(uuid,timestamptz,uuid,integer),
    public.list_patient_consultations(),public.list_doctor_care_history(uuid),
    public.list_public_doctors(text,integer),public.can_read_public_doctor_picture(uuid) to authenticated;

revoke execute on function public.update_doctor_profile(integer,jsonb), public.submit_doctor_profile_correction(text,jsonb,text,integer),
    public.review_doctor_profile_correction(uuid,boolean,text), public.set_doctor_public_visibility(uuid,integer,boolean),
    public.mark_doctor_module_notification_read(uuid), public.refresh_doctor_slots(),
    public.save_doctor_schedule(uuid,integer,uuid,text,smallint,date,time,time,integer,jsonb,boolean,boolean,uuid[]),
    public.set_doctor_leave(uuid,date,date,text,boolean), public.set_doctor_slot_block(uuid,integer,text),
    public.book_doctor_appointment(uuid,uuid,uuid,text), public.change_doctor_appointment_status(uuid,integer,text,text),
    public.request_doctor_appointment_reschedule(uuid,uuid,integer,text), public.respond_to_doctor_appointment_reschedule(uuid,boolean),
    public.start_doctor_consultation(uuid,integer),
    public.save_doctor_consultation_draft(uuid,timestamptz,text,text,text,text,text,date,jsonb),
    public.publish_doctor_consultation_version(uuid,timestamptz), public.amend_doctor_consultation(uuid,integer,text),
    public.get_patient_consultation_summary(uuid), public.list_eligible_clinic_services(),
    public.get_doctor_appointment_patient(uuid), public.set_doctor_clinic_assignment(uuid,uuid,boolean)
    from public, anon, authenticated, service_role;
grant execute on function public.update_doctor_profile(integer,jsonb), public.submit_doctor_profile_correction(text,jsonb,text,integer),
    public.review_doctor_profile_correction(uuid,boolean,text), public.set_doctor_public_visibility(uuid,integer,boolean),
    public.mark_doctor_module_notification_read(uuid), public.refresh_doctor_slots(),
    public.save_doctor_schedule(uuid,integer,uuid,text,smallint,date,time,time,integer,jsonb,boolean,boolean,uuid[]),
    public.set_doctor_leave(uuid,date,date,text,boolean), public.set_doctor_slot_block(uuid,integer,text),
    public.book_doctor_appointment(uuid,uuid,uuid,text), public.change_doctor_appointment_status(uuid,integer,text,text),
    public.request_doctor_appointment_reschedule(uuid,uuid,integer,text), public.respond_to_doctor_appointment_reschedule(uuid,boolean),
    public.start_doctor_consultation(uuid,integer),
    public.save_doctor_consultation_draft(uuid,timestamptz,text,text,text,text,text,date,jsonb),
    public.publish_doctor_consultation_version(uuid,timestamptz), public.amend_doctor_consultation(uuid,integer,text),
    public.get_patient_consultation_summary(uuid), public.list_eligible_clinic_services(),
    public.get_doctor_appointment_patient(uuid), public.set_doctor_clinic_assignment(uuid,uuid,boolean) to authenticated;
revoke execute on function public.release_expired_doctor_reschedules() from public, anon, authenticated, service_role;
revoke usage on schema doctor_internal from anon, service_role;

commit;
