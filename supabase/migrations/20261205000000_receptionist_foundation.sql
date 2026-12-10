-- Receptionist / clinic admin module. Additive only: no existing table, policy or function is changed.
-- Every reception_* function derives the clinic from auth.uid() (reception_internal.clinic()), never from an argument,
-- and checks that any record fetched by ID belongs to that clinic. Booking rules reuse the doctor_internal helpers.
begin;
set local search_path = public, extensions, pg_catalog;

create schema reception_internal;
revoke all on schema reception_internal from public, anon, authenticated;

-- ---------------------------------------------------------------- receptionist -> clinic link
-- One clinic per receptionist. Access ends when the account is deactivated (user_accounts.status).
create table public.clinic_receptionists (
    account_id uuid primary key references public.user_accounts(id),
    clinic_id uuid not null references public.clinics(id),
    assigned_by uuid not null references public.user_accounts(id),
    assigned_at timestamptz not null default now()
);
create index clinic_receptionists_clinic on public.clinic_receptionists(clinic_id);
alter table public.clinic_receptionists enable row level security;
revoke all on public.clinic_receptionists from public, anon, authenticated;

-- ---------------------------------------------------------------- inquiries and complaints
-- clinic_id set = clinic-specific (handled here); null = system-specific (system admin).
create table public.support_requests (
    id uuid primary key default gen_random_uuid(),
    patient_id uuid not null references public.patient_profiles(id),
    clinic_id uuid references public.clinics(id),
    appointment_id uuid references public.appointments(id),
    category text not null check (category in ('inquiry','complaint')),
    subject text not null check (char_length(btrim(subject)) between 1 and 150),
    message text not null check (char_length(btrim(message)) between 1 and 4000),
    status text not null default 'open' check (status in ('open','in_progress','resolved','closed')),
    assigned_to uuid references public.user_accounts(id),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    resolved_at timestamptz,
    check ((status in ('resolved','closed')) = (resolved_at is not null))
);
create index support_requests_clinic on public.support_requests(clinic_id, status, created_at desc);
create index support_requests_patient on public.support_requests(patient_id, created_at desc);

create table public.support_replies (
    id uuid primary key default gen_random_uuid(),
    request_id uuid not null references public.support_requests(id),
    author_id uuid not null references public.user_accounts(id),
    body text not null check (char_length(btrim(body)) between 1 and 4000),
    is_internal boolean not null default false,
    created_at timestamptz not null default now()
);
create index support_replies_request on public.support_replies(request_id, created_at);
create trigger support_replies_append_only before update or delete on public.support_replies
for each row execute function doctor_internal.immutable();

alter table public.support_requests enable row level security;
alter table public.support_replies enable row level security;
revoke all on public.support_requests, public.support_replies from public, anon, authenticated;
-- No policies on these three tables: they are read and written only through the functions below.

-- ---------------------------------------------------------------- internal helpers
create function reception_internal.clinic() returns uuid
language plpgsql stable security definer set search_path = '' as $$
declare result uuid;
begin
    select r.clinic_id into result
    from public.clinic_receptionists r join public.clinics c on c.id = r.clinic_id
    where r.account_id = auth.uid() and c.status = 'active'
      and doctor_internal.role() = 'receptionist';
    if result is null then
        raise exception 'Receptionist clinic access required' using errcode = '42501';
    end if;
    return result;
end
$$;

create function reception_internal.tz(clinic uuid) returns text
language sql stable set search_path = '' as $$
    select timezone from public.clinics where id = clinic
$$;

-- An appointment of the caller's clinic, or "not found" (same answer for other clinics' IDs).
create function reception_internal.appointment(target uuid, lock boolean default false)
returns public.appointments language plpgsql set search_path = '' as $$
declare a public.appointments;
begin
    if lock then
        select * into a from public.appointments where id = target and clinic_id = reception_internal.clinic() for update;
    else
        select * into a from public.appointments where id = target and clinic_id = reception_internal.clinic();
    end if;
    if a.id is null then raise exception 'Appointment not found' using errcode = 'P0002'; end if;
    return a;
end
$$;

create function reception_internal.clean(value text, max_length integer) returns text
language plpgsql immutable set search_path = '' as $$
begin
    value := nullif(regexp_replace(coalesce(value,''), '^[[:space:]]+|[[:space:]]+$', '', 'g'), '');
    if value is not null and char_length(value) > max_length then
        raise exception 'Text is longer than % characters', max_length using errcode = '22023';
    end if;
    return value;
end
$$;

-- Sets the doctor's active services at the clinic to exactly the given set (empty = removed from the clinic).
-- Ending an assignment still runs the core guard (future bookings and schedules must be resolved first).
create function reception_internal.apply_services(doctor uuid, clinic uuid, services uuid[]) returns integer
language plpgsql set search_path = '' as $$
declare cs record; changed integer := 0; assignment uuid;
begin
    services := coalesce(services, '{}');
    if exists (select 1 from unnest(services) x where x is null or not exists (
        select 1 from public.clinic_services k join public.healthcare_services h on h.id = k.service_id
        where k.id = x and k.clinic_id = clinic and k.status = 'active' and h.status = 'active')) then
        raise exception 'Select services offered at this clinic' using errcode = '22023';
    end if;
    perform doctor_internal.lock_doctor(doctor);
    if cardinality(services) > 0 and not exists (select 1 from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
        where d.id = doctor and u.role = 'doctor' and u.status = 'active') then
        raise exception 'Doctor account is not active' using errcode = '22023';
    end if;
    for cs in select k.id from public.clinic_services k where k.clinic_id = clinic order by k.id loop
        select id into assignment from public.doctor_clinic_assignments
        where doctor_id = doctor and clinic_service_id = cs.id and status = 'active' for update;
        if cs.id = any(services) and assignment is null then
            insert into public.doctor_clinic_assignments(doctor_id, clinic_service_id, assigned_by)
            values (doctor, cs.id, auth.uid()) returning id into assignment;
            perform doctor_internal.audit('assignment_created', 'doctor_assignment', assignment);
            changed := changed + 1;
        elsif not cs.id = any(services) and assignment is not null then
            update public.doctor_clinic_assignments set status = 'inactive', ended_at = now() where id = assignment;
            perform doctor_internal.audit('assignment_ended', 'doctor_assignment', assignment, array['status','ended_at']);
            changed := changed + 1;
        end if;
    end loop;
    if changed > 0 then perform doctor_internal.refresh_slots(doctor, now()); end if;
    return changed;
