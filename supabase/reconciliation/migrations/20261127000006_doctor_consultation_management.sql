begin;

create function doctor_internal.list_doctor_consultations(queue text, search_text text, clinic_filter uuid,
    date_filter date, page_number integer)
returns jsonb language sql stable security definer set search_path = '' as $$
    with scoped as materialized (
        select a.id, a.appointment_code, a.appointment_start, a.version, a.clinic_id,
            cl.name as clinic, cl.timezone, p.id as patient_id, p.patient_code, p.full_name as patient,
            c.id as consultation_id, c.consultation_code, c.completed_at,
            case when c.status = 'completed' then 'history'
                 when c.status = 'draft' and a.status = 'in_progress' then 'progress'
                 when c.id is null and a.status = 'confirmed' and a.appointment_start <= statement_timestamp()
                    and not exists (select 1 from public.appointment_reschedule_requests r
                        where r.appointment_id = a.id and r.status = 'pending' and r.expires_at > statement_timestamp())
                 then 'ready' end as bucket
        from public.doctor_profiles d
        join public.appointments a on a.doctor_id = d.id
        join public.clinics cl on cl.id = a.clinic_id
        join public.patient_profiles p on p.id = a.patient_id
        left join public.consultations c on c.appointment_id = a.id
        where d.account_id = auth.uid() and doctor_internal.role() = 'doctor'
    ), matched as materialized (
        select * from scoped
        where bucket = queue and (clinic_filter is null or clinic_id = clinic_filter)
            and (date_filter is null or date_filter = (coalesce(completed_at, appointment_start) at time zone timezone)::date)
            and (nullif(btrim(search_text), '') is null
                or exists (select 1 from unnest(array[patient, patient_code, appointment_code, consultation_code,
                    patient_id::text, id::text, consultation_id::text]) as term(value)
                    where strpos(lower(term.value), lower(left(btrim(search_text), 100))) > 0))
    ), paging as (
        select count(*) as total, least(greatest(coalesce(page_number, 1), 1),
            greatest(1, (count(*) + 9) / 10)) as page from matched
    ), page_rows as (
        select id, appointment_code, appointment_start, version, clinic, timezone,
            patient, patient_code, consultation_code, completed_at
        from matched order by coalesce(completed_at, appointment_start) desc, id
        limit 10 offset (select (page - 1) * 10 from paging)
    )
    select jsonb_build_object(
        'statistics', (select jsonb_build_object(
            'ready', count(*) filter (where bucket = 'ready'),
            'progress', count(*) filter (where bucket = 'progress'),
            'today', count(*) filter (where bucket = 'history' and (completed_at at time zone timezone)::date
                = (statement_timestamp() at time zone timezone)::date),
            'total', count(*) filter (where bucket = 'history')) from scoped),
        'clinics', coalesce((select jsonb_object_agg(clinic_id, clinic)
            from (select distinct clinic_id, clinic from scoped where bucket is not null) options), '{}'::jsonb),
        'rows', coalesce((select jsonb_agg(page_rows order by coalesce(completed_at, appointment_start) desc, id)
            from page_rows), '[]'::jsonb),
        'total', total, 'page', page
    ) from paging
$$;

create function public.list_doctor_consultations(queue text, search_text text, clinic_filter uuid,
    date_filter date, page_number integer)
returns jsonb language sql stable security invoker set search_path = '' as $$
    select doctor_internal.list_doctor_consultations(queue, search_text, clinic_filter, date_filter, page_number)
$$;

revoke all on function doctor_internal.list_doctor_consultations(text,text,uuid,date,integer),
    public.list_doctor_consultations(text,text,uuid,date,integer) from public, anon, authenticated, service_role;
grant execute on function doctor_internal.list_doctor_consultations(text,text,uuid,date,integer),
    public.list_doctor_consultations(text,text,uuid,date,integer) to authenticated;

