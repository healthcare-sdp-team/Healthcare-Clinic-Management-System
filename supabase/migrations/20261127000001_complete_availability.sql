begin;
set local search_path = public, extensions, pg_catalog;

alter table public.doctor_leaves
    add column clinic_id uuid references public.clinics(id),
    add column leave_type text,
    add column reviewed_by uuid references public.user_accounts(id),
    add column reviewed_at timestamptz,
    add column rejection_reason text,
    alter column status set default 'pending',
    drop constraint doctor_leaves_status_check,
    add constraint doctor_leaves_status_check check (status in ('active','cancelled','pending','approved','rejected','withdrawn')),
    add constraint clinic_leave_details check (status in ('active','cancelled') or
        (clinic_id is not null and nullif(btrim(leave_type),'') is not null and nullif(btrim(reason),'') is not null)),
    add constraint clinic_leave_review check (
        (status in ('approved','rejected')) = (reviewed_by is not null and reviewed_at is not null)
        and (status = 'rejected') = (nullif(btrim(rejection_reason),'') is not null)),
    add constraint clinic_leave_no_overlap exclude using gist
        (doctor_id with =, clinic_id with =, daterange(start_date,end_date,'[]') with &&)
        where (status in ('pending','approved'));

alter policy schedule_read on public.doctor_schedules using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');
alter policy leave_read on public.doctor_leaves using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');
alter policy own_slot_read on public.appointment_slots using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');

-- Retain legacy leave records and their doctor-wide meaning.
create or replace function doctor_internal.validate_leave() returns trigger
language plpgsql set search_path = '' as $$
declare conflict text;
begin
    perform doctor_internal.lock_doctor(new.doctor_id);
    if new.status in ('active','pending','approved') then
        select format('%s at %s (%s)',c.name,
            to_char(s.start_at at time zone c.timezone,'YYYY-MM-DD HH24:MI'),
            coalesce(a.appointment_code,'rescheduling hold')) into conflict
        from public.appointment_slots s join public.clinics c on c.id = s.clinic_id
        left join public.appointments a on a.slot_id = s.id and a.status in ('pending','confirmed','in_progress')
        where s.doctor_id = new.doctor_id and (new.clinic_id is null or s.clinic_id = new.clinic_id)
          and (a.id is not null or (s.status = 'held' and s.hold_expires_at > clock_timestamp()))
          and (s.start_at at time zone c.timezone)::date between new.start_date and new.end_date
        order by s.start_at limit 1;
        if conflict is not null then
            raise exception 'Resolve the appointment or hold at % before continuing', conflict using errcode = '23514';
        end if;
        if exists (select 1 from public.doctor_leaves l where l.id <> new.id and l.doctor_id = new.doctor_id
            and l.status in ('active','pending','approved') and (l.clinic_id is null or new.clinic_id is null or l.clinic_id = new.clinic_id)
            and daterange(l.start_date,l.end_date,'[]') && daterange(new.start_date,new.end_date,'[]')) then
            raise exception 'An active leave request already overlaps these dates' using errcode = '23514';
        end if;
    end if;
    return new;
end
$$;

revoke execute on function public.set_doctor_leave(uuid,date,date,text,boolean) from authenticated;