end
$$;

revoke all on function reception_internal.clinic(), reception_internal.tz(uuid), reception_internal.appointment(uuid,boolean),
    reception_internal.clean(text,integer), reception_internal.apply_services(uuid,uuid,uuid[]) from public, anon, authenticated;

-- ---------------------------------------------------------------- system admin: link a receptionist
create function public.assign_clinic_receptionist(account uuid, clinic uuid)
returns void language plpgsql security definer set search_path = '' as $$
begin
    perform doctor_internal.require_admin();
    if not exists (select 1 from public.user_accounts where id = account and role = 'receptionist') then
        raise exception 'Receptionist account not found' using errcode = '22023';
    end if;
    if not exists (select 1 from public.clinics where id = clinic and status = 'active') then
        raise exception 'Active clinic not found' using errcode = '22023';
    end if;
    insert into public.clinic_receptionists(account_id, clinic_id, assigned_by)
    values (account, clinic, auth.uid())
    on conflict (account_id) do update set clinic_id = excluded.clinic_id,
        assigned_by = excluded.assigned_by, assigned_at = now();
    perform doctor_internal.audit('receptionist_assigned', 'clinic_receptionist', account, array['clinic_id']);
end
$$;

-- ---------------------------------------------------------------- dashboard
create function public.reception_dashboard()
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); tz text := reception_internal.tz(my_clinic); today date; result jsonb;
begin
    today := (clock_timestamp() at time zone tz)::date;
    with todays as (
        select a.id, a.appointment_code, a.appointment_start, a.appointment_end, a.status,
               p.full_name as patient, d.full_name as doctor, h.name as service
        from public.appointments a
        join public.patient_profiles p on p.id = a.patient_id
        join public.doctor_profiles d on d.id = a.doctor_id
        join public.clinic_services cs on cs.id = a.clinic_service_id
        join public.healthcare_services h on h.id = cs.service_id
        where a.clinic_id = my_clinic
          and a.appointment_start >= (today::timestamp at time zone tz)
          and a.appointment_start < ((today + 1)::timestamp at time zone tz)
    ), needs_action as (
        -- Future bookings whose doctor no longer offers the service here, or is on approved leave that day.
        select a.id, a.appointment_code, a.appointment_start, d.full_name as doctor,
               case when not exists (select 1 from public.doctor_clinic_assignments x
                    where x.doctor_id = a.doctor_id and x.clinic_service_id = a.clinic_service_id and x.status = 'active')
                    then 'Doctor removed from this service' else 'Doctor on approved leave' end as issue
        from public.appointments a join public.doctor_profiles d on d.id = a.doctor_id
        where a.clinic_id = my_clinic and a.status in ('pending','confirmed')
          and a.appointment_start > clock_timestamp()
          and (not exists (select 1 from public.doctor_clinic_assignments x
                           where x.doctor_id = a.doctor_id and x.clinic_service_id = a.clinic_service_id and x.status = 'active')
               or exists (select 1 from public.doctor_leaves l
                          where l.doctor_id = a.doctor_id and l.status in ('approved','active')
                            and (l.clinic_id is null or l.clinic_id = my_clinic)
                            and (a.appointment_start at time zone tz)::date between l.start_date and l.end_date))
    )
    select jsonb_build_object(
        'clinic', (select jsonb_build_object('id', c.id, 'name', c.name, 'timezone', c.timezone) from public.clinics c where c.id = my_clinic),
        'today', today,
        'appointments', coalesce((select jsonb_agg(jsonb_build_object(
                'id', t.id, 'code', t.appointment_code, 'starts_at', t.appointment_start, 'ends_at', t.appointment_end,
                'status', t.status, 'patient', t.patient, 'doctor', t.doctor, 'service', t.service)
                order by t.appointment_start, t.appointment_code) from todays t), '[]'::jsonb),
        'counts', coalesce((select jsonb_object_agg(s.status, s.n)
                from (select status, count(*) as n from todays group by status) s), '{}'::jsonb),
        'pending_leave', (select count(*) from public.doctor_leaves l where l.clinic_id = my_clinic and l.status = 'pending'),
        'open_inquiries', (select count(*) from public.support_requests r where r.clinic_id = my_clinic and r.status in ('open','in_progress')),
        'needs_action', coalesce((select jsonb_agg(jsonb_build_object('id', n.id, 'code', n.appointment_code,
                'starts_at', n.appointment_start, 'doctor', n.doctor, 'issue', n.issue) order by n.appointment_start)
                from needs_action n), '[]'::jsonb)
    ) into result;
    return result;
end
$$;

-- ---------------------------------------------------------------- appointments
create function public.reception_list_appointments(p_from date, p_to date, p_doctor uuid default null,
    p_service uuid default null, p_status text default null)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); tz text := reception_internal.tz(my_clinic);
