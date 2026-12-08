begin;

-- The search-enabled versions accept the previous named arguments via defaults.
-- RESTRICT is intentional: an unexpected database dependency must stop the migration.
drop function public.get_patient_support_requests(integer, integer, text, text) restrict;
drop function public.count_patient_support_requests(text, text) restrict;

-- Support writes go through the RPC so its ownership and validation checks apply.
drop policy patient_support_requests_insert_own on public.patient_support_requests;
revoke select, insert, update, delete on public.patient_support_requests from public, anon, authenticated;

alter table public.patient_support_requests add column submission_id uuid;
create unique index patient_support_submission_once
    on public.patient_support_requests(patient_id, submission_id);

create function patient_internal.require_support_patient()
returns uuid
language plpgsql stable set search_path = '' as $$
declare
    account_id uuid := auth.uid();
begin
    if auth.jwt() ->> 'role' is distinct from 'authenticated'
       or not public.has_application_access()
       or not exists (
           select 1 from public.user_accounts u
           join public.patient_profiles p on p.account_id = u.id
           where u.id = account_id and u.role = 'patient'
       )
       or not exists (
           select 1 from auth.sessions s where s.user_id = account_id
             and s.id = case
                 when pg_catalog.pg_input_is_valid(auth.jwt() ->> 'session_id', 'uuid')
                 then (auth.jwt() ->> 'session_id')::uuid
             end
             and (s.not_after is null or s.not_after > statement_timestamp())
       ) then
        raise exception 'Patient access required' using errcode = '42501';
    end if;
    return account_id;
end;
$$;
revoke all on function patient_internal.require_support_patient() from public, anon, authenticated, service_role;

-- Preserve the named API, including old calls that omit the new optional ID.
drop function public.create_patient_support_request(text, text, text, uuid, uuid) restrict;
create function public.create_patient_support_request(
    p_request_type text, p_subject text, p_description text,
    p_clinic_id uuid default null, p_appointment_id uuid default null,
    p_submission_id uuid default null
)
returns jsonb
language plpgsql volatile security definer set search_path = '' as $$
declare
    patient_account uuid := patient_internal.require_support_patient();
    subject_text text := regexp_replace(p_subject, '^[[:space:]]+|[[:space:]]+$', '', 'g');
    description_text text := regexp_replace(p_description, '^[[:space:]]+|[[:space:]]+$', '', 'g');
    appointment_clinic uuid;
    request_row public.patient_support_requests;
begin
    if p_request_type is null or p_request_type not in ('inquiry', 'complaint', 'feedback', 'appointment_related')
       or subject_text is null or char_length(subject_text) not between 1 and 200
       or description_text is null or char_length(description_text) not between 1 and 5000 then
        raise exception 'Invalid support request fields' using errcode = '22023';
    end if;

    if p_appointment_id is not null then
        select a.clinic_id into appointment_clinic
        from public.appointments a
        join public.patient_profiles p on p.id = a.patient_id
        where a.id = p_appointment_id and p.account_id = patient_account
        for share of a;
        if not found then
            raise exception 'Invalid appointment reference' using errcode = '42501';
        end if;
        if p_clinic_id is not null and p_clinic_id <> appointment_clinic then
            raise exception 'Clinic must match the appointment' using errcode = '22023';
        end if;
        p_clinic_id := appointment_clinic;
    elsif p_clinic_id is not null and not exists (
        select 1 from public.clinics c where c.id = p_clinic_id and c.status = 'active'
    ) then
        raise exception 'Invalid clinic reference' using errcode = '22023';
    end if;

    for attempt in 1..3 loop
        insert into public.patient_support_requests
            (patient_id, reference, request_type, subject, description, clinic_id, appointment_id, submission_id)
        values (patient_account, public.generate_support_request_reference(), p_request_type,
                subject_text, description_text, p_clinic_id, p_appointment_id, p_submission_id)
        on conflict do nothing
        returning * into request_row;
        exit when found;

        select r.* into request_row from public.patient_support_requests r
        where r.patient_id = patient_account and r.submission_id = p_submission_id;
        if found then
            if row(request_row.request_type, request_row.subject, request_row.description,
                   request_row.clinic_id, request_row.appointment_id)
                 is distinct from row(p_request_type, subject_text, description_text, p_clinic_id, p_appointment_id) then
                raise exception 'Submission ID was already used' using errcode = '23505';
            end if;
            exit;
        end if;
        -- The only remaining conflict is a generated reference collision.
    end loop;

    if request_row.id is null then
        raise exception 'Unable to generate a support request reference' using errcode = '23505';
    end if;

    return jsonb_build_object('id', request_row.id, 'reference', request_row.reference,
        'request_type', request_row.request_type, 'subject', request_row.subject,
        'description', request_row.description, 'clinic_id', request_row.clinic_id,
        'appointment_id', request_row.appointment_id, 'status', request_row.status,
        'created_at', request_row.created_at);
