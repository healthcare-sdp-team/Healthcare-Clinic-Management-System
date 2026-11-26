begin;
set local search_path = public, extensions, pg_catalog;

create table public.doctor_schedules (
    id uuid primary key default gen_random_uuid(),
    doctor_id uuid not null references public.doctor_profiles(id),
    clinic_id uuid not null references public.clinics(id),
    schedule_type text not null check (schedule_type in ('weekly','exception')),
    day_of_week smallint check (day_of_week between 1 and 7),
    schedule_date date,
    start_time time,
    end_time time,
    slot_duration integer not null check (slot_duration in (15,20,30,60)),
    break_times jsonb not null default '[]' check (doctor_internal.periods(break_times)),
    is_working boolean not null default true,
    is_active boolean not null default true,
    clinic_service_ids uuid[] not null default '{}',
    version integer not null default 1 check (version > 0),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    unique(id, doctor_id, clinic_id),
    check ((schedule_type = 'weekly' and day_of_week is not null and schedule_date is null) or
           (schedule_type = 'exception' and schedule_date is not null and day_of_week is null)),
    check ((is_working and start_time is not null and end_time is not null and start_time < end_time
               and end_time < time '24:00' and extract(second from start_time) = 0 and extract(second from end_time) = 0)
           or (not is_working and start_time is null and end_time is null and break_times = '[]'))
);
create index schedule_weekly on public.doctor_schedules(doctor_id, day_of_week) where is_active and schedule_type = 'weekly';
create index schedule_exception on public.doctor_schedules(doctor_id, schedule_date) where is_active and schedule_type = 'exception';

create table public.doctor_leaves (
    id uuid primary key default gen_random_uuid(),
    doctor_id uuid not null references public.doctor_profiles(id),
    start_date date not null,
    end_date date not null,
    reason text,
    status text not null default 'active' check (status in ('active','cancelled')),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    check (start_date <= end_date),
    exclude using gist (doctor_id with =, daterange(start_date,end_date,'[]') with &&) where (status = 'active')
);

create table public.appointment_slots (
    id uuid primary key default gen_random_uuid(),
    doctor_id uuid not null references public.doctor_profiles(id),
    clinic_id uuid not null references public.clinics(id),
    schedule_id uuid not null,
    start_at timestamptz not null,
    end_at timestamptz not null,
    status text not null default 'available' check (status in ('available','booked','held','blocked','expired')),
    blocked_reason text,
    hold_expires_at timestamptz,
    version integer not null default 1 check (version > 0),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    foreign key (schedule_id,doctor_id,clinic_id) references public.doctor_schedules(id,doctor_id,clinic_id),
    unique (id,doctor_id,clinic_id,start_at,end_at),
    check (start_at < end_at),
    check ((status = 'held') = (hold_expires_at is not null)),
    check ((status = 'blocked' and nullif(btrim(blocked_reason),'') is not null)
        or (status <> 'blocked' and blocked_reason is null)),
    exclude using gist (doctor_id with =, tstzrange(start_at,end_at,'[)') with &&) where (status <> 'expired')
);
create index slots_by_doctor on public.appointment_slots(doctor_id, start_at, id);
create index slots_bookable on public.appointment_slots(clinic_id, start_at, id) where status = 'available';
create index slots_schedule on public.appointment_slots(schedule_id);
create index slots_hold_expiry on public.appointment_slots(hold_expires_at) where status = 'held';

create table public.appointments (
    id uuid primary key default gen_random_uuid(),
    appointment_code text not null unique default doctor_internal.code('APT','doctor_internal.appointment_codes'),
    patient_id uuid not null references public.patient_profiles(id),
    doctor_id uuid not null references public.doctor_profiles(id),
    clinic_id uuid not null references public.clinics(id),
    clinic_service_id uuid not null,
    slot_id uuid not null,
    appointment_start timestamptz not null,
    appointment_end timestamptz not null,
    booking_reason text,
    status text not null default 'pending' check (status in ('pending','confirmed','in_progress','completed','cancelled','no_show')),
    cancellation_reason text,
    created_by uuid not null references public.user_accounts(id),
    confirmed_at timestamptz,
    cancelled_at timestamptz,
    completed_at timestamptz,
    version integer not null default 1 check (version > 0),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    foreign key (clinic_service_id,clinic_id) references public.clinic_services(id,clinic_id),
    foreign key (slot_id,doctor_id,clinic_id,appointment_start,appointment_end)
        references public.appointment_slots(id,doctor_id,clinic_id,start_at,end_at),
    check (appointment_start < appointment_end),
    check ((status = 'cancelled' and cancelled_at is not null and nullif(btrim(cancellation_reason),'') is not null)
        or (status <> 'cancelled' and cancelled_at is null and cancellation_reason is null)),
    check ((status = 'completed') = (completed_at is not null)),
    check (status not in ('confirmed','in_progress','completed','no_show') or confirmed_at is not null),
    exclude using gist (doctor_id with =, tstzrange(appointment_start,appointment_end,'[)') with &&)
        where (status in ('pending','confirmed','in_progress')),
    exclude using gist (patient_id with =, tstzrange(appointment_start,appointment_end,'[)') with &&)
        where (status in ('pending','confirmed','in_progress'))
);
create unique index appointment_one_per_non_cancelled_slot on public.appointments(slot_id) where status <> 'cancelled';
create index appointment_doctor_search on public.appointments(doctor_id, status, appointment_start, id);
create index appointment_patient_search on public.appointments(patient_id, appointment_start desc, id);
create index appointment_clinic_search on public.appointments(clinic_id, appointment_start, id);
create trigger immutable_code before update on public.appointments
for each row execute function doctor_internal.code_immutable('appointment_code');