begin
    if p_from is null or p_to is null or p_to < p_from or p_to - p_from > 92 then
        raise exception 'Choose a date range of up to 93 days' using errcode = '22023';
    end if;
    if p_status is not null and p_status not in ('pending','confirmed','in_progress','completed','cancelled','no_show') then
        raise exception 'Unknown status' using errcode = '22023';
    end if;
    return jsonb_build_object(
        'rows', coalesce((select jsonb_agg(r order by r->>'starts_at', r->>'code') from (
            select jsonb_build_object('id', a.id, 'code', a.appointment_code, 'starts_at', a.appointment_start,
                'ends_at', a.appointment_end, 'status', a.status, 'patient', p.full_name, 'patient_code', p.patient_code,
                'doctor', d.full_name, 'service', h.name) r
            from public.appointments a
            join public.patient_profiles p on p.id = a.patient_id
            join public.doctor_profiles d on d.id = a.doctor_id
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.healthcare_services h on h.id = cs.service_id
            where a.clinic_id = my_clinic
              and a.appointment_start >= (p_from::timestamp at time zone tz)
              and a.appointment_start < ((p_to + 1)::timestamp at time zone tz)
              and (p_doctor is null or a.doctor_id = p_doctor)
              and (p_service is null or a.clinic_service_id = p_service)
              and (p_status is null or a.status = p_status)
            order by a.appointment_start limit 1000) x), '[]'::jsonb),
        'doctors', coalesce((select jsonb_agg(jsonb_build_object('id', d.id, 'name', d.full_name) order by d.full_name)
            from public.doctor_profiles d where exists (select 1 from public.doctor_clinic_assignments x
                join public.clinic_services k on k.id = x.clinic_service_id where x.doctor_id = d.id and k.clinic_id = my_clinic)), '[]'::jsonb),
        'services', coalesce((select jsonb_agg(jsonb_build_object('id', k.id, 'name', h.name) order by h.name)
            from public.clinic_services k join public.healthcare_services h on h.id = k.service_id
            where k.clinic_id = my_clinic), '[]'::jsonb)
    );
end
$$;

-- One booking with the booking patient's contact details and status history. No consultation data.
create function public.reception_appointment_detail(p_appointment uuid)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment);
begin
    return jsonb_build_object(
        'appointment', (select jsonb_build_object('id', a.id, 'code', a.appointment_code, 'status', a.status,
            'starts_at', a.appointment_start, 'ends_at', a.appointment_end, 'booking_reason', a.booking_reason,
            'cancellation_reason', a.cancellation_reason, 'version', a.version, 'created_at', a.created_at,
            'doctor', d.full_name, 'doctor_id', d.id, 'service', h.name, 'clinic_service_id', a.clinic_service_id,
            'can_change', a.status in ('pending','confirmed') and a.appointment_start > clock_timestamp(),
            'can_no_show', a.status = 'confirmed' and a.appointment_end <= clock_timestamp())
            from public.doctor_profiles d, public.clinic_services cs join public.healthcare_services h on h.id = cs.service_id
            where d.id = a.doctor_id and cs.id = a.clinic_service_id),
        'patient', (select jsonb_build_object('code', p.patient_code, 'full_name', p.full_name,
            'contact_number', p.contact_number, 'address', p.address, 'gender', p.gender, 'date_of_birth', p.date_of_birth)
            from public.patient_profiles p where p.id = a.patient_id),
        'history', coalesce((select jsonb_agg(jsonb_build_object('action', ah.action, 'reason', ah.reason,
            'at', ah.created_at, 'from_status', ah.old_values->>'status', 'to_status', ah.new_values->>'status',
            'actor_role', coalesce(ah.new_values->>'actor_role', u.role)) order by ah.created_at)
            from public.appointment_history ah left join public.user_accounts u on u.id = ah.changed_by
            where ah.appointment_id = a.id), '[]'::jsonb)
    );
end
$$;

-- Free slots of the same doctor and service at this clinic on one day, for rescheduling.
create function public.reception_reschedule_slots(p_appointment uuid, p_day date)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment); tz text := reception_internal.tz(a.clinic_id);
begin
    if p_day is null then raise exception 'Choose a day' using errcode = '22023'; end if;
    return coalesce((select jsonb_agg(jsonb_build_object('id', s.id, 'starts_at', s.start_at, 'ends_at', s.end_at) order by s.start_at)
        from public.appointment_slots s
        where s.doctor_id = a.doctor_id and s.clinic_id = a.clinic_id and s.status = 'available' and s.id <> a.slot_id
          and s.start_at >= (p_day::timestamp at time zone tz) and s.start_at < ((p_day + 1)::timestamp at time zone tz)
          and doctor_internal.bookable_slot(s, a.clinic_service_id)), '[]'::jsonb);
end
$$;

-- Move a booking to another free slot of the same doctor and service. Same row, old slot released.
create function public.reception_reschedule_appointment(p_appointment uuid, p_expected_version integer, p_slot uuid, p_reason text)
returns void language plpgsql security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment); previous public.appointments;
    s public.appointment_slots; r public.appointment_reschedule_requests; recipient uuid; tz text;