create function public.request_clinic_leave(clinic uuid, starts date, ends date, kind text, justification text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare d uuid; tz text; result uuid;
begin
    select id into d from public.doctor_profiles where account_id = auth.uid();
    if not coalesce(doctor_internal.owns_doctor(d),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(d);
    select c.timezone into tz from public.clinics c where c.id = clinic and exists (
        select 1 from public.clinic_services cs where cs.clinic_id = c.id and doctor_internal.eligible_service(d,c.id,cs.id));
    if tz is null then raise exception 'Active clinic assignment required' using errcode = '23514'; end if;
    if starts is null or ends is null or starts < (clock_timestamp() at time zone tz)::date or ends < starts then
        raise exception 'Select a valid leave date range beginning today or later' using errcode = '23514';
    end if;
    perform doctor_internal.expire_doctor_requests(d,null);
    insert into public.doctor_leaves(doctor_id,clinic_id,start_date,end_date,leave_type,reason)
    values(d,clinic,starts,ends,btrim(kind),btrim(justification)) returning id into result;
    perform doctor_internal.refresh_slots(d,clock_timestamp());
    perform doctor_internal.audit('leave_requested','doctor_leave',result);
    return result;
end
$$;

create function public.decide_clinic_leave(request uuid, decision text, notes text default null)
returns void language plpgsql security definer set search_path = '' as $$
declare l public.doctor_leaves; recipient uuid; actor_role text := doctor_internal.role();
begin
    select * into l from public.doctor_leaves where id = request;
    if (decision = 'withdrawn' and coalesce(doctor_internal.owns_doctor(l.doctor_id),false))
        or (decision in ('approved','rejected') and actor_role = 'admin') then
        perform doctor_internal.lock_doctor(l.doctor_id);
    else
        raise exception 'Access denied' using errcode = '42501';
    end if;
    perform doctor_internal.expire_doctor_requests(l.doctor_id,null);
    if decision = 'rejected' and nullif(btrim(notes),'') is null then
        raise exception 'A rejection reason is required' using errcode = '23514';
    end if;
    update public.doctor_leaves set status = decision,
        reviewed_by = case when decision <> 'withdrawn' then auth.uid() end,
        reviewed_at = case when decision <> 'withdrawn' then clock_timestamp() end,
        rejection_reason = case when decision = 'rejected' then btrim(notes) end
    where id = request and status = 'pending';
    if not found then raise exception 'The leave request is no longer pending' using errcode = '40001'; end if;
    perform doctor_internal.refresh_slots(l.doctor_id,clock_timestamp());
    if decision <> 'withdrawn' then
        select account_id into recipient from public.doctor_profiles where id = l.doctor_id;
        perform doctor_internal.notify(recipient,'leave:' || request || ':' || decision,'leave_' || decision,
            'Leave request ' || decision,coalesce(nullif(btrim(notes),''),'Your clinic leave request has been ' || decision || '.'),
            'doctor_leave',request);
    end if;
    perform doctor_internal.audit('leave_' || decision,'doctor_leave',request,array['status']);
end
$$;

create or replace function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz, target_day date)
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
      and not exists (select 1 from public.doctor_leaves l where l.doctor_id = doctor and l.status in ('active','pending','approved') and (l.clinic_id is null or l.clinic_id = c.id)
          and dates.day between l.start_date and l.end_date)
      and not exists (select 1 from jsonb_array_elements(s.break_times) b
          where starts.at < ((dates.day + (b->>'end')::time) at time zone c.timezone)
          and starts.at + make_interval(mins => s.slot_duration) > ((dates.day + (b->>'start')::time) at time zone c.timezone))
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
       and exists (select 1 from doctor_internal.slot_candidates(slot.doctor_id,statement_timestamp(),(slot.start_at at time zone (select c.timezone from public.clinics c where c.id = slot.clinic_id))::date) c
           where (c.schedule_id,c.start_at,c.end_at) = (slot.schedule_id,slot.start_at,slot.end_at))
$$;

create or replace function doctor_internal.release_slot(slot uuid, required_status text) returns void
language sql volatile set search_path = '' as $$
    update public.appointment_slots s set status = case when s.start_at > clock_timestamp() and exists (
        select 1 from doctor_internal.slot_candidates(s.doctor_id,statement_timestamp(),(s.start_at at time zone (select c.timezone from public.clinics c where c.id = s.clinic_id))::date) c
        where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at)
    ) then 'available' else 'expired' end, hold_expires_at = null, version = s.version + 1
    where s.id = slot and s.status = required_status
$$;

