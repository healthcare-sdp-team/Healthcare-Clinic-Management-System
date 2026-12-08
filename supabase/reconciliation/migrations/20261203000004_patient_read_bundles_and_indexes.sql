begin;

-- Partial index for unread notification counts per recipient.
-- notification_inbox(recipient_id, created_at desc, id) does not filter on is_read = false;
-- this partial index keeps unread count lookups scoped to unread rows only.
create index if not exists notification_unread_recipient_idx
    on public.notifications (recipient_id)
    where is_read = false;

-- 1. Dashboard read-only bundle (supports keyset pagination when > 100 appointments)
create or replace function public.get_patient_dashboard_bundle(
    notifications_limit integer default 5,
    appointments_limit integer default 100,
    after_appointment_code text default null
)
returns jsonb
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
    v_uid uuid := auth.uid();
    v_notif_limit integer := greatest(1, least(coalesce(notifications_limit, 5), 50));
    v_appt_limit integer := greatest(1, least(coalesce(appointments_limit, 100), 100));
    v_after_code text := nullif(btrim(coalesce(after_appointment_code, '')), '');
    v_profile jsonb := null;
    v_patient_id uuid := null;
    v_unread_count integer := 0;
    v_notifications jsonb := '[]'::jsonb;
    v_services jsonb := '[]'::jsonb;
    v_appointments jsonb := '[]'::jsonb;
    v_has_more boolean := false;
begin
    if v_uid is null
        or doctor_internal.role() is distinct from 'patient'
        or not exists (
            select 1
            from public.user_accounts ua
            where ua.id = v_uid
              and ua.role = 'patient'
              and ua.status = 'active'
              and ua.must_change_password = false
        )
        or public.has_application_access() is distinct from true
    then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    select
        p.id,
        jsonb_build_object(
            'id', p.id,
            'account_id', p.account_id,
            'patient_code', p.patient_code,
            'full_name', p.full_name,
            'contact_number', p.contact_number
        )
    into v_patient_id, v_profile
    from public.patient_profiles p
    where p.account_id = v_uid
    limit 1;

    select count(*)::integer
    into v_unread_count
    from public.notifications n
    where n.recipient_id = v_uid
      and n.is_read = false;

    if v_after_code is null then
        select coalesce(jsonb_agg(to_jsonb(n_row)), '[]'::jsonb)
        into v_notifications
        from (
            select n.id, n.type, n.title, n.message, n.reference_type, n.reference_id, n.is_read, n.created_at
            from public.notifications n
            where n.recipient_id = v_uid
            order by n.created_at desc, n.id asc
            limit v_notif_limit
        ) as n_row;

        select coalesce(jsonb_agg(to_jsonb(s_row)), '[]'::jsonb)
        into v_services
        from public.list_eligible_clinic_services() as s_row;
    end if;

    if v_patient_id is not null then
        with page_rows as (
            select
                a.id,
                a.appointment_code,
                a.patient_id,
                a.doctor_id,
                a.clinic_id,
                a.clinic_service_id,
                a.slot_id,
                a.appointment_start,
                a.appointment_end,
                a.booking_reason,
                a.status,
                a.version,
                a.cancelled_at,
                a.created_at,
                d.full_name as doctor_name,
                c.name as clinic_name,
                h.name as service_name
            from public.appointments a
            join public.doctor_profiles d on d.id = a.doctor_id
            join public.clinics c on c.id = a.clinic_id
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.healthcare_services h on h.id = cs.service_id
            where a.patient_id = v_patient_id
              and (v_after_code is null or a.appointment_code > v_after_code)
            order by a.appointment_code asc
            limit v_appt_limit + 1
        )
        select
            coalesce((select jsonb_agg(to_jsonb(p)) from (select * from page_rows order by appointment_code asc limit v_appt_limit) p), '[]'::jsonb),
            (select count(*) > v_appt_limit from page_rows)
        into v_appointments, v_has_more;
    end if;

    return jsonb_build_object(
        'profile', v_profile,
        'unread_count', v_unread_count,
        'notifications', v_notifications,
        'services', v_services,
        'appointments', v_appointments,
        'has_more_appointments', v_has_more
    );
end;
$$;

-- 2. Appointments list read-only bundle (supports keyset pagination when > 100 appointments)
create or replace function public.get_patient_appointments_bundle(
    appointments_limit integer default 100,
    after_appointment_code text default null
)
returns jsonb
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
    v_uid uuid := auth.uid();
    v_limit integer := greatest(1, least(coalesce(appointments_limit, 100), 100));
    v_after_code text := nullif(btrim(coalesce(after_appointment_code, '')), '');
    v_profile jsonb := null;
    v_patient_id uuid := null;
    v_unread_count integer := 0;
    v_appointments jsonb := '[]'::jsonb;
    v_has_more boolean := false;