begin
    p_reason := reception_internal.clean(p_reason, 500);
    if p_reason is null then raise exception 'Enter a reason for the change' using errcode = '22023'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    a := reception_internal.appointment(p_appointment, true);
    if a.version is distinct from p_expected_version then
        raise exception 'This appointment changed while you were viewing it. Reload and try again' using errcode = '40001';
    end if;
    if a.status not in ('pending','confirmed') or a.appointment_start <= clock_timestamp() then
        raise exception 'Only upcoming pending or confirmed appointments can be rescheduled' using errcode = '22023';
    end if;
    select * into s from public.appointment_slots
    where id = p_slot and doctor_id = a.doctor_id and clinic_id = a.clinic_id for update;
    if s.id is null or s.id = a.slot_id or not coalesce(doctor_internal.bookable_slot(s, a.clinic_service_id), false) then
        raise exception 'That slot is no longer available. Choose another' using errcode = '40001';
    end if;
    perform 1 from public.appointment_slots where id = a.slot_id for update;
    perform doctor_internal.expire_doctor_requests(a.doctor_id, a.id);
    select * into r from public.appointment_reschedule_requests where appointment_id = a.id and status = 'pending' for update;
    if found then perform doctor_internal.close_reschedule(r, 'cancelled', auth.uid()); end if;
    previous := a;
    update public.appointments set slot_id = s.id, appointment_start = s.start_at, appointment_end = s.end_at,
        version = version + 1 where id = a.id returning * into a;
    update public.appointment_slots set status = 'booked', hold_expires_at = null, version = version + 1 where id = s.id;
    perform doctor_internal.release_slot(previous.slot_id, 'booked');
    perform doctor_internal.appointment_event(a, previous, 'appointment_rescheduled', p_reason);
    tz := reception_internal.tz(a.clinic_id);
    select account_id into recipient from public.patient_profiles where id = a.patient_id;
    perform doctor_internal.notify(recipient, 'appointment:' || a.id || ':' || a.version, 'appointment_rescheduled',
        'Appointment rescheduled', 'Appointment ' || a.appointment_code || ' has been moved to '
        || to_char(a.appointment_start at time zone tz, 'YYYY-MM-DD HH24:MI') || '. Reason: ' || p_reason, 'appointment', a.id);
    select account_id into recipient from public.doctor_profiles where id = a.doctor_id;
    perform doctor_internal.notify(recipient, 'appointment:' || a.id || ':' || a.version, 'appointment_rescheduled',
        'Appointment update', 'An assigned appointment has been rescheduled by the clinic.', 'appointment', a.id);
end
$$;

create function public.reception_cancel_appointment(p_appointment uuid, p_expected_version integer, p_reason text)
returns void language plpgsql security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment); previous public.appointments;
    r public.appointment_reschedule_requests;
begin
    p_reason := reception_internal.clean(p_reason, 500);
    if p_reason is null then raise exception 'Enter a cancellation reason' using errcode = '22023'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    previous := reception_internal.appointment(p_appointment, true);
    if previous.version is distinct from p_expected_version then
        raise exception 'This appointment changed while you were viewing it. Reload and try again' using errcode = '40001';
    end if;
    if previous.status not in ('pending','confirmed') or previous.appointment_start <= clock_timestamp() then
        raise exception 'Only upcoming pending or confirmed appointments can be cancelled' using errcode = '22023';
    end if;
    perform 1 from public.appointment_slots where id = previous.slot_id and status = 'booked' for update;
    if not found then raise exception 'The appointment slot has changed. Reload and try again' using errcode = '40001'; end if;
    perform doctor_internal.expire_doctor_requests(previous.doctor_id, previous.id);
    select * into r from public.appointment_reschedule_requests where appointment_id = previous.id and status = 'pending' for update;
    if found then perform doctor_internal.close_reschedule(r, 'cancelled', auth.uid()); end if;
    update public.appointments set status = 'cancelled', cancelled_at = clock_timestamp(),
        cancellation_reason = p_reason, version = version + 1 where id = previous.id returning * into a;
    perform doctor_internal.release_slot(a.slot_id, 'booked');
    perform doctor_internal.appointment_event(a, previous, 'appointment_cancelled', p_reason);
end
$$;

-- No-show only for a confirmed booking whose time has ended.
create function public.reception_mark_no_show(p_appointment uuid, p_expected_version integer)
returns void language plpgsql security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment); previous public.appointments;
begin
    perform doctor_internal.lock_doctor(a.doctor_id);
    previous := reception_internal.appointment(p_appointment, true);
    if previous.version is distinct from p_expected_version then
        raise exception 'This appointment changed while you were viewing it. Reload and try again' using errcode = '40001';
    end if;
    if previous.status <> 'confirmed' or previous.appointment_end > clock_timestamp() then
        raise exception 'A no-show can be recorded only for a confirmed appointment after its end time' using errcode = '22023';
    end if;
    update public.appointments set status = 'no_show', version = version + 1 where id = previous.id returning * into a;
    perform doctor_internal.appointment_event(a, previous, 'appointment_no_show');
end
$$;

-- ---------------------------------------------------------------- doctors at this clinic
create function public.reception_list_doctors()
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic();
begin
    return jsonb_build_object(
        'doctors', coalesce((select jsonb_agg(jsonb_build_object('id', d.id, 'code', d.doctor_code, 'full_name', d.full_name,
            'registration_number', d.registration_number, 'specialisations', d.specialisations, 'contact_number', d.contact_number,
            'account_status', u.status, 'must_change_password', u.must_change_password,
            'services', (select coalesce(jsonb_agg(jsonb_build_object('clinic_service_id', k.id, 'name', h.name)
                order by h.name), '[]'::jsonb) from public.doctor_clinic_assignments x
                join public.clinic_services k on k.id = x.clinic_service_id join public.healthcare_services h on h.id = k.service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic and x.status = 'active')) order by d.full_name)
            from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
            where exists (select 1 from public.doctor_clinic_assignments x join public.clinic_services k on k.id = x.clinic_service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic)), '[]'::jsonb),
        'services', coalesce((select jsonb_agg(jsonb_build_object('id', k.id, 'name', h.name) order by h.name)
            from public.clinic_services k join public.healthcare_services h on h.id = k.service_id
            where k.clinic_id = my_clinic and k.status = 'active' and h.status = 'active'), '[]'::jsonb)
    );
end
$$;

-- Exact lookup of an existing doctor by registration (licence) number or email, before creating an account.
create function public.reception_find_doctor(p_query text)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); q text := lower(reception_internal.clean(p_query, 254));
begin
    if q is null then raise exception 'Enter a registration number or email' using errcode = '22023'; end if;
    return (select jsonb_build_object('id', d.id, 'code', d.doctor_code, 'full_name', d.full_name,
            'registration_number', d.registration_number, 'specialisations', d.specialisations, 'account_status', u.status,
            'linked_here', exists (select 1 from public.doctor_clinic_assignments x join public.clinic_services k on k.id = x.clinic_service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic and x.status = 'active'))
        from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id join auth.users au on au.id = d.account_id
        where lower(d.registration_number) = q or lower(au.email) = q
        limit 1);
