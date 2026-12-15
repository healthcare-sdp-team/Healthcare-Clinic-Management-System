begin;

create function doctor_internal.appointment_no_show_grace() returns interval
language sql stable set search_path = '' as $$
    select greatest(interval '0 seconds',
        coalesce(nullif(current_setting('app.appointment_no_show_grace', true), '')::interval, interval '15 minutes'))
$$;
revoke all on function doctor_internal.appointment_no_show_grace() from public, anon, authenticated;

create function public.list_doctor_appointments(
    search_text text default null, status_filter text default null, clinic_filter uuid default null,
    type_filter uuid default null, date_filter date default null, calendar_month date default null,
    sort_key text default 'date', descending boolean default true, page_number integer default 1,
    page_size integer default 10, summary_only boolean default false
) returns jsonb language sql stable security definer set search_path = '' as $$
    with own as materialized (
        select id from public.doctor_profiles where account_id = auth.uid() and doctor_internal.role() = 'doctor'
    ), scoped as materialized (
        select a.id, a.appointment_code, a.appointment_start, a.appointment_end, a.status, a.version,
            c.id as clinic_id, c.name as clinic, c.timezone, s.id as type_id, s.name as consultation_type,
            p.full_name as patient, (a.appointment_start at time zone c.timezone)::date as date,
            a.appointment_start <= statement_timestamp() - doctor_internal.appointment_no_show_grace() as grace_elapsed,
            exists (select 1 from public.consultations cv where cv.appointment_id = a.id) as has_consultation
        from own join public.appointments a on a.doctor_id = own.id
        join public.clinics c on c.id = a.clinic_id
        join public.clinic_services cs on cs.id = a.clinic_service_id
        join public.healthcare_services s on s.id = cs.service_id
        join public.patient_profiles p on p.id = a.patient_id
    ), matched as materialized (
        select * from scoped
        where not summary_only
          and (nullif(btrim(search_text), '') is null
            or strpos(lower(appointment_code), lower(left(btrim(search_text), 100))) > 0
            or strpos(lower(patient), lower(left(btrim(search_text), 100))) > 0
            or id::text = lower(btrim(search_text)))
          and (status_filter is null or status = status_filter)
          and (clinic_filter is null or clinic_id = clinic_filter)
          and (type_filter is null or type_id = type_filter)
    ), days as materialized (
        select * from matched where date_filter is null or date = date_filter
    ), paging as (
        select count(*) as total, greatest(1, least(coalesce(page_size, 10), 50)) as size from days
    ), bounds as (
        select *, least(greatest(1, coalesce(page_number, 1)), greatest(1, (total + size - 1) / size)) as page
        from paging
    ), result as (
        select days.* from days
        order by
            case when sort_key = 'code' and not descending then appointment_code end,
            case when sort_key = 'code' and descending then appointment_code end desc,
            case when sort_key = 'patient' and not descending then lower(patient) end,
            case when sort_key = 'patient' and descending then lower(patient) end desc,
            case when not descending then date end,
            case when not descending then appointment_start end,
            date desc, appointment_start desc, id
        limit (select size from bounds) offset (select (page - 1) * size from bounds)
    )
    select jsonb_build_object(
        'statistics', (select jsonb_build_object(
            'today', count(*) filter (where date = (statement_timestamp() at time zone timezone)::date),
            'pending', count(*) filter (where status = 'pending'),
            'confirmed', count(*) filter (where status = 'confirmed'),
            'in_progress', count(*) filter (where status = 'in_progress'),
            'completed', count(*) filter (where status = 'completed'),
            'cancelled', count(*) filter (where status = 'cancelled'),
            'no_show', count(*) filter (where status = 'no_show')) from scoped),
        'clinics', coalesce((select jsonb_object_agg(clinic_id, clinic) from
            (select distinct clinic_id, clinic from scoped where not summary_only) options), '{}'::jsonb),
        'types', coalesce((select jsonb_object_agg(type_id, consultation_type) from
            (select distinct type_id, consultation_type from scoped where not summary_only) options), '{}'::jsonb),
        'rows', coalesce((select jsonb_agg(to_jsonb(result)) from result), '[]'::jsonb),
        'calendar', coalesce((select jsonb_agg(to_jsonb(events) order by events.date, events.status) from (
            select date, status, count(*) as count from matched
            where date >= date_trunc('month', calendar_month::timestamp)::date - 6
                and date < (date_trunc('month', calendar_month::timestamp) + interval '1 month')::date + 7
            group by date, status
        ) events), '[]'::jsonb),
        'total', total, 'page', page, 'page_size', size
    ) from bounds
