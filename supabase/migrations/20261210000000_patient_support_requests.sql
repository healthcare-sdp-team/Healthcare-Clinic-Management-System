begin;

-- Patient support requests table
create table if not exists public.patient_support_requests (
    id uuid primary key default extensions.gen_random_uuid(),
    patient_id uuid not null references public.patient_profiles(account_id) on delete restrict,
    reference text not null unique,
    request_type text not null check (request_type in ('inquiry', 'complaint', 'feedback', 'appointment_related')),
    subject text not null,
    description text not null,
    clinic_id uuid references public.clinics(id) on delete set null,
    appointment_id uuid references public.appointments(id) on delete set null,
    status text not null default 'submitted' check (status in ('submitted', 'in_review', 'responded', 'resolved', 'closed')),
    response text,
    responded_at timestamptz,
    responded_by uuid references public.user_accounts(id) on delete set null,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);

-- Indexes for common queries
create index if not exists idx_patient_support_requests_patient_id
    on public.patient_support_requests(patient_id, created_at desc);

create index if not exists idx_patient_support_requests_status
    on public.patient_support_requests(status);

create index if not exists idx_patient_support_requests_clinic_id
    on public.patient_support_requests(clinic_id);

create index if not exists idx_patient_support_requests_appointment_id
    on public.patient_support_requests(appointment_id);

-- Enable RLS
alter table public.patient_support_requests enable row level security;

-- Patients can read their own support requests
create policy patient_support_requests_select_own
    on public.patient_support_requests
    for select
    to authenticated
    using (patient_id = (select auth.uid()));

-- Patients can insert their own support requests
create policy patient_support_requests_insert_own
    on public.patient_support_requests
    for insert
    to authenticated
    with check (patient_id = (select auth.uid()));

-- Patients cannot update or delete their support requests (staff-managed)
-- No update/delete policies for patients

-- Function to generate unique reference
create or replace function public.generate_support_request_reference()
returns text
language sql volatile security definer set search_path = '' as $$
    select 'SUP-' || to_char(now(), 'YYYYMMDD') || '-' || upper(substring(extensions.gen_random_uuid()::text from 1 for 8));
$$;

-- RPC function to create support request
create or replace function public.create_patient_support_request(
    p_request_type text,
    p_subject text,
    p_description text,
    p_clinic_id uuid default null,
    p_appointment_id uuid default null
)
returns jsonb
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
    v_reference text;
    v_request public.patient_support_requests;
    v_appointment_patient_id uuid;
begin
    -- Get current patient ID from JWT
    v_patient_id := (select auth.uid());

    -- Validate request type
    if p_request_type not in ('inquiry', 'complaint', 'feedback', 'appointment_related') then
        raise exception 'Invalid request type' using errcode = '22023';
    end if;

    -- Validate subject and description
    if trim(p_subject) = '' or trim(p_description) = '' then
        raise exception 'Subject and description are required' using errcode = '22023';
    end if;

    -- If appointment-related, verify appointment belongs to this patient
    if p_appointment_id is not null then
        select patient_id into v_appointment_patient_id
        from public.appointments
        where id = p_appointment_id;

        if v_appointment_patient_id is null then
            raise exception 'Appointment not found' using errcode = '42501';
        end if;

        if v_appointment_patient_id <> v_patient_id then
            raise exception 'Appointment does not belong to current patient' using errcode = '42501';
        end if;
    end if;

    -- If clinic specified, verify it exists
    if p_clinic_id is not null then
        if not exists (select 1 from public.clinics where id = p_clinic_id) then
            raise exception 'Clinic not found' using errcode = '42501';
        end if;
    end if;

    -- Generate unique reference
    v_reference := public.generate_support_request_reference();

    -- Insert support request
    insert into public.patient_support_requests (
        patient_id, reference, request_type, subject, description,
        clinic_id, appointment_id, status
    ) values (
        v_patient_id, v_reference, p_request_type, trim(p_subject),
        trim(p_description), p_clinic_id, p_appointment_id, 'submitted'
    )
    returning * into v_request;

    -- Return created request
    return jsonb_build_object(
        'id', v_request.id,
        'reference', v_request.reference,
        'request_type', v_request.request_type,
        'subject', v_request.subject,
        'description', v_request.description,
        'clinic_id', v_request.clinic_id,
        'appointment_id', v_request.appointment_id,
        'status', v_request.status,
        'created_at', v_request.created_at
    );