end
$$;

-- Link, edit or remove: set the doctor's services at this clinic. Doctor must already work here unless being linked.
create function public.reception_set_doctor_services(p_doctor uuid, p_services uuid[])
returns integer language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); result integer;
begin
    if not exists (select 1 from public.doctor_profiles where id = p_doctor) then
        raise exception 'Doctor not found' using errcode = 'P0002';
    end if;
    result := reception_internal.apply_services(p_doctor, my_clinic, p_services);
    if result > 0 then
        perform doctor_internal.notify((select account_id from public.doctor_profiles where id = p_doctor),
            'clinic_services:' || my_clinic || ':' || p_doctor || ':' || extract(epoch from clock_timestamp())::bigint,
            'clinic_assignment', 'Clinic services updated',
            'Your services at ' || (select name from public.clinics where id = my_clinic) || ' were updated by the clinic.',
            'clinic', my_clinic);
    end if;
    return result;
end
$$;

-- Completes a new doctor account after PHP created the sign-in identity with the Auth Admin API.
-- Only a fresh identity with no application account can be registered; the role is fixed to doctor here.
create function public.reception_register_doctor(p_account uuid, p_full_name text, p_registration text,
    p_contact text, p_specialisations text[], p_services uuid[])
returns uuid language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); result uuid;
begin
    if not exists (select 1 from auth.users where id = p_account and created_at > now() - interval '15 minutes')
        or exists (select 1 from public.user_accounts where id = p_account) then
        raise exception 'The new sign-in identity is not available for registration' using errcode = '22023';
    end if;
    p_full_name := reception_internal.clean(p_full_name, 120);
    p_registration := reception_internal.clean(p_registration, 50);
    if p_full_name is null or p_registration is null then
        raise exception 'Enter the doctor''s name and registration number' using errcode = '22023';
    end if;
    if exists (select 1 from public.doctor_profiles where lower(registration_number) = lower(p_registration)) then
        raise exception 'A doctor with this registration number already exists. Link the existing doctor instead' using errcode = '23505';
    end if;
    if coalesce(cardinality(p_services), 0) = 0 then
        raise exception 'Select at least one service at this clinic' using errcode = '22023';
    end if;
    insert into public.user_accounts(id, role, status, must_change_password) values (p_account, 'doctor', 'active', true);
    insert into public.doctor_profiles(account_id, full_name, registration_number, contact_number, specialisations)
    values (p_account, p_full_name, p_registration, reception_internal.clean(p_contact, 30), coalesce(p_specialisations, '{}'))
    returning id into result;
    perform reception_internal.apply_services(result, my_clinic, p_services);
    perform doctor_internal.notify(p_account, 'account:' || p_account || ':created', 'account', 'Welcome',
        'Your doctor account for ' || (select name from public.clinics where id = my_clinic)
        || ' was created. Sign in with the temporary password from the clinic and set a new password.', 'doctor_profile', result);
    perform doctor_internal.audit('doctor_account_created', 'doctor_profile', result);
    return result;
end
$$;

-- ---------------------------------------------------------------- doctor leave decisions
create function public.reception_list_leave(p_status text default null)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); tz text := reception_internal.tz(my_clinic);
begin
    if p_status is not null and p_status not in ('pending','approved','rejected','withdrawn') then
        raise exception 'Unknown status' using errcode = '22023';
    end if;
    return coalesce((select jsonb_agg(jsonb_build_object('id', l.id, 'doctor', d.full_name, 'start_date', l.start_date,
        'end_date', l.end_date, 'leave_type', l.leave_type, 'reason', l.reason, 'status', l.status,
        'reviewed_at', l.reviewed_at, 'rejection_reason', l.rejection_reason, 'created_at', l.created_at,
        'clashes', case when l.status = 'pending' then coalesce((select jsonb_agg(jsonb_build_object('id', a.id,
            'code', a.appointment_code, 'starts_at', a.appointment_start) order by a.appointment_start)
            from public.appointments a where a.doctor_id = l.doctor_id and a.clinic_id = my_clinic
              and a.status in ('pending','confirmed','in_progress')
              and (a.appointment_start at time zone tz)::date between l.start_date and l.end_date), '[]'::jsonb) else '[]'::jsonb end)
        order by (l.status = 'pending') desc, l.start_date)
        from public.doctor_leaves l join public.doctor_profiles d on d.id = l.doctor_id
        where l.clinic_id = my_clinic and (p_status is null or l.status = p_status)), '[]'::jsonb);
end
$$;

-- Same steps as decide_clinic_leave, limited to requests for this clinic. Approval is refused by the core
-- leave trigger while bookings clash; the slot refresh then blocks the leave dates.
create function public.reception_decide_leave(p_request uuid, p_decision text, p_notes text default null)
returns void language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); l public.doctor_leaves; recipient uuid;
begin
    select * into l from public.doctor_leaves where id = p_request and clinic_id = my_clinic;
    if l.id is null then raise exception 'Leave request not found' using errcode = 'P0002'; end if;
    if p_decision not in ('approved','rejected') then raise exception 'Unknown decision' using errcode = '22023'; end if;
    p_notes := reception_internal.clean(p_notes, 500);
    if p_decision = 'rejected' and p_notes is null then
        raise exception 'A rejection reason is required' using errcode = '22023';
    end if;
    perform doctor_internal.lock_doctor(l.doctor_id);
    perform doctor_internal.expire_doctor_requests(l.doctor_id, null);
    update public.doctor_leaves set status = p_decision, reviewed_by = auth.uid(), reviewed_at = clock_timestamp(),
        rejection_reason = case when p_decision = 'rejected' then p_notes end
    where id = p_request and status = 'pending';
    if not found then raise exception 'The leave request is no longer pending' using errcode = '40001'; end if;
    perform doctor_internal.refresh_slots(l.doctor_id, clock_timestamp());
    select account_id into recipient from public.doctor_profiles where id = l.doctor_id;
    perform doctor_internal.notify(recipient, 'leave:' || p_request || ':' || p_decision, 'leave_' || p_decision,
        'Leave request ' || p_decision, coalesce(p_notes, 'Your clinic leave request has been ' || p_decision || '.'),
        'doctor_leave', p_request);
    perform doctor_internal.audit('leave_' || p_decision, 'doctor_leave', p_request, array['status']);
