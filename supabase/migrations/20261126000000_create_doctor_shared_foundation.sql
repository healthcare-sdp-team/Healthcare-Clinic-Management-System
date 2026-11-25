begin;

create schema doctor_internal;
revoke all on schema doctor_internal from public;
grant usage on schema doctor_internal to authenticated;
create extension if not exists btree_gist with schema extensions;
set local search_path = public, extensions, pg_catalog;

create function doctor_internal.role() returns text
language sql stable security definer set search_path = '' as $$
    select role from public.user_accounts
    where id = auth.uid() and public.has_application_access()
$$;

create function doctor_internal.touch() returns trigger
language plpgsql set search_path = '' as $$
begin
    new.updated_at := clock_timestamp();
    return new;
end
$$;

create function doctor_internal.immutable() returns trigger
language plpgsql set search_path = '' as $$
begin
    raise exception 'Historical record is immutable' using errcode = '23514';
end
$$;

create function doctor_internal.code(prefix text, sequence_name regclass) returns text
language sql volatile set search_path = '' as $$
    select prefix || lpad(value, greatest(3, length(value)), '0')
    from (select nextval(sequence_name)::text as value) n
$$;

create sequence doctor_internal.doctor_codes;
create sequence doctor_internal.patient_codes;
create sequence doctor_internal.clinic_codes;
create sequence doctor_internal.service_codes;
create sequence doctor_internal.appointment_codes;
create sequence doctor_internal.consultation_codes;

create function doctor_internal.text_list(items text[]) returns boolean
language sql immutable set search_path = '' as $$
    select coalesce(array_ndims(items), 1) = 1
       and not exists (select 1 from unnest(items) x where x is null or btrim(x) = '')
       and cardinality(items) = (select count(distinct lower(btrim(x))) from unnest(items) x)
$$;

