begin;

create function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz, target_day date, respect_leave boolean)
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
      and (not respect_leave or not exists (select 1 from public.doctor_leaves l where l.doctor_id = doctor and l.status in ('active','pending','approved') and (l.clinic_id is null or l.clinic_id = c.id)
          and dates.day between l.start_date and l.end_date))
      and not exists (select 1 from jsonb_array_elements(s.break_times) b
          where starts.at < ((dates.day + (b->>'end')::time) at time zone c.timezone)
          and starts.at + make_interval(mins => s.slot_duration) > ((dates.day + (b->>'start')::time) at time zone c.timezone))
$$;


create or replace function doctor_internal.slot_candidates(doctor uuid, anchor timestamptz, target_day date)
returns table(schedule_id uuid, clinic_id uuid, start_at timestamptz, end_at timestamptz)
language sql stable set search_path = '' as $$
    select * from doctor_internal.slot_candidates(doctor,anchor,target_day,true)
$$;

revoke execute on function doctor_internal.slot_candidates(uuid,timestamptz,date,boolean)
    from public, anon, authenticated, service_role;

create index slots_regeneration_lookup on public.appointment_slots(doctor_id,clinic_id,schedule_id,start_at,end_at)
    where status = 'expired';

create or replace function doctor_internal.refresh_slots(doctor uuid, anchor timestamptz) returns integer
language plpgsql set search_path = '' as $$
declare inserted integer; revived integer;
begin
    perform doctor_internal.lock_doctor(doctor);

    -- Keep manual blocks during leave and through duration changes where the interval still intersects clinic availability.
    update public.appointment_slots s set status = 'expired', blocked_reason = null, version = version + 1
    from public.clinics cl
    where s.doctor_id = doctor and s.clinic_id = cl.id and s.status = 'blocked' and
        (s.start_at <= anchor or ((s.start_at at time zone cl.timezone)::date - (anchor at time zone cl.timezone)::date between 0 and 29
            and not exists (select 1 from doctor_internal.slot_candidates(doctor,anchor,(s.start_at at time zone cl.timezone)::date,false) k
                where k.clinic_id = s.clinic_id and k.start_at < s.end_at and k.end_at > s.start_at)));

    with candidates as materialized (select * from doctor_internal.slot_candidates(doctor,anchor))
    update public.appointment_slots s set status = 'expired', version = version + 1
    where s.doctor_id = doctor and s.status = 'available'
        and not exists (select 1 from candidates c
            where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at));

    -- Reuse expired slots after a temporary restriction is lifted. Existing appointment history retains the same slot reference.
    with candidates as materialized (select * from doctor_internal.slot_candidates(doctor,anchor)),
        reusable as (
            select distinct on (s.clinic_id,s.schedule_id,s.start_at,s.end_at) s.id
            from candidates c join public.appointment_slots s
                on (s.clinic_id,s.schedule_id,s.start_at,s.end_at) = (c.clinic_id,c.schedule_id,c.start_at,c.end_at)
            where s.doctor_id = doctor and s.status = 'expired'
                and not exists (select 1 from public.appointments a where a.slot_id = s.id and a.status <> 'cancelled')
                and not exists (select 1 from public.appointment_slots other where other.doctor_id = doctor and other.status <> 'expired'
                    and tstzrange(other.start_at,other.end_at,'[)') && tstzrange(c.start_at,c.end_at,'[)'))
            order by s.clinic_id,s.schedule_id,s.start_at,s.end_at,s.created_at,s.id
        )
    update public.appointment_slots s set status = 'available', version = version + 1
    from reusable r where s.id = r.id;
    get diagnostics revived = row_count;

    insert into public.appointment_slots(doctor_id,clinic_id,schedule_id,start_at,end_at)
    select doctor,c.clinic_id,c.schedule_id,c.start_at,c.end_at from doctor_internal.slot_candidates(doctor,anchor) c
    where not exists (select 1 from public.appointment_slots s where s.doctor_id = doctor and s.status <> 'expired'
        and tstzrange(s.start_at,s.end_at,'[)') && tstzrange(c.start_at,c.end_at,'[)'))
    order by c.start_at,c.schedule_id on conflict do nothing;
    get diagnostics inserted = row_count;
    return inserted + revived;
end
$$;