end;
$$;

create function patient_internal.match_support_requests(
    patient_account uuid, request_type_filter text, status_filter text, search_term text
)
returns setof public.patient_support_requests
language sql stable set search_path = '' as $$
    select r.* from public.patient_support_requests r
    cross join lateral (
        select '%' || replace(replace(replace(left(search_term, 100), '!', '!!'), '%', '!%'), '_', '!_') || '%' as pattern
    ) s
    where r.patient_id = patient_account
      and (request_type_filter is null or r.request_type = request_type_filter)
      and (status_filter is null or r.status = status_filter)
      and (search_term is null or r.reference ilike s.pattern escape '!'
           or r.subject ilike s.pattern escape '!' or r.description ilike s.pattern escape '!');
$$;
revoke all on function patient_internal.match_support_requests(uuid, text, text, text) from public, anon, authenticated, service_role;

create or replace function public.get_patient_support_requests(
    p_limit integer default 20, p_offset integer default 0, p_request_type text default null,
    p_status text default null, p_search text default null
)
returns setof public.patient_support_requests
language plpgsql stable security definer set search_path = '' as $$
declare
    patient_account uuid := patient_internal.require_support_patient();
begin
    return query select r.*
    from patient_internal.match_support_requests(patient_account, p_request_type, p_status, p_search) r
    order by r.created_at desc, r.id desc
    limit least(50, greatest(1, coalesce(p_limit, 20)))
    offset greatest(0, coalesce(p_offset, 0));
end;
$$;

create or replace function public.count_patient_support_requests(
    p_request_type text default null, p_status text default null, p_search text default null
)
returns integer
language plpgsql stable security definer set search_path = '' as $$
declare
    patient_account uuid := patient_internal.require_support_patient();
begin
    return (select count(*)::integer
        from patient_internal.match_support_requests(patient_account, p_request_type, p_status, p_search));
end;
$$;

create or replace function public.get_patient_support_request(p_id uuid)
returns jsonb
language plpgsql stable security definer set search_path = '' as $$
declare
    patient_account uuid := patient_internal.require_support_patient();
begin
    return (
        select jsonb_build_object('id', r.id, 'reference', r.reference, 'request_type', r.request_type,
            'subject', r.subject, 'description', r.description, 'clinic_id', r.clinic_id, 'clinic_name', c.name,
            'appointment_id', r.appointment_id, 'appointment_reference', a.appointment_code,
            'status', r.status, 'response', r.response, 'responded_at', r.responded_at,
            'responded_by', r.responded_by, 'created_at', r.created_at, 'updated_at', r.updated_at)
        from public.patient_support_requests r
        left join public.clinics c on c.id = r.clinic_id
        left join public.patient_profiles p on p.account_id = patient_account
        left join public.appointments a on a.id = r.appointment_id and a.patient_id = p.id
        where r.id = p_id and r.patient_id = patient_account
    );
end;
$$;

revoke all on function public.create_patient_support_request(text, text, text, uuid, uuid, uuid)
    from public, anon, authenticated, service_role;
grant execute on function public.create_patient_support_request(text, text, text, uuid, uuid, uuid) to authenticated;

commit;