create function doctor_internal.doctor_consultation_read_context(appointment uuid)
returns jsonb language sql stable security definer set search_path = '' as $$
    select jsonb_build_object(
        'can_start', a.status = 'confirmed' and a.appointment_start <= statement_timestamp()
            and not exists (select 1 from public.consultations c where c.appointment_id = a.id)
            and not exists (select 1 from public.appointment_reschedule_requests r
                where r.appointment_id = a.id and r.status = 'pending' and r.expires_at > statement_timestamp()),
        'history', coalesce((
            select jsonb_agg(visits order by visits.completed_at desc, visits.consultation_code)
            from (
                select c.consultation_code, c.completed_at,
                    case when previous.doctor_id = a.doctor_id then v.doctor_snapshot->>'name' end as doctor,
                    case when previous.doctor_id = a.doctor_id then v.clinic_snapshot->>'name' end as clinic,
                    v.patient_summary, v.medical_advice,
                    case when previous.doctor_id = a.doctor_id then v.follow_up_date end as follow_up_date,
                    case when previous.doctor_id = a.doctor_id then v.symptoms end as symptoms,
                    case when previous.doctor_id = a.doctor_id then v.diagnosis end as diagnosis,
                    coalesce((select jsonb_agg(jsonb_build_object('medicine_name', p.medicine_name,
                        'dosage', p.dosage, 'frequency', p.frequency, 'duration', p.duration,
                        'instructions', p.instructions) order by p.display_order)
                        from public.prescription_items p where p.consultation_version_id = v.id), '[]'::jsonb) prescriptions
                from public.appointments previous
                join public.consultations c on c.appointment_id = previous.id and c.status = 'completed'
                join lateral (select cv.* from public.consultation_versions cv
                    where cv.consultation_id = c.id and cv.status = 'published'
                    order by cv.version_number desc limit 1) v on true
                where previous.patient_id = a.patient_id and previous.appointment_start < a.appointment_start
                    and (previous.doctor_id = a.doctor_id or a.status in ('confirmed','in_progress'))
                order by c.completed_at desc, c.consultation_code limit 20
            ) visits
        ), '[]'::jsonb)
    )
    from public.appointments a
    where a.id = appointment and doctor_internal.owns_doctor(a.doctor_id)
$$;

create function public.doctor_consultation_read_context(appointment uuid)
returns jsonb language sql stable security invoker set search_path = '' as $$
    select doctor_internal.doctor_consultation_read_context(appointment)
$$;

revoke all on function doctor_internal.doctor_consultation_read_context(uuid),
    public.doctor_consultation_read_context(uuid) from public, anon, authenticated, service_role;
grant execute on function doctor_internal.doctor_consultation_read_context(uuid),
    public.doctor_consultation_read_context(uuid) to authenticated;

create or replace function public.save_doctor_consultation_draft(version_id uuid, expected_updated_at timestamptz,
    symptoms text, diagnosis text, clinical_notes text, patient_summary text, medical_advice text, follow_up_date date,
    prescriptions jsonb) returns timestamptz