create or replace function doctor_internal.validate_schedule() returns trigger
language plpgsql set search_path = '' as $$
declare clinic public.clinics; weekday integer; conflict text;
begin
    perform doctor_internal.lock_doctor(new.doctor_id);
    if tg_op = 'UPDATE' and (new.doctor_id,new.clinic_id) is distinct from (old.doctor_id,old.clinic_id) then
        raise exception 'Schedule owner and clinic are immutable' using errcode = '23514';
    end if;
    if not new.is_active then return new; end if;
    select * into clinic from public.clinics where id = new.clinic_id for share;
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
    if exists (select 1 from public.doctor_clinic_consultation_settings cfg
        where cfg.doctor_id = new.doctor_id and cfg.clinic_id = new.clinic_id
        and (cfg.slot_duration,cfg.clinic_service_ids) is distinct from (new.slot_duration,new.clinic_service_ids)) then
        raise exception 'Schedule settings changed. Reload and try again' using errcode = '40001';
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
    select format('%s, %s, %s–%s',c.name,coalesce(s.schedule_date::text,'weekday ' || s.day_of_week),s.start_time,s.end_time)
        into conflict from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
        where s.doctor_id = new.doctor_id and s.id <> new.id and s.is_active
        and s.schedule_type = new.schedule_type
        and case when new.schedule_type = 'weekly' then s.day_of_week = new.day_of_week else s.schedule_date = new.schedule_date end
        and ((s.clinic_id = new.clinic_id and (not s.is_working or not new.is_working))
            or (s.is_working and new.is_working and s.start_time < new.end_time and new.start_time < s.end_time))
        limit 1;
    if conflict is not null then raise exception 'Conflicting schedule at %',conflict using errcode = '23514'; end if;
    select format('%s, %s, %s–%s',c.name,coalesce(s.schedule_date,new.schedule_date),s.start_time,s.end_time)
        into conflict from public.doctor_schedules s join public.clinics c on c.id = s.clinic_id
        where new.is_working and s.doctor_id = new.doctor_id and s.clinic_id <> new.clinic_id
          and s.is_active and s.is_working and s.schedule_type <> new.schedule_type
          and s.start_time < new.end_time and new.start_time < s.end_time
          and ((new.schedule_type = 'exception' and s.day_of_week = weekday
              and not exists (select 1 from public.doctor_schedules e where e.doctor_id = new.doctor_id
                  and e.clinic_id = s.clinic_id and e.is_active and e.schedule_date = new.schedule_date))
            or (new.schedule_type = 'weekly' and extract(isodow from s.schedule_date) = weekday
              and s.schedule_date >= (clock_timestamp() at time zone 'Asia/Colombo')::date
              and not exists (select 1 from public.doctor_schedules e where e.doctor_id = new.doctor_id
                  and e.clinic_id = new.clinic_id and e.is_active and e.schedule_date = s.schedule_date)))
        limit 1;
    if conflict is not null then raise exception 'Schedule conflicts with a date override at %',conflict using errcode = '23514'; end if;
    if new.is_working and not exists (
        select 1 from generate_series(
            (extract(epoch from new.start_time) / 60)::integer,
            (extract(epoch from new.end_time) / 60)::integer - new.slot_duration,
            new.slot_duration
        ) grid(minute_of_day)
        where not exists (
            select 1 from jsonb_array_elements(new.break_times) b
            where time '00:00' + make_interval(mins => grid.minute_of_day) < (b->>'end')::time
                and time '00:00' + make_interval(mins => grid.minute_of_day + new.slot_duration) > (b->>'start')::time
        )
    ) then raise exception 'Schedule must fit at least one consultation outside breaks. Use leave for a full-day absence' using errcode = '23514'; end if;
    return new;
end
$$;


create or replace function public.list_clinic_booking_options()
returns table(doctor_id uuid,doctor_name text,clinic_id uuid,clinic_name text,clinic_service_id uuid,service_name text,timezone text)
language sql stable security definer set search_path = '' as $$
    select d.id,d.full_name,c.id,c.name,cs.id,h.name,c.timezone
    from public.doctor_clinic_assignments a join public.doctor_profiles d on d.id = a.doctor_id
    join public.clinic_services cs on cs.id = a.clinic_service_id
    join public.clinics c on c.id = cs.clinic_id join public.healthcare_services h on h.id = cs.service_id
    where doctor_internal.role() = 'patient' and doctor_internal.is_directory_doctor(d)
        and doctor_internal.eligible_service(d.id,c.id,cs.id)
        and not exists (select 1 from public.doctor_clinic_consultation_settings k where k.doctor_id = d.id
            and k.clinic_id = c.id and not cs.id = any(k.clinic_service_ids))
    order by d.full_name,c.name,h.name
$$;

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
            and ((other.status = 'available' and other.start_at > clock_timestamp())
                or other.status = 'booked' or (other.status = 'held' and other.hold_expires_at > clock_timestamp()))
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



-- Minute 30 UTC includes midnight in the clinic timezone currently supported by the application.
select cron.schedule('doctor-rolling-window','30 * * * *',command)
from cron.job where jobname = 'doctor-rolling-window';

commit;