create function doctor_internal.protect_scheduled_appointments(d uuid, clinic uuid) returns void
language plpgsql set search_path = '' as $$
declare conflict text;
begin
    select format('%s at %s (%s)',cl.name,to_char(s.start_at at time zone cl.timezone,'YYYY-MM-DD HH24:MI'),
        coalesce(a.appointment_code,'rescheduling hold')) into conflict
    from public.appointment_slots s join public.clinics cl on cl.id = s.clinic_id
    left join public.appointment_reschedule_requests rr on rr.proposed_slot_id = s.id and rr.status = 'pending'
    left join public.appointments a on (a.slot_id = s.id or a.id = rr.appointment_id)
        and a.status in ('pending','confirmed','in_progress')
    join public.doctor_schedules ds on ds.id = s.schedule_id
    where s.doctor_id = d and s.clinic_id = clinic and s.end_at > clock_timestamp() and
        ((s.status = 'held' and s.hold_expires_at > clock_timestamp()) or (s.status = 'booked' and a.id is not null))
        and (not exists (
            select 1 from doctor_internal.slot_candidates(d,s.start_at,(s.start_at at time zone cl.timezone)::date) k
            where (k.schedule_id,k.start_at,k.end_at) = (s.schedule_id,s.start_at,s.end_at))
            or (a.id is not null and (not doctor_internal.eligible_service(d,clinic,a.clinic_service_id)
                or (cardinality(ds.clinic_service_ids) > 0 and not a.clinic_service_id = any(ds.clinic_service_ids)))))
    order by s.start_at limit 1;
    if conflict is not null then
        raise exception 'Resolve the appointment or hold at % before changing availability',conflict using errcode = '23514';
    end if;
end
$$;

create function doctor_internal.guard_schedule_change() returns trigger
language plpgsql set search_path = '' as $$
begin
    if new.schedule_type = 'exception' and new.is_active and new.schedule_date <
        (clock_timestamp() at time zone (select timezone from public.clinics where id = new.clinic_id))::date then
        raise exception 'Past date exceptions cannot be changed' using errcode = '23514';
    end if;
    if new.schedule_type = 'exception' and new.is_active and not new.is_working then
        raise exception 'Use a leave request for a full-day absence' using errcode = '23514';
    end if;
    if not exists (select 1 from public.clinic_services cs where cs.clinic_id = new.clinic_id
        and doctor_internal.eligible_service(new.doctor_id,new.clinic_id,cs.id)) then
        raise exception 'Active clinic assignment required' using errcode = '23514';
    end if;
    if tg_op = 'UPDATE' and (new.schedule_type,new.day_of_week,new.schedule_date)
        is distinct from (old.schedule_type,old.day_of_week,old.schedule_date) then
        raise exception 'Create a separate schedule for the selected date or weekday' using errcode = '23514';
    end if;
    if new.schedule_type = 'exception' and new.is_active and exists (
        select 1 from public.doctor_schedules e where e.id <> new.id and e.is_active
            and e.doctor_id = new.doctor_id and e.clinic_id = new.clinic_id and e.schedule_date = new.schedule_date
    ) then raise exception 'Edit the existing exception for this date' using errcode = '23514'; end if;
    if new.schedule_type = 'exception' and not new.is_active and exists (
        select 1 from public.doctor_schedules w join public.doctor_schedules e on e.doctor_id = w.doctor_id
        where w.doctor_id = new.doctor_id and w.clinic_id = new.clinic_id and w.is_active and w.is_working
            and w.day_of_week = extract(isodow from new.schedule_date)
            and e.clinic_id <> w.clinic_id and e.is_active and e.is_working and e.schedule_date = new.schedule_date
            and w.start_time < e.end_time and e.start_time < w.end_time
    ) then raise exception 'Removing this exception would overlap another clinic schedule' using errcode = '23514'; end if;
    perform doctor_internal.protect_scheduled_appointments(new.doctor_id,new.clinic_id);
    return new;