-- A time interval list uses 24-hour HH:MM strings and excludes overlap.
create function doctor_internal.periods(items jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
declare entry jsonb; spans int4range[] := '{}'; span int4range; a int; b int;
begin
    if jsonb_typeof(items) is distinct from 'array' then return false; end if;
    for entry in select value from jsonb_array_elements(items) loop
        if jsonb_typeof(entry) <> 'object' then return false; end if;
        if entry - 'start' - 'end' <> '{}' or jsonb_typeof(entry->'start') is distinct from 'string'
           or jsonb_typeof(entry->'end') is distinct from 'string'
           or (entry->>'start') !~ '^([01][0-9]|2[0-3]):[0-5][0-9]$'
           or (entry->>'end') !~ '^([01][0-9]|2[0-3]):[0-5][0-9]$' then return false; end if;
        a := extract(epoch from (entry->>'start')::time)::int / 60;
        b := extract(epoch from (entry->>'end')::time)::int / 60;
        if a >= b then return false; end if;
        span := int4range(a,b);
        if exists (select 1 from unnest(spans) s where s && span) then return false; end if;
        spans := array_append(spans, span);
    end loop;
    return true;
end
$$;

create function doctor_internal.hours(items jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
declare entry record;
begin
    if jsonb_typeof(items) is distinct from 'object' then return false; end if;
    for entry in select * from jsonb_each(items) loop
        if entry.key !~ '^[1-7]$' or not doctor_internal.periods(entry.value) then return false; end if;
    end loop;
    return true;
end
$$;

create function doctor_internal.qualifications(items jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
declare entry jsonb;
begin
    if jsonb_typeof(items) is distinct from 'array' then return false; end if;
    for entry in select value from jsonb_array_elements(items) loop
        if jsonb_typeof(entry) <> 'object' then return false; end if;
        if entry - 'title' - 'institution' <> '{}'
           or jsonb_typeof(entry->'title') is distinct from 'string'
           or jsonb_typeof(entry->'institution') is distinct from 'string'
           or btrim(entry->>'title') = '' or btrim(entry->>'institution') = '' then return false; end if;
    end loop;
    return jsonb_array_length(items) = (select count(distinct value) from jsonb_array_elements(items));
end
$$;

create function doctor_internal.documents(items jsonb) returns boolean
language plpgsql immutable set search_path = '' as $$
declare entry jsonb;
begin
    if jsonb_typeof(items) is distinct from 'array' then return false; end if;
    for entry in select value from jsonb_array_elements(items) loop
        if jsonb_typeof(entry) <> 'object' then return false; end if;
        if entry - 'path' - 'mime_type' - 'size_bytes' <> '{}'
           or jsonb_typeof(entry->'path') is distinct from 'string'
           or (entry->>'path') !~ '^[0-9a-f-]{36}/[0-9a-f-]{36}$'
           or jsonb_typeof(entry->'mime_type') is distinct from 'string' or btrim(entry->>'mime_type') = ''
           or jsonb_typeof(entry->'size_bytes') is distinct from 'number'
           or (entry->>'size_bytes') !~ '^[1-9][0-9]{0,17}$' then return false; end if;
    end loop;
    return jsonb_array_length(items) = (select count(distinct value->>'path') from jsonb_array_elements(items));
end
$$;

create table public.doctor_profiles (
    id uuid primary key default gen_random_uuid(),
    account_id uuid not null unique references public.user_accounts(id),
    doctor_code text not null unique default doctor_internal.code('DOC', 'doctor_internal.doctor_codes'),
    full_name text not null check (btrim(full_name) <> ''),
    contact_number text,
    registration_number text not null unique check (btrim(registration_number) <> ''),
    designation text,
    specialisations text[] not null default '{}' check (doctor_internal.text_list(specialisations)),
    qualifications jsonb not null default '[]' check (doctor_internal.qualifications(qualifications)),
    languages text[] not null default '{}' check (doctor_internal.text_list(languages)),
    biography text,
    profile_picture_path text check (profile_picture_path ~ ('^' || account_id::text || '/[0-9a-f-]{36}$')),
    is_public boolean not null default false,
    version integer not null default 1 check (version > 0),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);

create table public.profile_correction_requests (
    id uuid primary key default gen_random_uuid(),
    doctor_id uuid not null references public.doctor_profiles(id),
    field_name text not null check (btrim(field_name) <> ''),
    current_value jsonb not null,
    proposed_value jsonb not null check (proposed_value <> 'null'::jsonb),
    reason text not null check (btrim(reason) <> ''),
    supporting_documents jsonb not null default '[]' check (doctor_internal.documents(supporting_documents)),
    status text not null default 'pending' check (status in ('pending','approved','rejected')),
    expected_version integer not null check (expected_version > 0),
    reviewed_by uuid references public.user_accounts(id),
    review_notes text,
    reviewed_at timestamptz,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    check ((status = 'pending' and reviewed_by is null and reviewed_at is null and review_notes is null)
        or (status <> 'pending' and reviewed_by is not null and reviewed_at is not null))
);
create unique index correction_pending on public.profile_correction_requests(doctor_id, field_name) where status = 'pending';
create index correction_history on public.profile_correction_requests(doctor_id, created_at desc);

create table public.clinics (
    id uuid primary key default gen_random_uuid(),
    clinic_code text not null unique default doctor_internal.code('CLN', 'doctor_internal.clinic_codes'),
    name text not null check (btrim(name) <> ''),
    address text,
    contact_number text,
    email text,
    operating_hours jsonb not null default '{}' check (doctor_internal.hours(operating_hours)),
    timezone text not null default 'Asia/Colombo',
    status text not null default 'active' check (status in ('active','inactive')),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);

create table public.healthcare_services (
    id uuid primary key default gen_random_uuid(),
    service_code text not null unique default doctor_internal.code('SRV', 'doctor_internal.service_codes'),
    name text not null check (btrim(name) <> ''),
    description text,
    status text not null default 'active' check (status in ('active','inactive')),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);

create table public.clinic_services (
    id uuid primary key default gen_random_uuid(),
    clinic_id uuid not null references public.clinics(id),
    service_id uuid not null references public.healthcare_services(id),
    status text not null default 'active' check (status in ('active','inactive')),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    unique (clinic_id, service_id),
    unique (id, clinic_id)
);

create table public.doctor_clinic_assignments (
    id uuid primary key default gen_random_uuid(),
    doctor_id uuid not null references public.doctor_profiles(id),
    clinic_service_id uuid not null references public.clinic_services(id),
    assigned_by uuid not null references public.user_accounts(id),
    status text not null default 'active' check (status in ('active','inactive')),
    assigned_at timestamptz not null default now(),
    ended_at timestamptz,
    updated_at timestamptz not null default now(),
    check ((status = 'active' and ended_at is null) or
           (status = 'inactive' and ended_at >= assigned_at and ended_at is not null))
);
create unique index assignment_active on public.doctor_clinic_assignments(doctor_id, clinic_service_id) where status = 'active';
create index assignment_history on public.doctor_clinic_assignments(doctor_id, assigned_at desc);

create table public.patient_profiles (
    id uuid primary key default gen_random_uuid(),
    account_id uuid unique references public.user_accounts(id),
    patient_code text not null unique default doctor_internal.code('PAT', 'doctor_internal.patient_codes'),
    full_name text not null check (btrim(full_name) <> ''),
    nic_number text,
    date_of_birth date,
    gender text,
    contact_number text,
    address text,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now()
);
create index patient_name on public.patient_profiles(lower(full_name) text_pattern_ops);

create table public.notifications (
    id uuid primary key default gen_random_uuid(),
    recipient_id uuid not null references public.user_accounts(id),
    event_key text not null check (btrim(event_key) <> ''),
    type text not null,
    title text not null,
    message text not null,
    reference_type text,
    reference_id uuid,
    is_read boolean not null default false,
    read_at timestamptz,
    delivery_status text not null default 'pending' check (delivery_status in ('pending','delivered','failed')),
    delivery_attempts integer not null default 0 check (delivery_attempts >= 0),
    next_attempt_at timestamptz,
    created_at timestamptz not null default now(),
    unique (recipient_id, event_key),
    check (is_read = (read_at is not null)),
    check ((reference_type is null) = (reference_id is null))
);
create index notification_inbox on public.notifications(recipient_id, created_at desc, id);
create index notification_retries on public.notifications(next_attempt_at) where delivery_status in ('pending','failed');

create table public.audit_logs (
    id uuid primary key default gen_random_uuid(),
    actor_id uuid not null references public.user_accounts(id),
    action text not null,
    entity_type text not null,
    entity_id uuid not null,
    changed_fields text[] not null default '{}' check (doctor_internal.text_list(changed_fields)),
    request_id uuid,
    created_at timestamptz not null default now()
);
create index audit_entity_history on public.audit_logs(entity_type, entity_id, created_at desc);
create trigger audit_append_only before update or delete on public.audit_logs
for each row execute function doctor_internal.immutable();

create function doctor_internal.profile_account() returns trigger
language plpgsql set search_path = '' as $$
begin
    if tg_op = 'UPDATE' and new.account_id is distinct from old.account_id then
        raise exception 'Profile account link is immutable' using errcode = '23514';
    end if;
    if new.account_id is not null and not exists (
        select 1 from public.user_accounts a where a.id = new.account_id and a.role = tg_argv[0]
    ) then raise exception 'Invalid profile account role' using errcode = '23514'; end if;
    return new;
end
$$;
create trigger doctor_account before insert or update of account_id on public.doctor_profiles
for each row execute function doctor_internal.profile_account('doctor');
create trigger patient_account before insert or update of account_id on public.patient_profiles
for each row execute function doctor_internal.profile_account('patient');

create function doctor_internal.code_immutable() returns trigger
language plpgsql set search_path = '' as $$
begin
    if to_jsonb(new)->tg_argv[0] is distinct from to_jsonb(old)->tg_argv[0] then
        raise exception 'Business code is immutable' using errcode = '23514';
    end if;
    return new;
end
$$;

create function doctor_internal.clinic_timezone() returns trigger
language plpgsql set search_path = '' as $$
begin
    if not exists (select 1 from pg_catalog.pg_timezone_names where name = new.timezone) then
        raise exception 'Invalid clinic timezone' using errcode = '23514';
    end if;
    return new;
end
$$;
create trigger clinic_timezone before insert or update of timezone on public.clinics
for each row execute function doctor_internal.clinic_timezone();

do $$
declare entry record; name text;
begin
    for entry in select * from (values ('doctor_profiles','doctor_code'),('patient_profiles','patient_code'),
        ('clinics','clinic_code'),('healthcare_services','service_code')) as t(rel,col)
    loop
        execute format('create trigger immutable_code before update on public.%I for each row execute function doctor_internal.code_immutable(%L)', entry.rel, entry.col);
    end loop;
    foreach name in array array['doctor_profiles','profile_correction_requests','clinics','healthcare_services',
        'clinic_services','doctor_clinic_assignments','patient_profiles','notifications','audit_logs']
    loop
        execute format('alter table public.%I enable row level security',name);
        execute format('revoke all on public.%I from public, anon, authenticated, service_role',name);
        if name not in ('notifications','audit_logs') then
            execute format('create trigger touch before update on public.%I for each row execute function doctor_internal.touch()',name);
        end if;
    end loop;
end
$$;

create function doctor_internal.owns_doctor(target uuid) returns boolean
language sql stable security definer set search_path = '' as $$
    select doctor_internal.role() = 'doctor' and exists (
        select 1 from public.doctor_profiles d where d.id = target and d.account_id = auth.uid()
    )
$$;
create function doctor_internal.owns_patient(target uuid) returns boolean
language sql stable security definer set search_path = '' as $$
    select doctor_internal.role() = 'patient' and exists (
        select 1 from public.patient_profiles p where p.id = target and p.account_id = auth.uid()
    )
$$;
create function doctor_internal.can_read_clinic(target uuid) returns boolean
language sql stable security definer set search_path = '' as $$
    select doctor_internal.role() = 'admin' or exists (
        select 1 from public.doctor_clinic_assignments a join public.clinic_services s on s.id = a.clinic_service_id
        where s.clinic_id = target and a.status = 'active' and doctor_internal.owns_doctor(a.doctor_id)
    )
$$;
create function doctor_internal.can_read_service(target uuid, by_clinic_service boolean) returns boolean
language sql stable security definer set search_path = '' as $$
    select doctor_internal.role() = 'admin' or exists (
        select 1 from public.doctor_clinic_assignments a join public.clinic_services s on s.id = a.clinic_service_id
        where (case when by_clinic_service then s.id else s.service_id end) = target
          and a.status = 'active' and doctor_internal.owns_doctor(a.doctor_id)
    )
$$;

create policy doctor_profile_read on public.doctor_profiles for select to authenticated
using (doctor_internal.owns_doctor(id) or doctor_internal.role() = 'admin');
create policy correction_read on public.profile_correction_requests for select to authenticated
using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');
create policy clinic_read on public.clinics for select to authenticated
using (doctor_internal.can_read_clinic(id));
create policy clinic_service_read on public.clinic_services for select to authenticated
using (doctor_internal.can_read_service(id,true));
create policy service_read on public.healthcare_services for select to authenticated
using (doctor_internal.can_read_service(id,false));
create policy assignment_read on public.doctor_clinic_assignments for select to authenticated
using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.role() = 'admin');
create policy patient_read on public.patient_profiles for select to authenticated
using (doctor_internal.owns_patient(id));
create policy notification_read on public.notifications for select to authenticated
using (recipient_id = auth.uid() and public.has_application_access());

grant select on public.doctor_profiles, public.profile_correction_requests, public.clinics,
    public.healthcare_services, public.clinic_services, public.doctor_clinic_assignments,
    public.patient_profiles, public.notifications to authenticated;
revoke execute on all functions in schema doctor_internal from public;
grant execute on function doctor_internal.role(), doctor_internal.owns_doctor(uuid),
    doctor_internal.owns_patient(uuid), doctor_internal.can_read_clinic(uuid),
    doctor_internal.can_read_service(uuid,boolean) to authenticated;

commit;
