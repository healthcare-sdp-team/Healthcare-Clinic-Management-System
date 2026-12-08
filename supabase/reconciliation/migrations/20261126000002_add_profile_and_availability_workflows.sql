begin;

create function doctor_internal.audit(action_name text, entity text, target uuid, fields text[] default '{}')
returns void language sql set search_path = '' as $$
    insert into public.audit_logs(actor_id, action, entity_type, entity_id, changed_fields)
    values (auth.uid(), action_name, entity, target, fields)
$$;

create function doctor_internal.notify(recipient uuid, event text, kind text, heading text, body text, entity text, target uuid)
returns void language sql set search_path = '' as $$
    insert into public.notifications(recipient_id,event_key,type,title,message,reference_type,reference_id)
    select recipient,event,kind,heading,body,entity,target where recipient is not null
    on conflict (recipient_id,event_key) do nothing
$$;

create function public.mark_doctor_module_notification_read(notification uuid)
returns void language plpgsql security definer set search_path = '' as $$
begin
    if not public.has_application_access() then raise exception 'Access denied' using errcode = '42501'; end if;
    update public.notifications set is_read = true, read_at = now()
    where id = notification and recipient_id = auth.uid() and not is_read;
end
$$;

create function public.update_doctor_profile(expected_version integer, changes jsonb)
returns integer language plpgsql security definer set search_path = '' as $$
declare profile public.doctor_profiles; fields text[];
begin
    if doctor_internal.role() is distinct from 'doctor' then raise exception 'Access denied' using errcode = '42501'; end if;
    if jsonb_typeof(changes) is distinct from 'object' or changes = '{}' then
        raise exception 'Invalid profile update' using errcode = '22023';
    end if;
    if exists (select 1 from jsonb_each(changes) x where x.key not in ('contact_number','biography')
        or jsonb_typeof(x.value) not in ('string','null')) then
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
        version = version + 1 where id = profile.id;
    perform doctor_internal.audit('profile_updated','doctor_profile',profile.id,fields);
    return profile.version + 1;
end
$$;

-- Replace this allowlist in a reviewed migration when correction eligibility is approved.
create function doctor_internal.correction_enabled(field text) returns boolean
language sql immutable set search_path = '' as $$ select false $$;