end
$$;
create trigger protect_schedule_change after insert or update on public.doctor_schedules
for each row execute function doctor_internal.guard_schedule_change();

create function doctor_internal.guard_assignment_end() returns trigger
language plpgsql set search_path = '' as $$
declare clinic uuid;
begin
    if old.status = 'active' and new.status <> 'active' then
        select clinic_id into clinic from public.clinic_services where id = new.clinic_service_id;
        perform doctor_internal.protect_scheduled_appointments(new.doctor_id,clinic);
        if exists (select 1 from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
            where s.doctor_id = new.doctor_id and s.clinic_id = clinic and s.is_active and s.is_working
            and (s.schedule_date is null or s.schedule_date >= (clock_timestamp() at time zone c.timezone)::date)
            and (new.clinic_service_id = any(s.clinic_service_ids) or not exists (
                select 1 from public.clinic_services k where k.clinic_id = clinic and doctor_internal.eligible_service(new.doctor_id,clinic,k.id)))) then
            raise exception 'Update the affected doctor schedules before ending this assignment' using errcode = '23514';
        end if;
    end if;
    return new;
end
$$;
create trigger protect_assignment_end after update of status on public.doctor_clinic_assignments
for each row execute function doctor_internal.guard_assignment_end();
create or replace function public.set_doctor_slot_block(slot uuid, expected_version integer, reason text)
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
    if reason is not null and not exists (
        select 1 from public.appointment_slots other join public.clinics c on c.id = s.clinic_id
        where other.doctor_id = s.doctor_id and other.clinic_id = s.clinic_id and other.id <> s.id
            and other.status in ('available','booked','held')
            and (other.start_at at time zone c.timezone)::date = (s.start_at at time zone c.timezone)::date
    ) then raise exception 'Use a leave request to close a full working day' using errcode = '23514'; end if;
    update public.appointment_slots set status = case when reason is not null then 'blocked'
        when exists (select 1 from doctor_internal.slot_candidates(s.doctor_id, now()) c
            where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at)) then 'available'
        else 'expired' end, blocked_reason = reason, version = version + 1 where id = slot;
    perform doctor_internal.refresh_slots(s.doctor_id,clock_timestamp());
    perform doctor_internal.audit('slot_block_changed','appointment_slot',slot,array['status']);
    return s.version + 1;
end
$$;


create table public.doctor_clinic_consultation_settings (
    doctor_id uuid not null references public.doctor_profiles(id),
    clinic_id uuid not null references public.clinics(id),
    slot_duration integer not null check (slot_duration in (15,20,30,60)),
    clinic_service_ids uuid[] not null check (cardinality(clinic_service_ids) > 0),
    primary key (doctor_id,clinic_id)
);
alter table public.doctor_clinic_consultation_settings enable row level security;
revoke all on public.doctor_clinic_consultation_settings from anon, authenticated;
grant select on public.doctor_clinic_consultation_settings to authenticated;
create policy consultation_settings_read on public.doctor_clinic_consultation_settings for select to authenticated
using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');