create table public.appointment_history (
    id uuid primary key default gen_random_uuid(),
    appointment_id uuid not null references public.appointments(id),
    action text not null,
    old_values jsonb check (jsonb_typeof(old_values) = 'object'),
    new_values jsonb check (jsonb_typeof(new_values) = 'object'),
    reason text,
    changed_by uuid not null references public.user_accounts(id),
    created_at timestamptz not null default now()
);
create index appointment_history_search on public.appointment_history(appointment_id, created_at);
create trigger appointment_history_append_only before update or delete on public.appointment_history
for each row execute function doctor_internal.immutable();

create table public.appointment_reschedule_requests (
    id uuid primary key default gen_random_uuid(),
    appointment_id uuid not null references public.appointments(id),
    original_slot_id uuid not null references public.appointment_slots(id),
    proposed_slot_id uuid not null references public.appointment_slots(id),
    requested_by uuid not null references public.user_accounts(id),
    reason text not null check (btrim(reason) <> ''),
    status text not null default 'pending' check (status in ('pending','accepted','rejected','expired','cancelled')),
    expected_version integer not null check (expected_version > 0),
    expires_at timestamptz not null,
    responded_by uuid references public.user_accounts(id),
    responded_at timestamptz,
    created_at timestamptz not null default now(),
    check (original_slot_id <> proposed_slot_id),
    check (expires_at > created_at),
    check ((status = 'pending' and responded_at is null and responded_by is null)
        or (status = 'expired' and responded_at is not null)
        or (status in ('accepted','rejected','cancelled') and responded_at is not null and responded_by is not null))
);
create unique index reschedule_pending_appointment on public.appointment_reschedule_requests(appointment_id) where status = 'pending';
create unique index reschedule_pending_slot on public.appointment_reschedule_requests(proposed_slot_id) where status = 'pending';
create index reschedule_expiry on public.appointment_reschedule_requests(expires_at) where status = 'pending';
create index reschedule_history on public.appointment_reschedule_requests(appointment_id, created_at desc);

create table public.consultations (
    id uuid primary key default gen_random_uuid(),
    consultation_code text not null unique default doctor_internal.code('CON','doctor_internal.consultation_codes'),
    appointment_id uuid not null unique references public.appointments(id),
    status text not null default 'draft' check (status in ('draft','completed')),
    started_at timestamptz not null default now(),
    completed_at timestamptz,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    check ((status = 'completed' and completed_at >= started_at and completed_at is not null)
        or (status = 'draft' and completed_at is null))
);
create trigger immutable_code before update on public.consultations
for each row execute function doctor_internal.code_immutable('consultation_code');

create function doctor_internal.snapshot(data jsonb, is_doctor boolean) returns boolean
language sql immutable set search_path = '' as $$
    select jsonb_typeof(data) = 'object' and data - 'code' - 'name' = '{}'
       and jsonb_typeof(data->'code') is not distinct from 'string'
       and jsonb_typeof(data->'name') is not distinct from 'string'
       and btrim(data->>'name') <> ''
       and (data->>'code') ~ (case when is_doctor then '^DOC[0-9]+$' else '^CLN[0-9]+$' end)
$$;

create table public.consultation_versions (
    id uuid primary key default gen_random_uuid(),
    consultation_id uuid not null references public.consultations(id),
    version_number integer not null check (version_number > 0),
    status text not null default 'draft' check (status in ('draft','published')),
    symptoms text,
    diagnosis text,
    clinical_notes text,
    patient_summary text,
    medical_advice text,
    follow_up_date date,
    amendment_reason text,
    previous_version_id uuid,
    doctor_snapshot jsonb not null check (doctor_internal.snapshot(doctor_snapshot,true)),
    clinic_snapshot jsonb not null check (doctor_internal.snapshot(clinic_snapshot,false)),
    created_by uuid not null references public.user_accounts(id),
    published_at timestamptz,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    unique (consultation_id,version_number),
    unique (id,consultation_id),
    foreign key (previous_version_id,consultation_id) references public.consultation_versions(id,consultation_id),
    check ((version_number = 1 and previous_version_id is null and amendment_reason is null)
        or (version_number > 1 and previous_version_id is not null and previous_version_id <> id
            and nullif(btrim(amendment_reason),'') is not null)),
    check ((status = 'draft' and published_at is null) or (status = 'published' and published_at is not null
        and nullif(btrim(symptoms),'') is not null and nullif(btrim(diagnosis),'') is not null))
);
create unique index consultation_one_draft on public.consultation_versions(consultation_id) where status = 'draft';