begin
    if v_uid is null
        or doctor_internal.role() is distinct from 'patient'
        or not exists (
            select 1
            from public.user_accounts ua
            where ua.id = v_uid
              and ua.role = 'patient'
              and ua.status = 'active'
              and ua.must_change_password = false
        )
        or public.has_application_access() is distinct from true
    then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    select
        p.id,
        jsonb_build_object(
            'id', p.id,
            'account_id', p.account_id,
            'patient_code', p.patient_code,
            'full_name', p.full_name,
            'contact_number', p.contact_number
        )
    into v_patient_id, v_profile
    from public.patient_profiles p
    where p.account_id = v_uid
    limit 1;

    select count(*)::integer
    into v_unread_count
    from public.notifications n
    where n.recipient_id = v_uid
      and n.is_read = false;

    if v_patient_id is not null then
        with page_rows as (
            select
                a.id,
                a.appointment_code,
                a.patient_id,
                a.doctor_id,
                a.clinic_id,
                a.clinic_service_id,
                a.slot_id,
                a.appointment_start,
                a.appointment_end,
                a.booking_reason,
                a.status,
                a.version,
                a.cancelled_at,
                a.created_at,
                d.full_name as doctor_name,
                c.name as clinic_name,
                h.name as service_name,
                case
                    when doctor_internal.is_directory_doctor(d) then d.doctor_code
                    else null
                end as doctor_code
            from public.appointments a
            join public.doctor_profiles d on d.id = a.doctor_id
            join public.clinics c on c.id = a.clinic_id
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.healthcare_services h on h.id = cs.service_id
            where a.patient_id = v_patient_id
              and (v_after_code is null or a.appointment_code > v_after_code)
            order by a.appointment_code asc
            limit v_limit + 1
        )
        select
            coalesce((select jsonb_agg(to_jsonb(p)) from (select * from page_rows order by appointment_code asc limit v_limit) p), '[]'::jsonb),
            (select count(*) > v_limit from page_rows)
        into v_appointments, v_has_more;
    end if;

    return jsonb_build_object(
        'profile', v_profile,
        'unread_count', v_unread_count,
        'appointments', v_appointments,
        'has_more_appointments', v_has_more
    );
end;
$$;

-- 3. Appointment detail read-only bundle
create or replace function public.get_patient_appointment_detail_bundle(appointment_reference text)
returns jsonb
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
    v_uid uuid := auth.uid();
    v_ref text := btrim(coalesce(appointment_reference, ''));
    v_profile jsonb := null;
    v_patient_id uuid := null;
    v_unread_count integer := 0;
    v_appointment jsonb := null;
begin
    if v_uid is null
        or doctor_internal.role() is distinct from 'patient'
        or not exists (
            select 1
            from public.user_accounts ua
            where ua.id = v_uid
              and ua.role = 'patient'
              and ua.status = 'active'
              and ua.must_change_password = false
        )
        or public.has_application_access() is distinct from true
    then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if v_ref = '' or char_length(v_ref) > 64 or v_ref !~ '^APT[0-9]{3,19}$' then
        raise exception 'Invalid appointment reference' using errcode = '22023';
    end if;

    select
        p.id,
        jsonb_build_object(
            'id', p.id,
            'account_id', p.account_id,
            'patient_code', p.patient_code,
            'full_name', p.full_name,
            'contact_number', p.contact_number
        )
    into v_patient_id, v_profile
    from public.patient_profiles p
    where p.account_id = v_uid
    limit 1;

    select count(*)::integer
    into v_unread_count
    from public.notifications n
    where n.recipient_id = v_uid
      and n.is_read = false;

    if v_patient_id is not null then
        select to_jsonb(a_row)
        into v_appointment
        from (
            select
                a.id,
                a.appointment_code,
                a.patient_id,
                a.appointment_start,
                a.appointment_end,
                a.status,
                a.booking_reason,
                a.created_at,
                a.version,
                d.full_name as doctor_name,
                c.name as clinic_name,
                h.name as service_name,
                case
                    when doctor_internal.is_directory_doctor(d) then d.doctor_code
                    else null
                end as doctor_code,
                r.id as reschedule_id,
                s.start_at as proposed_start,
                r.expires_at as expires_at,
                r.reason as reschedule_reason
            from public.appointments a
            join public.doctor_profiles d on d.id = a.doctor_id
            join public.clinics c on c.id = a.clinic_id
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.healthcare_services h on h.id = cs.service_id
            left join lateral (
                select rr.id, rr.proposed_slot_id, rr.expires_at, rr.reason
                from public.appointment_reschedule_requests rr
                where rr.appointment_id = a.id
                  and rr.status = 'pending'
                  and rr.expires_at > statement_timestamp()
                order by rr.created_at desc, rr.id asc
                limit 1
            ) r on true
            left join public.appointment_slots s on s.id = r.proposed_slot_id
            where a.patient_id = v_patient_id
              and a.appointment_code = v_ref
            limit 1
        ) as a_row;
    end if;

    return jsonb_build_object(
        'profile', v_profile,
        'unread_count', v_unread_count,
        'appointment', v_appointment
    );
end;
$$;