create function doctor_internal.correction_value(field text, value jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
begin
    if field in ('full_name','registration_number','designation') then
        return jsonb_typeof(value) = 'string' and btrim(value #>> '{}') <> '';
    elsif field = 'qualifications' then
        return doctor_internal.qualifications(value);
    elsif field = 'specialisations' and jsonb_typeof(value) = 'array' then
        return not exists (select 1 from jsonb_array_elements(value) e where jsonb_typeof(e) <> 'string')
            and doctor_internal.text_list(array(select jsonb_array_elements_text(value)));
    end if;
    return false;
end
$$;

alter table public.profile_correction_requests add constraint correction_value_shape
    check (doctor_internal.correction_value(field_name, proposed_value));

create function public.submit_doctor_profile_correction(field text, proposed jsonb, justification text, expected_version integer)
returns uuid language plpgsql security definer set search_path = '' as $$
declare p public.doctor_profiles; result uuid;
begin
    if doctor_internal.role() is distinct from 'doctor' then raise exception 'Access denied' using errcode = '42501'; end if;
    if not doctor_internal.correction_enabled(field) or not coalesce(doctor_internal.correction_value(field,proposed),false)
        or nullif(btrim(justification),'') is null then raise exception 'Correction unavailable or invalid' using errcode = '22023'; end if;
    select * into p from public.doctor_profiles where account_id = auth.uid() for update;
    if p.id is null or p.version is distinct from expected_version then raise exception 'Stale profile' using errcode = '40001'; end if;
    if to_jsonb(p)->field is not distinct from proposed then raise exception 'Value has not changed' using errcode = '22023'; end if;
    insert into public.profile_correction_requests(doctor_id,field_name,current_value,proposed_value,reason,expected_version)
    values(p.id,field,to_jsonb(p)->field,proposed,justification,p.version) returning id into result;
    perform doctor_internal.audit('correction_submitted','profile_correction',result);
    return result;
end
$$;

create function public.review_doctor_profile_correction(request uuid, approve boolean, notes text)
returns text language plpgsql security definer set search_path = '' as $$
declare r public.profile_correction_requests; p public.doctor_profiles; outcome text;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    select * into r from public.profile_correction_requests where id = request for update;
    if r.status is distinct from 'pending' or approve is null then raise exception 'Invalid correction decision' using errcode = '22023'; end if;
    select * into p from public.doctor_profiles where id = r.doctor_id for update;
    if approve and (not doctor_internal.correction_enabled(r.field_name) or p.version <> r.expected_version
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

create function public.set_doctor_public_visibility(doctor uuid, expected_version integer, visible boolean)
returns integer language plpgsql security definer set search_path = '' as $$
declare new_version integer;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    update public.doctor_profiles set is_public = visible, version = version + 1
    where id = doctor and version = expected_version returning version into new_version;
    if not found then raise exception 'Stale profile' using errcode = '40001'; end if;
    perform doctor_internal.audit('visibility_changed','doctor_profile',doctor,array['is_public']);
    return new_version;
end
$$;

-- Patient-facing minimum projection. Extend only after agreement on public fields.
create function public.list_public_doctors(after_code text default '', page_size integer default 25)
returns table(doctor_code text, full_name text)
language sql stable security definer set search_path = '' as $$
    select d.doctor_code,d.full_name from public.doctor_profiles d
    join public.user_accounts u on u.id = d.account_id
    where doctor_internal.role() = 'patient' and d.is_public
      and u.role = 'doctor' and u.status = 'active' and not u.must_change_password
      and d.doctor_code > after_code order by d.doctor_code
    limit greatest(0,least(page_size,100))
$$;

create function doctor_internal.lock_doctor(target uuid) returns void
language sql set search_path = '' as $$
    select pg_advisory_xact_lock(hashtextextended(target::text,761136))
$$;

create function doctor_internal.eligible_service(doctor uuid, clinic uuid, service uuid)
returns boolean language sql stable set search_path = '' as $$
    select exists (
        select 1 from public.doctor_clinic_assignments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        join public.clinics c on c.id = cs.clinic_id
        join public.healthcare_services s on s.id = cs.service_id
        where a.doctor_id = doctor and cs.clinic_id = clinic and cs.id = service
          and a.status = 'active' and cs.status = 'active' and c.status = 'active' and s.status = 'active'
    )
$$;

create function doctor_internal.validate_schedule() returns trigger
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
        select 1 from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
        where s.doctor_id = new.doctor_id and s.id <> new.id and s.is_active
        and s.schedule_type = new.schedule_type
        and case when new.schedule_type = 'weekly' then s.day_of_week = new.day_of_week else s.schedule_date = new.schedule_date end
        and (not s.is_working or not new.is_working or c.timezone <> clinic.timezone
            or (s.start_time < new.end_time and new.start_time < s.end_time))
    ) then raise exception 'Conflicting schedule or cross-timezone schedule requires review' using errcode = '23514'; end if;
    return new;
end
$$;
create trigger schedule_validate before insert or update on public.doctor_schedules
for each row execute function doctor_internal.validate_schedule();

create function doctor_internal.validate_leave() returns trigger
language plpgsql set search_path = '' as $$
begin
    perform doctor_internal.lock_doctor(new.doctor_id);
    if new.status = 'active' and exists (
        select 1 from public.appointment_slots s join public.clinics c on c.id = s.clinic_id
        where s.doctor_id = new.doctor_id and s.status in ('booked','held')
          and ((s.status = 'held' and s.hold_expires_at > now()) or exists (
            select 1 from public.appointments a where a.slot_id = s.id and a.status in ('pending','confirmed','in_progress')
          ))
          and (s.start_at at time zone c.timezone)::date between new.start_date and new.end_date
    ) then raise exception 'Leave conflicts with an unresolved appointment or hold' using errcode = '23514'; end if;
    return new;
end
$$;
create trigger leave_validate before insert or update on public.doctor_leaves
for each row execute function doctor_internal.validate_leave();

create function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz)
returns table(schedule_id uuid, clinic_id uuid, start_at timestamptz, end_at timestamptz)
language sql stable set search_path = '' as $$
    select s.id,c.id, starts.at, starts.at + make_interval(mins => s.slot_duration)
    from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
    cross join lateral generate_series(0,29) offsets(day_offset)
    cross join lateral (select (anchor at time zone c.timezone)::date + offsets.day_offset as day) dates
    cross join lateral generate_series(
        (dates.day + s.start_time) at time zone c.timezone,
        ((dates.day + s.end_time) at time zone c.timezone) - make_interval(mins => s.slot_duration),
        make_interval(mins => s.slot_duration)
    ) starts(at)
    where s.doctor_id = doctor and s.is_active and s.is_working and c.status = 'active' and starts.at >= anchor
      and (s.schedule_date = dates.day or (s.schedule_type = 'weekly' and s.day_of_week = extract(isodow from dates.day)
           and not exists (select 1 from public.doctor_schedules e where e.doctor_id = doctor and e.is_active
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

create function doctor_internal.refresh_slots(doctor uuid, anchor timestamptz) returns integer
language plpgsql set search_path = '' as $$
declare inserted integer;
begin
    perform doctor_internal.lock_doctor(doctor);
    update public.appointment_slots s set status = 'expired', version = version + 1
    where s.doctor_id = doctor and s.status = 'available'
        and not exists (select 1 from doctor_internal.slot_candidates(doctor,anchor) c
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

create function public.refresh_doctor_slots() returns integer
language plpgsql security definer set search_path = '' as $$
declare doctor uuid;
begin
    select id into doctor from public.doctor_profiles where account_id = auth.uid();
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    return doctor_internal.refresh_slots(doctor, now());
end
$$;

create function public.save_doctor_schedule(schedule uuid, expected_version integer, clinic uuid, kind text,
    weekday smallint, on_date date, starts time, ends time, duration integer, breaks jsonb,
    working boolean, enabled boolean, services uuid[]) returns uuid
language plpgsql security definer set search_path = '' as $$
declare doctor uuid; result uuid;
begin
    select id into doctor from public.doctor_profiles where account_id = auth.uid();
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    if schedule is null then
        insert into public.doctor_schedules(doctor_id,clinic_id,schedule_type,day_of_week,schedule_date,
            start_time,end_time,slot_duration,break_times,is_working,is_active,clinic_service_ids)
        values(doctor,clinic,kind,weekday,on_date,starts,ends,duration,breaks,working,enabled,services)
        returning id into result;
    else
        update public.doctor_schedules set schedule_type = kind, day_of_week = weekday, schedule_date = on_date,
            start_time = starts, end_time = ends, slot_duration = duration, break_times = breaks,
            is_working = working, is_active = enabled, clinic_service_ids = services, version = version + 1
        where id = schedule and doctor_id = doctor and clinic_id = clinic and version = expected_version returning id into result;
        if not found then raise exception 'Schedule unavailable or stale' using errcode = '40001'; end if;
    end if;
    perform doctor_internal.refresh_slots(doctor,now());
    perform doctor_internal.audit('schedule_saved','doctor_schedule',result);
    return result;
end
$$;

create function public.set_doctor_leave(leave_id uuid, starts date, ends date, justification text, cancel boolean)
returns uuid language plpgsql security definer set search_path = '' as $$
declare doctor uuid; result uuid;
begin
    select id into doctor from public.doctor_profiles where account_id = auth.uid();
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    if leave_id is null and cancel is false then
        if starts < (now() at time zone 'Asia/Colombo')::date then raise exception 'Past leave is unavailable' using errcode = '22023'; end if;
        insert into public.doctor_leaves(doctor_id,start_date,end_date,reason)
        values(doctor,starts,ends,justification) returning id into result;
    elsif cancel is true then
        update public.doctor_leaves set status = 'cancelled'
        where id = leave_id and doctor_id = doctor and status = 'active' returning id into result;
    end if;
    if result is null then raise exception 'Leave action unavailable' using errcode = '22023'; end if;
    perform doctor_internal.refresh_slots(doctor,now());
    perform doctor_internal.audit('leave_changed','doctor_leave',result);
    return result;
end
$$;

create function public.set_doctor_slot_block(slot uuid, expected_version integer, reason text)
returns integer language plpgsql security definer set search_path = '' as $$
declare s public.appointment_slots;
begin
    select * into s from public.appointment_slots where id = slot;
    if not coalesce(doctor_internal.owns_doctor(s.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(s.doctor_id);
    select * into s from public.appointment_slots where id = slot for update;
    if s.version is distinct from expected_version or s.start_at <= now()
        or (reason is null and s.status <> 'blocked') or (reason is not null and s.status <> 'available') then
        raise exception 'Slot unavailable or stale' using errcode = '40001';
    end if;
    update public.appointment_slots set status = case when reason is not null then 'blocked'
        when exists (select 1 from doctor_internal.slot_candidates(s.doctor_id, now()) c
            where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at)) then 'available'
        else 'expired' end, blocked_reason = reason, version = version + 1 where id = slot;
    perform doctor_internal.audit('slot_block_changed','appointment_slot',slot,array['status']);
    return s.version + 1;
end
$$;

revoke execute on all functions in schema doctor_internal from public;
do $$
declare routine regprocedure;
begin
    for routine in select p.oid::regprocedure from pg_proc p join pg_namespace n on n.oid = p.pronamespace
        where n.nspname = 'public' and p.proname in ('mark_doctor_module_notification_read','update_doctor_profile',
        'submit_doctor_profile_correction','review_doctor_profile_correction','set_doctor_public_visibility','list_public_doctors',
        'refresh_doctor_slots','save_doctor_schedule','set_doctor_leave','set_doctor_slot_block')
    loop
        execute format('revoke execute on function %s from public, anon, authenticated, service_role',routine);
        execute format('grant execute on function %s to authenticated',routine);
    end loop;
end
$$;
commit;
