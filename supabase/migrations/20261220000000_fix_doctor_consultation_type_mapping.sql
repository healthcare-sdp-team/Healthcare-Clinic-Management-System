-- FIX01: Preserve the Doctor RPC contracts while reading saved consultation types.
begin;

create or replace function public.list_doctor_appointments(
    search_text text default null, status_filter text default null, clinic_filter uuid default null,
    type_filter uuid default null, date_filter date default null, calendar_month date default null,
    sort_key text default 'date', descending boolean default true, page_number integer default 1,
    page_size integer default 10, summary_only boolean default false
) returns jsonb language sql stable security definer set search_path = '' as $$
    with own as materialized (
        select id from public.doctor_profiles where account_id = auth.uid() and doctor_internal.role() = 'doctor'
    ), scoped as materialized (
        select a.id, a.appointment_code, a.appointment_start, a.appointment_end, a.status, a.version,
            c.id as clinic_id, c.name as clinic, c.timezone, a.consultation_type_id as type_id,
            coalesce(a.consultation_type_name, 'Not recorded') as consultation_type,
            p.full_name as patient, (a.appointment_start at time zone c.timezone)::date as date,
            a.appointment_start <= statement_timestamp() - doctor_internal.appointment_no_show_grace() as grace_elapsed,
            exists (select 1 from public.consultations cv where cv.appointment_id = a.id) as has_consultation
        from own join public.appointments a on a.doctor_id = own.id
        join public.clinics c on c.id = a.clinic_id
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
        'types', coalesce((select jsonb_object_agg(options.type_id, ct.name)
            from (select distinct type_id from scoped where not summary_only and type_id is not null) options
            join public.consultation_types ct on ct.id = options.type_id), '{}'::jsonb),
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

create or replace function public.get_doctor_appointment_details(appointment uuid)
returns jsonb language sql stable security definer set search_path = '' as $$
    select jsonb_build_object(
        'id', a.id, 'appointment_code', a.appointment_code, 'status', a.status, 'version', a.version,
        'appointment_start', a.appointment_start, 'appointment_end', a.appointment_end,
        'clinic', c.name, 'timezone', c.timezone, 'consultation_type', coalesce(a.consultation_type_name, 'Not recorded'), 'patient', p.full_name,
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
    join public.patient_profiles p on p.id = a.patient_id
    join public.user_accounts creator on creator.id = a.created_by
    where a.id = appointment and doctor_internal.owns_doctor(a.doctor_id)
$$;

commit;