-- 4. Notifications list + unread count + owned appointment reference map bundle
create or replace function public.get_patient_notifications_bundle(notifications_limit integer default 25)
returns jsonb
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
    v_uid uuid := auth.uid();
    v_notif_limit integer := greatest(1, least(coalesce(notifications_limit, 25), 50));
    v_profile jsonb := null;
    v_patient_id uuid := null;
    v_unread_count integer := 0;
    v_notifications jsonb := '[]'::jsonb;
    v_appointment_refs jsonb := '{}'::jsonb;
begin
    if v_uid is null
        or doctor_internal.role() is distinct from 'patient'
        or not exists (
            select 1
            from public.user_accounts ua
            where ua.id = v_uid
              and ua.role = 'patient'
              and ua.status = 'active'
              and ua.must_change_password = false
        )
        or public.has_application_access() is distinct from true
    then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    select
        p.id,
        jsonb_build_object(
            'id', p.id,
            'account_id', p.account_id,
            'patient_code', p.patient_code,
            'full_name', p.full_name,
            'contact_number', p.contact_number
        )
    into v_patient_id, v_profile
    from public.patient_profiles p
    where p.account_id = v_uid
    limit 1;

    select count(*)::integer
    into v_unread_count
    from public.notifications n
    where n.recipient_id = v_uid
      and n.is_read = false;

    select coalesce(jsonb_agg(to_jsonb(n_row)), '[]'::jsonb)
    into v_notifications
    from (
        select n.id, n.type, n.title, n.message, n.reference_type, n.reference_id, n.is_read, n.created_at
        from public.notifications n
        where n.recipient_id = v_uid
        order by n.created_at desc, n.id asc
        limit v_notif_limit
    ) as n_row;

    if v_patient_id is not null then
        with guarded_refs as (
            select distinct
                case
                    when n_item->>'reference_type' = 'appointment'
                     and coalesce(n_item->>'reference_id', '') ~* '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'
                    then (n_item->>'reference_id')::uuid
                    else null
                end as ref_uuid
            from jsonb_array_elements(v_notifications) as n_item
        )
        select coalesce(jsonb_object_agg(a.id::text, a.appointment_code), '{}'::jsonb)
        into v_appointment_refs
        from public.appointments a
        join guarded_refs g on g.ref_uuid = a.id
        where g.ref_uuid is not null
          and a.patient_id = v_patient_id;
    end if;

    return jsonb_build_object(
        'profile', v_profile,
        'unread_count', v_unread_count,
        'notifications', v_notifications,
        'appointment_references', v_appointment_refs
    );
end;
$$;

-- 5. Consultation detail read-only bundle
create or replace function public.get_patient_consultation_detail_bundle(consultation_id uuid)
returns jsonb
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
    v_uid uuid := auth.uid();
    v_profile jsonb := null;
    v_unread_count integer := 0;
    v_consultation jsonb := null;
    v_summary jsonb := null;
begin
    if v_uid is null
        or doctor_internal.role() is distinct from 'patient'
        or not exists (
            select 1
            from public.user_accounts ua
            where ua.id = v_uid
              and ua.role = 'patient'
              and ua.status = 'active'
              and ua.must_change_password = false
        )
        or public.has_application_access() is distinct from true
    then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if consultation_id is null then
        raise exception 'Invalid consultation identifier' using errcode = '22023';
    end if;

    select jsonb_build_object(
        'id', p.id,
        'account_id', p.account_id,
        'patient_code', p.patient_code,
        'full_name', p.full_name,
        'contact_number', p.contact_number
    )
    into v_profile
    from public.patient_profiles p
    where p.account_id = v_uid
    limit 1;

    select count(*)::integer
    into v_unread_count
    from public.notifications n
    where n.recipient_id = v_uid
      and n.is_read = false;

    select to_jsonb(c_row)
    into v_consultation
    from (
        select c.consultation_id, c.consultation_code, c.completed_at, c.published_at
        from public.list_patient_consultations() as c
        where c.consultation_id = get_patient_consultation_detail_bundle.consultation_id
        limit 1
    ) as c_row;

    if v_consultation is not null then
        v_summary := public.get_patient_consultation_summary(consultation_id);
    end if;

    return jsonb_build_object(
        'profile', v_profile,
        'unread_count', v_unread_count,
        'consultation', v_consultation,
        'summary', v_summary
    );
end;
$$;

revoke execute on function
    public.get_patient_dashboard_bundle(integer, integer, text),
    public.get_patient_appointments_bundle(integer, text),
    public.get_patient_appointment_detail_bundle(text),
    public.get_patient_notifications_bundle(integer),
    public.get_patient_consultation_detail_bundle(uuid)
from public, anon, authenticated, service_role;

grant execute on function
    public.get_patient_dashboard_bundle(integer, integer, text),
    public.get_patient_appointments_bundle(integer, text),
    public.get_patient_appointment_detail_bundle(text),
    public.get_patient_notifications_bundle(integer),
    public.get_patient_consultation_detail_bundle(uuid)
to authenticated;

commit;