create table public.prescription_items (
    id uuid primary key default gen_random_uuid(),
    consultation_version_id uuid not null references public.consultation_versions(id),
    medicine_name text not null check (btrim(medicine_name) <> ''),
    dosage text,
    frequency text,
    duration text,
    instructions text,
    display_order integer not null default 1 check (display_order > 0),
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    unique (consultation_version_id,display_order)
);

create function doctor_internal.protect_version() returns trigger
language plpgsql set search_path = '' as $$
begin
    if tg_op <> 'INSERT' and old.status = 'published' then
        raise exception 'Published consultation is immutable' using errcode = '23514';
    end if;
    if tg_op = 'DELETE' then return old; end if;
    if new.version_number > 1 and not exists (
        select 1 from public.consultation_versions v where v.id = new.previous_version_id
        and v.consultation_id = new.consultation_id and v.status = 'published'
        and v.version_number = new.version_number - 1
    ) then raise exception 'Invalid previous consultation version' using errcode = '23514'; end if;
    return new;
end
$$;
create trigger protect_version before insert or update or delete on public.consultation_versions
for each row execute function doctor_internal.protect_version();

create function doctor_internal.protect_prescription() returns trigger
language plpgsql set search_path = '' as $$
declare target uuid;
begin
    if tg_op = 'UPDATE' and new.consultation_version_id <> old.consultation_version_id then
        raise exception 'Prescription version is immutable' using errcode = '23514';
    end if;
    target := case when tg_op = 'DELETE' then old.consultation_version_id else new.consultation_version_id end;
    if (select status from public.consultation_versions where id = target for update) is distinct from 'draft' then
        raise exception 'Prescription requires a draft version' using errcode = '23514';
    end if;
    if tg_op = 'DELETE' then return old; end if;
    return new;
end
$$;
create trigger protect_prescription before insert or update or delete on public.prescription_items
for each row execute function doctor_internal.protect_prescription();

create function doctor_internal.appointment_transition() returns trigger
language plpgsql set search_path = '' as $$
begin
    if tg_op = 'INSERT' then
        if new.status <> 'pending' then raise exception 'Appointment must start pending' using errcode = '23514'; end if;
    elsif old.status in ('cancelled','completed','no_show')
       or (new.status <> old.status and not (
           (old.status = 'pending' and new.status in ('confirmed','cancelled')) or
           (old.status = 'confirmed' and new.status in ('in_progress','cancelled','no_show')) or
           (old.status = 'in_progress' and new.status = 'completed')
       )) then raise exception 'Invalid appointment transition' using errcode = '23514';
    end if;
    return new;
end
$$;
create trigger appointment_transition before insert or update on public.appointments
for each row execute function doctor_internal.appointment_transition();

do $$
declare name text;
begin
    foreach name in array array['doctor_schedules','doctor_leaves','appointment_slots','appointments',
        'appointment_history','appointment_reschedule_requests','consultations','consultation_versions','prescription_items']
    loop
        execute format('alter table public.%I enable row level security',name);
        execute format('revoke all on public.%I from public, anon, authenticated, service_role',name);
        if name not in ('appointment_history','appointment_reschedule_requests') then
            execute format('create trigger touch before update on public.%I for each row execute function doctor_internal.touch()',name);
        end if;
    end loop;
end
$$;

create policy schedule_read on public.doctor_schedules for select to authenticated
using (doctor_internal.owns_doctor(doctor_id));
create policy leave_read on public.doctor_leaves for select to authenticated
using (doctor_internal.owns_doctor(doctor_id));
create policy own_slot_read on public.appointment_slots for select to authenticated
using (doctor_internal.owns_doctor(doctor_id));
create policy appointment_read on public.appointments for select to authenticated
using (doctor_internal.owns_doctor(doctor_id) or doctor_internal.owns_patient(patient_id));
create policy history_read on public.appointment_history for select to authenticated
using (exists (select 1 from public.appointments a where a.id = appointment_id and doctor_internal.owns_doctor(a.doctor_id)));
create policy reschedule_read on public.appointment_reschedule_requests for select to authenticated
using (exists (select 1 from public.appointments a where a.id = appointment_id));
create policy consultation_read on public.consultations for select to authenticated
using (exists (select 1 from public.appointments a where a.id = appointment_id and doctor_internal.owns_doctor(a.doctor_id)));
create policy version_read on public.consultation_versions for select to authenticated
using (exists (select 1 from public.consultations c where c.id = consultation_id));
create policy prescription_read on public.prescription_items for select to authenticated
using (exists (select 1 from public.consultation_versions v where v.id = consultation_version_id));

grant select on public.doctor_schedules, public.doctor_leaves, public.appointment_slots, public.appointments,
    public.appointment_history, public.appointment_reschedule_requests, public.consultations,
    public.consultation_versions, public.prescription_items to authenticated;
revoke execute on all functions in schema doctor_internal from public;
commit;