language plpgsql security definer set search_path = '' as $$
declare doctor uuid; v public.consultation_versions; c public.consultations; appointment_status text; item jsonb; item_order integer := 0;
begin
    doctor := doctor_internal.consultation_doctor(version_id);
    if not coalesce(doctor_internal.owns_doctor(doctor),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(doctor);
    select * into v from public.consultation_versions where id = version_id for update;
    select * into c from public.consultations where id = v.consultation_id;
    select status into appointment_status from public.appointments where id = c.appointment_id;
    if (v.version_number = 1 and (c.status <> 'draft' or appointment_status <> 'in_progress'))
        or (v.version_number > 1 and (c.status <> 'completed' or appointment_status <> 'completed')) then
        raise exception 'Consultation status has changed' using errcode = '40001';
    end if;
    if greatest(char_length(symptoms), char_length(diagnosis), char_length(clinical_notes),
        char_length(patient_summary), char_length(medical_advice)) > 8000 then
        raise exception 'Consultation text is too long' using errcode = '22023';
    end if;
    if v.status is distinct from 'draft' or v.updated_at is distinct from expected_updated_at then
        raise exception 'Draft unavailable or stale' using errcode = '40001'; end if;
    if jsonb_typeof(prescriptions) is distinct from 'array' then raise exception 'Invalid prescriptions' using errcode = '22023'; end if;
    if jsonb_array_length(prescriptions) > 30 then
        raise exception 'Too many prescription items' using errcode = '22023';
    end if;
    delete from public.prescription_items where consultation_version_id = version_id;
    for item in select value from jsonb_array_elements(prescriptions) loop
        if jsonb_typeof(item) <> 'object' or item - 'medicine_name' - 'dosage' - 'frequency' - 'duration' - 'instructions' <> '{}'
            or jsonb_typeof(item->'medicine_name') is distinct from 'string'
            or exists (select 1 from jsonb_each(item) x where jsonb_typeof(x.value) not in ('string','null')) then
            raise exception 'Invalid prescription item' using errcode = '22023'; end if;
        if nullif(btrim(item->>'medicine_name', E' \t\r\n'), '') is null
            or nullif(btrim(item->>'dosage', E' \t\r\n'), '') is null
            or nullif(btrim(item->>'frequency', E' \t\r\n'), '') is null
            or greatest(char_length(item->>'medicine_name'), char_length(item->>'dosage'),
                char_length(item->>'frequency'), char_length(item->>'duration')) > 200
            or char_length(item->>'instructions') > 1000 then
            raise exception 'Invalid prescription item' using errcode = '22023';
        end if;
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
    if coalesce(v.symptoms, '') !~ '[^[:space:]]' or coalesce(v.diagnosis, '') !~ '[^[:space:]]' then
        raise exception 'Symptoms and diagnosis are required' using errcode = '22023';
    end if;
    update public.consultation_versions set status = 'published',published_at = publication_time where id = version_id;
    if v.version_number = 1 then
        update public.consultations set status = 'completed',completed_at = publication_time where id = c.id;
        update public.appointments set status = 'completed',completed_at = publication_time,version = version + 1
        where id = previous.id returning * into a;
        perform doctor_internal.appointment_event(a,previous,'appointment_completed');
    else
        begin
            select account_id into recipient from public.patient_profiles where id = previous.patient_id;
            perform doctor_internal.notify(recipient,'consultation_version:' || v.id,'consultation_amended',
                'Consultation summary updated','A revised consultation summary is available.','consultation',c.id);
        exception when others then
            raise log 'Consultation amendment notification failed. SQLSTATE %', SQLSTATE;
        end;
    end if;
    perform doctor_internal.audit(case when v.version_number = 1 then 'consultation_completed' else 'consultation_amended' end,
        'consultation_version',version_id);
end
$$;

create or replace function public.amend_doctor_consultation(consultation uuid, expected_version integer, reason text)
returns uuid language plpgsql security definer set search_path = '' as $$
declare c public.consultations; a public.appointments; previous public.consultation_versions; draft uuid;
begin
    select * into c from public.consultations where id = consultation;
    select * into a from public.appointments where id = c.appointment_id;
    if not coalesce(doctor_internal.owns_doctor(a.doctor_id),false) then raise exception 'Access denied' using errcode = '42501'; end if;
    perform doctor_internal.lock_doctor(a.doctor_id);
    select * into c from public.consultations where id = consultation for update;
    select * into previous from public.consultation_versions where consultation_id = consultation
        order by version_number desc limit 1 for update;
    select * into a from public.appointments where id = c.appointment_id for update;
    if not coalesce(doctor_internal.owns_doctor(a.doctor_id),false) then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    reason := regexp_replace(reason, '^[[:space:]]+|[[:space:]]+$', '', 'g');
    if a.status <> 'completed' or c.status <> 'completed' or previous.status is distinct from 'published'
        or previous.version_number is distinct from expected_version or nullif(reason,'') is null or char_length(reason) > 500 then
        raise exception 'Amendment unavailable, stale or reason missing' using errcode = '22023';
    end if;
    draft := doctor_internal.new_consultation_version(c,a,previous,reason);
    update public.consultation_versions
    set doctor_snapshot = previous.doctor_snapshot, clinic_snapshot = previous.clinic_snapshot
    where id = draft;
    perform doctor_internal.audit('consultation_amendment_drafted','consultation_version',draft);
    return draft;
end
$$;

commit;