end
$$;

-- ---------------------------------------------------------------- schedules (calendar)
create function public.reception_schedule(p_from date, p_to date, p_doctor uuid default null)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic();
begin
    if p_from is null or p_to is null or p_to < p_from or p_to - p_from > 42 then
        raise exception 'Choose a range of up to 43 days' using errcode = '22023';
    end if;
    return jsonb_build_object(
        'slots', coalesce((select jsonb_agg(jsonb_build_object('id', s.id, 'doctor', d.full_name, 'starts_at', s.start_at,
            'ends_at', s.end_at, 'status', s.status, 'appointment_id', a.id, 'appointment_code', a.appointment_code)
            order by s.start_at)
            from public.appointment_slots s join public.doctor_profiles d on d.id = s.doctor_id
            left join public.appointments a on a.slot_id = s.id and a.status <> 'cancelled'
            where s.clinic_id = my_clinic and s.status <> 'expired' and (p_doctor is null or s.doctor_id = p_doctor)
              and s.start_at >= (p_from::timestamp at time zone reception_internal.tz(my_clinic))
              and s.start_at < ((p_to + 1)::timestamp at time zone reception_internal.tz(my_clinic))), '[]'::jsonb),
        'leave', coalesce((select jsonb_agg(jsonb_build_object('doctor', d.full_name, 'start_date', l.start_date,
            'end_date', l.end_date, 'status', l.status))
            from public.doctor_leaves l join public.doctor_profiles d on d.id = l.doctor_id
            where l.status in ('pending','approved') and l.clinic_id = my_clinic
              and (p_doctor is null or l.doctor_id = p_doctor) and l.start_date <= p_to and l.end_date >= p_from), '[]'::jsonb),
        'doctors', coalesce((select jsonb_agg(jsonb_build_object('id', d.id, 'name', d.full_name) order by d.full_name)
            from public.doctor_profiles d where exists (select 1 from public.doctor_clinic_assignments x
                join public.clinic_services k on k.id = x.clinic_service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic and x.status = 'active')), '[]'::jsonb)
    );
end
$$;

-- ---------------------------------------------------------------- inquiries and complaints
-- Patient side (for the patient module's form): clinic set = clinic-specific, null = system-specific.
create function public.submit_support_request(p_clinic uuid, p_appointment uuid, p_category text, p_subject text, p_message text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare patient uuid; result uuid;
begin
    select id into patient from public.patient_profiles where account_id = auth.uid() and doctor_internal.role() = 'patient';
    if patient is null then raise exception 'Access denied' using errcode = '42501'; end if;
    if p_category not in ('inquiry','complaint') then raise exception 'Choose inquiry or complaint' using errcode = '22023'; end if;
    if p_clinic is not null and not exists (select 1 from public.clinics where id = p_clinic and status = 'active') then
        raise exception 'Clinic not found' using errcode = '22023';
    end if;
    if p_appointment is not null and not exists (select 1 from public.appointments where id = p_appointment
        and patient_id = patient and (p_clinic is null or clinic_id = p_clinic)) then
        raise exception 'Appointment not found' using errcode = '22023';
    end if;
    insert into public.support_requests(patient_id, clinic_id, appointment_id, category, subject, message)
    values (patient, p_clinic, p_appointment, p_category, reception_internal.clean(p_subject, 150), reception_internal.clean(p_message, 4000))
    returning id into result;
    perform doctor_internal.audit('support_request_created', 'support_request', result);
    return result;
end
$$;

-- Patient side: own requests with replies; internal notes are never returned.
create function public.list_my_support_requests()
returns jsonb language sql stable security definer set search_path = '' as $$
    select coalesce(jsonb_agg(jsonb_build_object('id', r.id, 'category', r.category, 'subject', r.subject, 'message', r.message,
        'status', r.status, 'clinic', c.name, 'created_at', r.created_at,
        'replies', (select coalesce(jsonb_agg(jsonb_build_object('body', x.body, 'at', x.created_at) order by x.created_at), '[]'::jsonb)
            from public.support_replies x where x.request_id = r.id and not x.is_internal)) order by r.created_at desc), '[]'::jsonb)
    from public.support_requests r join public.patient_profiles p on p.id = r.patient_id
    left join public.clinics c on c.id = r.clinic_id
    where p.account_id = auth.uid() and doctor_internal.role() = 'patient'
$$;

create function public.reception_list_inquiries(p_status text default null, p_category text default null)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic();
begin
    if (p_status is not null and p_status not in ('open','in_progress','resolved','closed'))
        or (p_category is not null and p_category not in ('inquiry','complaint')) then
        raise exception 'Unknown filter' using errcode = '22023';
    end if;
    return coalesce((select jsonb_agg(jsonb_build_object('id', r.id, 'category', r.category, 'subject', r.subject,
        'status', r.status, 'patient', p.full_name, 'created_at', r.created_at, 'assigned_to_me', r.assigned_to = auth.uid(),
        'assigned', r.assigned_to is not null) order by r.created_at desc)
        from public.support_requests r join public.patient_profiles p on p.id = r.patient_id
        where r.clinic_id = my_clinic and (p_status is null or r.status = p_status)
          and (p_category is null or r.category = p_category)), '[]'::jsonb);
end
$$;

create function public.reception_inquiry_detail(p_request uuid)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); r public.support_requests;
begin
    select * into r from public.support_requests where id = p_request and clinic_id = my_clinic;
    if r.id is null then raise exception 'Request not found' using errcode = 'P0002'; end if;
    return jsonb_build_object(
        'request', jsonb_build_object('id', r.id, 'category', r.category, 'subject', r.subject, 'message', r.message,
            'status', r.status, 'created_at', r.created_at, 'resolved_at', r.resolved_at,
            'assigned_to_me', r.assigned_to = auth.uid(), 'assigned', r.assigned_to is not null),
        'patient', (select jsonb_build_object('full_name', p.full_name, 'code', p.patient_code, 'contact_number', p.contact_number)
            from public.patient_profiles p where p.id = r.patient_id),
        'appointment', (select jsonb_build_object('id', a.id, 'code', a.appointment_code, 'starts_at', a.appointment_start, 'status', a.status)
            from public.appointments a where a.id = r.appointment_id and a.clinic_id = my_clinic),
        'replies', coalesce((select jsonb_agg(jsonb_build_object('body', x.body, 'is_internal', x.is_internal, 'at', x.created_at,
            'author_role', u.role, 'mine', x.author_id = auth.uid()) order by x.created_at)
            from public.support_replies x join public.user_accounts u on u.id = x.author_id where x.request_id = r.id), '[]'::jsonb)
    );
end
$$;

create function public.reception_reply_inquiry(p_request uuid, p_body text, p_internal boolean)
returns void language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); r public.support_requests; reply uuid; recipient uuid;
begin
    select * into r from public.support_requests where id = p_request and clinic_id = my_clinic for update;
    if r.id is null then raise exception 'Request not found' using errcode = 'P0002'; end if;
    p_body := reception_internal.clean(p_body, 4000);
    if p_body is null then raise exception 'Enter a message' using errcode = '22023'; end if;
    insert into public.support_replies(request_id, author_id, body, is_internal)
    values (r.id, auth.uid(), p_body, coalesce(p_internal, false)) returning id into reply;
    update public.support_requests set updated_at = now(),
        status = case when r.status = 'open' and not coalesce(p_internal, false) then 'in_progress' else r.status end
    where id = r.id;
    if not coalesce(p_internal, false) then
        select account_id into recipient from public.patient_profiles where id = r.patient_id;
        perform doctor_internal.notify(recipient, 'support_reply:' || reply, 'support_reply', 'Reply to your ' || r.category,
            'The clinic replied to "' || r.subject || '".', 'support_request', r.id);
    end if;
    perform doctor_internal.audit(case when coalesce(p_internal, false) then 'support_note_added' else 'support_reply_added' end,
        'support_request', r.id);