$$;

create function public.get_doctor_appointment_details(appointment uuid)
returns jsonb language sql stable security definer set search_path = '' as $$
    select jsonb_build_object(
        'id', a.id, 'appointment_code', a.appointment_code, 'status', a.status, 'version', a.version,
        'appointment_start', a.appointment_start, 'appointment_end', a.appointment_end,
        'clinic', c.name, 'timezone', c.timezone, 'consultation_type', s.name, 'patient', p.full_name,
        'patient_code', p.patient_code, 'date_of_birth', p.date_of_birth, 'gender', p.gender,
        'contact_number', p.contact_number, 'booking_source', creator.role, 'created_at', a.created_at,
        'booking_reason', a.booking_reason, 'cancellation_reason', a.cancellation_reason,
        'grace_elapsed', a.appointment_start <= statement_timestamp() - doctor_internal.appointment_no_show_grace(),
        'has_consultation', exists (select 1 from public.consultations cv where cv.appointment_id = a.id),
        'consultation_code', (select cv.consultation_code from public.consultations cv where cv.appointment_id = a.id),
        'history', coalesce((select jsonb_agg(jsonb_build_object('action', h.action, 'at', h.created_at,
            'actor', h.changed_by, 'by_me', h.changed_by = auth.uid(), 'role', coalesce(h.new_values->>'actor_role', actor.role),
            'previous', h.old_values->>'status', 'status', h.new_values->>'status', 'reason', h.reason)
            order by h.created_at desc, h.id) from public.appointment_history h
            join public.user_accounts actor on actor.id = h.changed_by
            where h.appointment_id = a.id), '[]'::jsonb)
    )
    from public.appointments a
    join public.clinics c on c.id = a.clinic_id
    join public.clinic_services cs on cs.id = a.clinic_service_id
    join public.healthcare_services s on s.id = cs.service_id
    join public.patient_profiles p on p.id = a.patient_id
    join public.user_accounts creator on creator.id = a.created_by
    where a.id = appointment and doctor_internal.owns_doctor(a.doctor_id)
$$;

revoke all on function public.list_doctor_appointments(text,text,uuid,uuid,date,date,text,boolean,integer,integer,boolean),
    public.get_doctor_appointment_details(uuid) from public, anon, authenticated, service_role;
grant execute on function public.list_doctor_appointments(text,text,uuid,uuid,date,date,text,boolean,integer,integer,boolean),
    public.get_doctor_appointment_details(uuid) to authenticated;

