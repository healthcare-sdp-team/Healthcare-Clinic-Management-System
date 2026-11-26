begin;

create function public.list_scheduling_patient_appointments()
returns table(appointment_code text,doctor_name text,clinic_name text,service_name text,appointment_start timestamptz,
    status text,reschedule_id uuid,proposed_start timestamptz,expires_at timestamptz,reschedule_reason text)
language sql stable security definer set search_path = '' as $$
    select a.appointment_code,d.full_name,c.name,h.name,a.appointment_start,a.status,
        r.id,s.start_at,r.expires_at,r.reason
    from public.appointments a join public.doctor_profiles d on d.id = a.doctor_id
    join public.clinics c on c.id = a.clinic_id
    join public.clinic_services cs on cs.id = a.clinic_service_id
    join public.healthcare_services h on h.id = cs.service_id
    left join public.appointment_reschedule_requests r on r.appointment_id = a.id
        and r.status = 'pending' and r.expires_at > statement_timestamp()
    left join public.appointment_slots s on s.id = r.proposed_slot_id
    where doctor_internal.owns_patient(a.patient_id)
    order by a.appointment_start desc,a.id
$$;

create function public.withdraw_doctor_reschedule(request uuid)
returns void language plpgsql security definer set search_path = '' as $$
declare r public.appointment_reschedule_requests; d uuid;
begin
    select a.doctor_id into d from public.appointment_reschedule_requests rr
        join public.appointments a on a.id = rr.appointment_id where rr.id = request;
    if not coalesce(doctor_internal.owns_doctor(d),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(d);
    select * into r from public.appointment_reschedule_requests where id = request for update;
    if r.status <> 'pending' then raise exception 'Reschedule request is no longer pending' using errcode = '40001'; end if;
    perform doctor_internal.close_reschedule(r,'cancelled',auth.uid());
end
$$;

create function public.list_doctor_reschedule_options(appointment uuid, day date)
returns table(slot_id uuid,start_at timestamptz,end_at timestamptz)
language sql stable security definer set search_path = '' as $$
    select s.id,s.start_at,s.end_at
    from public.appointments a join public.clinics c on c.id = a.clinic_id
    join public.appointment_slots s on s.doctor_id = a.doctor_id and s.clinic_id = a.clinic_id
    where a.id = appointment and doctor_internal.owns_doctor(a.doctor_id) and a.status in ('pending','confirmed')
        and a.appointment_start > statement_timestamp()
        and day - (statement_timestamp() at time zone c.timezone)::date between 0 and 29
        and s.start_at >= (day::timestamp at time zone c.timezone) and s.start_at < ((day + 1)::timestamp at time zone c.timezone)
        and doctor_internal.bookable_slot(s,a.clinic_service_id)
    order by s.start_at,s.id
$$;

revoke execute on function public.list_scheduling_patient_appointments(), public.withdraw_doctor_reschedule(uuid),
    public.list_doctor_reschedule_options(uuid,date) from public, anon, authenticated, service_role;
grant execute on function public.list_scheduling_patient_appointments(), public.withdraw_doctor_reschedule(uuid),
    public.list_doctor_reschedule_options(uuid,date) to authenticated;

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


create or replace function public.configure_clinic_availability(clinic uuid, hours jsonb, services uuid[])
returns void language plpgsql security definer set search_path = '' as $$
declare d uuid; cs uuid; conflict text; locked_doctors uuid[] := '{}';
begin
    if doctor_internal.role() is distinct from 'admin' then raise exception 'Access denied' using errcode = '42501'; end if;
    if hours is null or not doctor_internal.hours(hours) or services is null or exists (
        select 1 from unnest(services) x where x is null or not exists (
            select 1 from public.healthcare_services h where h.id = x and h.status = 'active'))
    then raise exception 'Select valid clinic hours and services' using errcode = '23514'; end if;
    for d in select distinct a.doctor_id from public.doctor_clinic_assignments a
        join public.clinic_services k on k.id = a.clinic_service_id where k.clinic_id = clinic and a.status = 'active' order by 1
    loop
        perform doctor_internal.lock_doctor(d);
        locked_doctors := array_append(locked_doctors,d);
    end loop;
    perform 1 from public.clinics c where c.id = clinic for update;
    if not found then raise exception 'Clinic unavailable' using errcode = '22023'; end if;
    if exists (select 1 from public.doctor_clinic_assignments a join public.clinic_services k on k.id = a.clinic_service_id
        where k.clinic_id = clinic and a.status = 'active' and not a.doctor_id = any(locked_doctors)) then
        raise exception 'Assignment list changed. Reload and try again' using errcode = '40001';
    end if;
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


create function doctor_internal.lock_assignment_clinic() returns trigger
language plpgsql set search_path = '' as $$
begin
    perform doctor_internal.lock_doctor(new.doctor_id);
    perform 1 from public.clinics c join public.clinic_services cs on cs.clinic_id = c.id
        where cs.id = new.clinic_service_id for share of c;
    if new.status = 'active' and not exists (select 1 from public.clinic_services cs
        join public.healthcare_services h on h.id = cs.service_id join public.clinics c on c.id = cs.clinic_id
        where cs.id = new.clinic_service_id and cs.status = 'active' and h.status = 'active' and c.status = 'active') then
        raise exception 'Clinic service is unavailable' using errcode = '22023';
    end if;
    return new;
end
$$;
revoke execute on function doctor_internal.lock_assignment_clinic() from public, anon, authenticated, service_role;
create trigger lock_assignment_clinic before insert or update of status on public.doctor_clinic_assignments
for each row execute function doctor_internal.lock_assignment_clinic();

commit;