end
$$;

-- Change status and/or take the request (assign to the caller).
create function public.reception_update_inquiry(p_request uuid, p_status text default null, p_assign_to_me boolean default false)
returns void language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); r public.support_requests; recipient uuid;
begin
    select * into r from public.support_requests where id = p_request and clinic_id = my_clinic for update;
    if r.id is null then raise exception 'Request not found' using errcode = 'P0002'; end if;
    if p_status is not null and p_status not in ('open','in_progress','resolved','closed') then
        raise exception 'Unknown status' using errcode = '22023';
    end if;
    update public.support_requests set
        status = coalesce(p_status, status),
        resolved_at = case when coalesce(p_status, status) in ('resolved','closed') then coalesce(resolved_at, now()) end,
        assigned_to = case when p_assign_to_me then auth.uid() else assigned_to end,
        updated_at = now()
    where id = r.id;
    if p_status is not null and p_status <> r.status and p_status in ('resolved','closed') then
        select account_id into recipient from public.patient_profiles where id = r.patient_id;
        perform doctor_internal.notify(recipient, 'support_status:' || r.id || ':' || p_status, 'support_status',
            'Your ' || r.category || ' was ' || p_status, '"' || r.subject || '" is now ' || p_status || '.', 'support_request', r.id);
    end if;
    perform doctor_internal.audit('support_request_updated', 'support_request', r.id, array['status','assigned_to']);
end
$$;

-- ---------------------------------------------------------------- reports (counts only, no patient names)
create function public.reception_report(p_from date, p_to date)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); tz text := reception_internal.tz(my_clinic); result jsonb;
begin
    if p_from is null or p_to is null or p_to < p_from or p_to - p_from > 365 then
        raise exception 'Choose a date range of up to 366 days' using errcode = '22023';
    end if;
    with base as (
        select a.id, a.status, a.patient_id, (a.appointment_start at time zone tz)::date as day,
               d.full_name as doctor, h.name as service
        from public.appointments a join public.doctor_profiles d on d.id = a.doctor_id
        join public.clinic_services cs on cs.id = a.clinic_service_id join public.healthcare_services h on h.id = cs.service_id
        where a.clinic_id = my_clinic
          and a.appointment_start >= (p_from::timestamp at time zone tz)
          and a.appointment_start < ((p_to + 1)::timestamp at time zone tz)
    )
    select jsonb_build_object(
        'clinic', (select name from public.clinics where id = my_clinic),
        'total', (select count(*) from base),
        'patients', (select count(distinct patient_id) from base),
        'by_status', coalesce((select jsonb_object_agg(status, n) from (select status, count(*) n from base group by status) s), '{}'::jsonb),
        'daily', coalesce((select jsonb_agg(jsonb_build_object('day', day, 'total', n, 'completed', c, 'cancelled', x, 'no_show', ns) order by day)
            from (select day, count(*) n, count(*) filter (where status = 'completed') c,
                  count(*) filter (where status = 'cancelled') x, count(*) filter (where status = 'no_show') ns
                  from base group by day) s), '[]'::jsonb),
        'cancelled_by', coalesce((select jsonb_object_agg(actor, n) from (
            select coalesce((select ah.new_values->>'actor_role' from public.appointment_history ah
                where ah.appointment_id = b.id and ah.action = 'appointment_cancelled' order by ah.created_at desc limit 1), 'unknown') actor,
                count(*) n from base b where b.status = 'cancelled' group by 1) s), '{}'::jsonb),
        'services', coalesce((select jsonb_agg(jsonb_build_object('name', service, 'total', n, 'completed', c, 'cancelled', x) order by n desc, service)
            from (select service, count(*) n, count(*) filter (where status = 'completed') c,
                  count(*) filter (where status = 'cancelled') x from base group by service) s), '[]'::jsonb),
        'doctors', coalesce((select jsonb_agg(jsonb_build_object('name', doctor, 'total', n, 'completed', c, 'no_show', ns, 'cancelled', x) order by n desc, doctor)
            from (select doctor, count(*) n, count(*) filter (where status = 'completed') c, count(*) filter (where status = 'no_show') ns,
                  count(*) filter (where status = 'cancelled') x from base group by doctor) s), '[]'::jsonb)
    ) into result;
    return result;