exception
    when unique_violation then
        -- Retry once with new reference if collision
        v_reference := public.generate_support_request_reference();
        insert into public.patient_support_requests (
            patient_id, reference, request_type, subject, description,
            clinic_id, appointment_id, status
        ) values (
            v_patient_id, v_reference, p_request_type, trim(p_subject),
            trim(p_description), p_clinic_id, p_appointment_id, 'submitted'
        )
        returning * into v_request;

        return jsonb_build_object(
            'id', v_request.id,
            'reference', v_request.reference,
            'request_type', v_request.request_type,
            'subject', v_request.subject,
            'description', v_request.description,
            'clinic_id', v_request.clinic_id,
            'appointment_id', v_request.appointment_id,
            'status', v_request.status,
            'created_at', v_request.created_at
        );
end;
$$;

revoke all on function public.create_patient_support_request(text, text, text, uuid, uuid)
    from public, anon, authenticated, service_role;
grant execute on function public.create_patient_support_request(text, text, text, uuid, uuid) to authenticated;

-- RPC function to get patient's support requests with pagination
create or replace function public.get_patient_support_requests(
    p_limit integer default 20,
    p_offset integer default 0,
    p_request_type text default null,
    p_status text default null
)
returns setof public.patient_support_requests
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
begin
    v_patient_id := (select auth.uid());

    return query
    select r.*
    from public.patient_support_requests r
    where r.patient_id = v_patient_id
      and (p_request_type is null or r.request_type = p_request_type)
      and (p_status is null or r.status = p_status)
    order by r.created_at desc
    limit p_limit
    offset p_offset;
end;
$$;

revoke all on function public.get_patient_support_requests(integer, integer, text, text)
    from public, anon, authenticated, service_role;
grant execute on function public.get_patient_support_requests(integer, integer, text, text) to authenticated;

-- RPC function to count patient's support requests
create or replace function public.count_patient_support_requests(
    p_request_type text default null,
    p_status text default null
)
returns integer
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
    v_count integer;
begin
    v_patient_id := (select auth.uid());

    select count(*) into v_count
    from public.patient_support_requests r
    where r.patient_id = v_patient_id
      and (p_request_type is null or r.request_type = p_request_type)
      and (p_status is null or r.status = p_status);

    return v_count;
end;
$$;

revoke all on function public.count_patient_support_requests(text, text)
    from public, anon, authenticated, service_role;
grant execute on function public.count_patient_support_requests(text, text) to authenticated;

-- RPC function to get single support request details
create or replace function public.get_patient_support_request(p_id uuid)
returns jsonb
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
    v_request public.patient_support_requests;
    v_clinic_name text;
    v_appointment_ref text;
begin
    v_patient_id := (select auth.uid());

    select r.* into v_request
    from public.patient_support_requests r
    where r.id = p_id and r.patient_id = v_patient_id;

    if v_request is null then
        return null;
    end if;

    -- Get clinic name if applicable
    if v_request.clinic_id is not null then
        select name into v_clinic_name
        from public.clinics
        where id = v_request.clinic_id;
    end if;

    -- Get appointment reference if applicable
    if v_request.appointment_id is not null then
        select id::text into v_appointment_ref
        from public.appointments
        where id = v_request.appointment_id;
    end if;

    return jsonb_build_object(
        'id', v_request.id,
        'reference', v_request.reference,
        'request_type', v_request.request_type,
        'subject', v_request.subject,
        'description', v_request.description,
        'clinic_id', v_request.clinic_id,
        'clinic_name', v_clinic_name,
        'appointment_id', v_request.appointment_id,
        'appointment_reference', v_appointment_ref,
        'status', v_request.status,
        'response', v_request.response,
        'responded_at', v_request.responded_at,
        'responded_by', v_request.responded_by,
        'created_at', v_request.created_at,
        'updated_at', v_request.updated_at
    );
end;
$$;

revoke all on function public.get_patient_support_request(uuid)
    from public, anon, authenticated, service_role;
grant execute on function public.get_patient_support_request(uuid) to authenticated;

-- Staff RPC functions (for admin/receptionist to manage support requests)
-- These will be granted to staff roles via separate migration if needed

commit;