create or replace function doctor_internal.appointment_event(a public.appointments, previous public.appointments, kind text, note text default null)
returns void language plpgsql set search_path = '' as $$
declare recipient uuid; doctor_account uuid;
begin
    insert into public.appointment_history(appointment_id,action,old_values,new_values,reason,changed_by,created_at)
    values(a.id,kind,case when previous.id is not null then
        jsonb_build_object('status',previous.status,'slot_id',previous.slot_id,'version',previous.version) end,
        jsonb_build_object('status',a.status,'slot_id',a.slot_id,'version',a.version,'actor_role',doctor_internal.role()),
        note,auth.uid(),clock_timestamp());
    perform doctor_internal.audit(kind,'appointment',a.id,array['status','slot_id','version']);

    if kind in ('appointment_confirmed','appointment_cancelled') then
        begin
            select account_id into recipient from public.patient_profiles where id = a.patient_id;
            perform doctor_internal.notify(recipient,'appointment:' || a.id || ':' || a.version,kind,
                case when kind = 'appointment_confirmed' then 'Appointment confirmed' else 'Appointment cancelled' end,
                'Appointment ' || a.appointment_code || case when kind = 'appointment_confirmed'
                    then ' has been confirmed.' else ' has been cancelled.' end,'appointment',a.id);
        exception when others then
            raise log 'Patient appointment notification failed. SQLSTATE %', SQLSTATE;
        end;
    end if;
    if kind in ('appointment_created','appointment_cancelled') then
        begin
            select account_id into doctor_account from public.doctor_profiles where id = a.doctor_id;
            perform doctor_internal.notify(doctor_account,'appointment:' || a.id || ':' || a.version,kind,
                'Appointment update','An assigned appointment has been updated.','appointment',a.id);
        exception when others then
            raise log 'Doctor appointment notification failed. SQLSTATE %', SQLSTATE;
        end;
    end if;
end
$$;

create or replace function public.change_doctor_appointment_status(appointment uuid, expected_version integer, next_status text, reason text default null)
returns integer language plpgsql security definer set search_path = '' as $$
declare old_a public.appointments; a public.appointments; r public.appointment_reschedule_requests; changed_at timestamptz;
begin
    select * into old_a from public.appointments where id = appointment;
    if not coalesce(doctor_internal.owns_doctor(old_a.doctor_id),false) then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    perform doctor_internal.lock_doctor(old_a.doctor_id);
    select * into old_a from public.appointments where id = appointment for update;
    if not coalesce(doctor_internal.owns_doctor(old_a.doctor_id),false) then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    if old_a.version is distinct from expected_version then
        raise exception 'Appointment has changed' using errcode = '40001';
    end if;

    if next_status = 'cancelled' then
        perform 1 from public.appointment_slots where id = old_a.slot_id and status = 'booked' for update;
        if not found then
            raise exception 'Appointment slot has changed' using errcode = '40001';
        end if;
    end if;
    changed_at := clock_timestamp();
    reason := regexp_replace(reason, '^[[:space:]]+|[[:space:]]+$', '', 'g');
    if next_status is null or not (
        (old_a.status = 'pending' and next_status in ('confirmed','cancelled')) or
        (old_a.status = 'confirmed' and next_status in ('cancelled','no_show'))
    ) then
        raise exception 'Invalid appointment action' using errcode = '22023';
    end if;
    if next_status = 'cancelled' and (changed_at >= old_a.appointment_start
        or nullif(reason, '') is null or char_length(reason) > 500) then
        raise exception 'Appointment can only be cancelled before its start with a reason of up to 500 characters'
            using errcode = '22023';
    end if;
    if next_status = 'no_show' and (changed_at < old_a.appointment_start + doctor_internal.appointment_no_show_grace()
        or exists (select 1 from public.consultations c where c.appointment_id = appointment)) then
        raise exception 'Appointment is not eligible for no-show' using errcode = '22023';
    end if;

    perform doctor_internal.expire_doctor_requests(old_a.doctor_id, appointment);
    if next_status in ('cancelled','no_show') then
        select * into r from public.appointment_reschedule_requests where appointment_id = appointment and status = 'pending' for update;
        if found then perform doctor_internal.close_reschedule(r,'cancelled',auth.uid()); end if;
    end if;
    update public.appointments set status = next_status, version = version + 1,
        confirmed_at = case when next_status = 'confirmed' then changed_at else confirmed_at end,
        cancelled_at = case when next_status = 'cancelled' then changed_at end,
        cancellation_reason = case when next_status = 'cancelled' then reason end
    where id = appointment returning * into a;
    if next_status = 'cancelled' then perform doctor_internal.release_slot(a.slot_id,'booked'); end if;
    perform doctor_internal.appointment_event(a,old_a,'appointment_' || next_status,a.cancellation_reason);
    return a.version;
end
$$;

commit;