end
$$;

-- ---------------------------------------------------------------- clinic profile (not status)
create function public.reception_get_clinic()
returns jsonb language sql stable security definer set search_path = '' as $$
    select jsonb_build_object('code', c.clinic_code, 'name', c.name, 'address', c.address, 'contact_number', c.contact_number,
        'email', c.email, 'operating_hours', c.operating_hours, 'timezone', c.timezone)
    from public.clinics c where c.id = reception_internal.clinic()
$$;

-- Hours changes use the same schedule check as configure_clinic_availability: active schedules must fit the new hours.
create function public.reception_update_clinic(p_name text, p_address text, p_contact text, p_email text, p_hours jsonb)
returns void language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); d uuid; conflict text;
begin
    p_name := reception_internal.clean(p_name, 120);
    p_email := lower(reception_internal.clean(p_email, 254));
    if p_name is null then raise exception 'Enter the clinic name' using errcode = '22023'; end if;
    if p_email is not null and p_email !~ '^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$' then
        raise exception 'Enter a valid email address' using errcode = '22023';
    end if;
    if p_hours is null or not doctor_internal.hours(p_hours) then
        raise exception 'Enter valid opening hours (HH:MM, opening before closing)' using errcode = '22023';
    end if;
    if exists (select 1 from public.clinics where id <> my_clinic and lower(btrim(name)) = lower(p_name)) then
        raise exception 'Another clinic already uses this name' using errcode = '23505';
    end if;
    for d in select distinct a.doctor_id from public.doctor_clinic_assignments a
        join public.clinic_services k on k.id = a.clinic_service_id where k.clinic_id = my_clinic and a.status = 'active' order by 1
    loop
        perform doctor_internal.lock_doctor(d);
    end loop;
    perform 1 from public.clinics where id = my_clinic for update;
    select format('%s (%s), %s-%s', p.full_name, coalesce(s.schedule_date::text, 'weekday ' || s.day_of_week), s.start_time, s.end_time)
    into conflict
    from public.doctor_schedules s join public.doctor_profiles p on p.id = s.doctor_id join public.clinics c on c.id = s.clinic_id
    where s.clinic_id = my_clinic and s.is_active and s.is_working
        and exists (select 1 from public.clinic_services k where k.clinic_id = my_clinic and doctor_internal.eligible_service(s.doctor_id, my_clinic, k.id))
        and (s.schedule_date is null or s.schedule_date >= (clock_timestamp() at time zone c.timezone)::date)
        and not exists (select 1 from jsonb_array_elements(coalesce(p_hours->coalesce(s.day_of_week::int,
            extract(isodow from s.schedule_date)::int)::text, '[]')) h
            where (h->>'start')::time <= s.start_time and (h->>'end')::time >= s.end_time)
    limit 1;
    if conflict is not null then
        raise exception 'A doctor schedule falls outside these hours: %. Ask the doctor to update it first', conflict using errcode = '23514';
    end if;
    update public.clinics set name = p_name, address = reception_internal.clean(p_address, 300),
        contact_number = reception_internal.clean(p_contact, 30), email = p_email, operating_hours = p_hours, updated_at = now()
    where id = my_clinic;
    perform doctor_internal.audit('clinic_profile_updated', 'clinic', my_clinic, array['name','address','contact_number','email','operating_hours']);
end
$$;

-- ---------------------------------------------------------------- grants
do $$
declare f text;
begin
    foreach f in array array[
        'public.assign_clinic_receptionist(uuid,uuid)', 'public.reception_dashboard()',
        'public.reception_list_appointments(date,date,uuid,uuid,text)', 'public.reception_appointment_detail(uuid)',
        'public.reception_reschedule_slots(uuid,date)', 'public.reception_reschedule_appointment(uuid,integer,uuid,text)',
        'public.reception_cancel_appointment(uuid,integer,text)', 'public.reception_mark_no_show(uuid,integer)',
        'public.reception_list_doctors()', 'public.reception_find_doctor(text)', 'public.reception_set_doctor_services(uuid,uuid[])',
        'public.reception_register_doctor(uuid,text,text,text,text[],uuid[])',
        'public.reception_list_leave(text)', 'public.reception_decide_leave(uuid,text,text)',
        'public.reception_schedule(date,date,uuid)',
        'public.submit_support_request(uuid,uuid,text,text,text)', 'public.list_my_support_requests()',
        'public.reception_list_inquiries(text,text)', 'public.reception_inquiry_detail(uuid)',
        'public.reception_reply_inquiry(uuid,text,boolean)', 'public.reception_update_inquiry(uuid,text,boolean)',
        'public.reception_report(date,date)', 'public.reception_get_clinic()',
        'public.reception_update_clinic(text,text,text,text,jsonb)']
    loop
        execute format('revoke all on function %s from public, anon, authenticated', f);
        execute format('grant execute on function %s to authenticated', f);
    end loop;
end
$$;

commit;