create function public.save_clinic_consultation_settings(clinic uuid, duration integer, services uuid[])
returns void language plpgsql security definer set search_path = '' as $$
declare d uuid;
begin
    select id into d from public.doctor_profiles where account_id = auth.uid();
    if not coalesce(doctor_internal.owns_doctor(d),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(d);
    if services is null or cardinality(services) = 0 or cardinality(services) <> (select count(distinct x) from unnest(services) x)
        or exists(select 1 from unnest(services) x where not doctor_internal.eligible_service(d,clinic,x)) then
        raise exception 'Select one or more assigned clinic services' using errcode = '23514';
    end if;
    insert into public.doctor_clinic_consultation_settings values(d,clinic,duration,services)
    on conflict (doctor_id,clinic_id) do update set slot_duration = excluded.slot_duration, clinic_service_ids = excluded.clinic_service_ids;
    update public.doctor_schedules s set slot_duration = duration, clinic_service_ids = services, version = version + 1
    from public.clinics c where s.doctor_id = d and s.clinic_id = c.id and c.id = clinic and s.is_active
        and (s.schedule_date is null or s.schedule_date >= (clock_timestamp() at time zone c.timezone)::date)
        and (s.slot_duration,s.clinic_service_ids) is distinct from (duration,services);
    perform doctor_internal.refresh_slots(d,clock_timestamp());
    perform doctor_internal.audit('clinic_consultation_settings_saved','clinic',clinic);
end
$$;

create function public.configure_clinic_availability(clinic uuid, hours jsonb, services uuid[])
returns void language plpgsql security definer set search_path = '' as $$
declare d uuid; cs uuid; conflict text;
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    if hours is null or not doctor_internal.hours(hours) or services is null or exists (
        select 1 from unnest(services) x where x is null or not exists (
            select 1 from public.healthcare_services h where h.id = x and h.status = 'active'))
    then raise exception 'Select valid clinic hours and services' using errcode = '23514'; end if;
    perform 1 from public.clinics c where c.id = clinic for update;
    if not found then raise exception 'Clinic unavailable' using errcode = '22023'; end if;
    for d in select distinct a.doctor_id from public.doctor_clinic_assignments a
        join public.clinic_services k on k.id = a.clinic_service_id where k.clinic_id = clinic and a.status = 'active' order by 1
    loop perform doctor_internal.lock_doctor(d); end loop;
    select format('%s (%s), %s–%s',p.full_name,coalesce(s.schedule_date::text,'weekday ' || s.day_of_week),
        s.start_time,s.end_time) into conflict
    from public.doctor_schedules s join public.doctor_profiles p on p.id = s.doctor_id join public.clinics c on c.id = s.clinic_id
    where s.clinic_id = clinic and s.is_active and s.is_working
        and exists (select 1 from public.clinic_services k where k.clinic_id = clinic and doctor_internal.eligible_service(s.doctor_id,clinic,k.id))
        and (s.schedule_date is null or s.schedule_date >= (clock_timestamp() at time zone c.timezone)::date)
        and not exists (select 1 from jsonb_array_elements(coalesce(hours->coalesce(s.day_of_week::int,
            extract(isodow from s.schedule_date)::int)::text,'[]')) h
            where (h->>'start')::time <= s.start_time and (h->>'end')::time >= s.end_time)
    limit 1;
    if conflict is not null then raise exception 'Update the affected doctor schedule first: %',conflict using errcode = '23514'; end if;
    for cs in select k.id from public.clinic_services k where k.clinic_id = clinic and k.status = 'active'
        and not k.service_id = any(services)
    loop
        if exists(select 1 from public.doctor_schedules s join public.doctor_clinic_assignments a on a.doctor_id = s.doctor_id
            where s.clinic_id = clinic and s.is_active and s.is_working and a.clinic_service_id = cs and a.status = 'active'
                and (cardinality(s.clinic_service_ids) = 0 or cs = any(s.clinic_service_ids))
                and (s.schedule_date is null or s.schedule_date >= current_date)) then
            raise exception 'Update schedules that use the service before disabling it' using errcode = '23514';
        end if;
    end loop;
    update public.clinics set operating_hours = hours where id = clinic;
    update public.clinic_services set status = 'inactive' where clinic_id = clinic and status = 'active' and not service_id = any(services);
    insert into public.clinic_services(clinic_id,service_id) select clinic,x from (select distinct unnest(services) x) items
    on conflict (clinic_id,service_id) do update set status = 'active' where clinic_services.status <> 'active';
    for d in select distinct a.doctor_id from public.doctor_clinic_assignments a
        join public.clinic_services k on k.id = a.clinic_service_id where k.clinic_id = clinic and a.status = 'active' order by 1
    loop
        perform doctor_internal.protect_scheduled_appointments(d,clinic);
        perform doctor_internal.refresh_slots(d,clock_timestamp());
    end loop;
    perform doctor_internal.audit('clinic_availability_saved','clinic',clinic,array['operating_hours','services']);
end
$$;

create function public.list_clinic_booking_options()
returns table(doctor_id uuid,doctor_name text,clinic_id uuid,clinic_name text,clinic_service_id uuid,service_name text,timezone text)
language sql stable security definer set search_path = '' as $$
    select d.id,d.full_name,c.id,c.name,cs.id,h.name,c.timezone
    from public.doctor_clinic_assignments a join public.doctor_profiles d on d.id = a.doctor_id
    join public.clinic_services cs on cs.id = a.clinic_service_id
    join public.clinics c on c.id = cs.clinic_id join public.healthcare_services h on h.id = cs.service_id
    where doctor_internal.role() = 'patient' and doctor_internal.is_directory_doctor(d)
        and doctor_internal.eligible_service(d.id,c.id,cs.id)
    order by d.full_name,c.name,h.name
$$;

create function public.list_clinic_day_slots(doctor uuid, clinic_service uuid, day date)
returns table(slot_id uuid,start_at timestamptz,end_at timestamptz)
language plpgsql security definer set search_path = '' as $$
declare tz text; clinic uuid;
begin
    if doctor_internal.role() is distinct from 'patient' then raise exception 'Access denied' using errcode = '42501'; end if;
    select c.timezone,c.id into tz,clinic from public.clinics c join public.clinic_services cs on cs.clinic_id = c.id
        join public.doctor_profiles d on d.id = doctor where cs.id = clinic_service
        and doctor_internal.is_directory_doctor(d) and doctor_internal.eligible_service(doctor,c.id,cs.id);
    if not found or day is null or (day - (clock_timestamp() at time zone tz)::date) not between 0 and 29 then return; end if;
    return query select s.id,s.start_at,s.end_at from public.appointment_slots s
        where s.doctor_id = doctor and s.clinic_id = clinic and s.status = 'available'
        and s.start_at >= (day::timestamp at time zone tz) and s.start_at < ((day + 1)::timestamp at time zone tz)
        and doctor_internal.bookable_slot(s,clinic_service) order by s.start_at;
end
$$;

revoke execute on function doctor_internal.protect_scheduled_appointments(uuid,uuid),
    doctor_internal.guard_schedule_change(), doctor_internal.guard_assignment_end() from public, anon, authenticated, service_role;
revoke execute on function public.request_clinic_leave(uuid,date,date,text,text),
    public.decide_clinic_leave(uuid,text,text), public.save_clinic_consultation_settings(uuid,integer,uuid[]),
    public.configure_clinic_availability(uuid,jsonb,uuid[]), public.list_clinic_booking_options(),
    public.list_clinic_day_slots(uuid,uuid,date) from public, anon, authenticated, service_role;
grant execute on function public.request_clinic_leave(uuid,date,date,text,text),
    public.decide_clinic_leave(uuid,text,text), public.save_clinic_consultation_settings(uuid,integer,uuid[]),
    public.configure_clinic_availability(uuid,jsonb,uuid[]), public.list_clinic_booking_options(),
    public.list_clinic_day_slots(uuid,uuid,date) to authenticated;

create extension if not exists pg_cron;
select cron.schedule('doctor-expire-holds','* * * * *','select doctor_internal.expire_due_doctor_requests()');
select cron.schedule('doctor-rolling-window','5 * * * *',$job$
do $maintenance$
declare cursor_id uuid; batch record;
begin
    loop
        select * into batch from doctor_internal.maintain_doctor_availability(cursor_id,25);
        exit when batch.processed < 25;
        cursor_id := batch.last_doctor;
        commit;
    end loop;
end
$maintenance$
$job$);

commit;
