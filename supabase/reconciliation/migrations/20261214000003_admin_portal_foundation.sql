-- DB08: Administrator Portal Foundation (schema-only export from healthcare-development xkpikqcytpfjezzgaxgf)
-- Ordered after 20261214000002_canonical_support_foundation.sql.

BEGIN;

CREATE TABLE public.admin_clinic_assignments (
    account_id uuid NOT NULL REFERENCES public.admin_profiles(account_id),
    clinic_id uuid NOT NULL REFERENCES public.clinics(id),
    assigned_by uuid REFERENCES public.user_accounts(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (account_id, clinic_id)
);
CREATE INDEX admin_clinic_assignments_clinic_idx ON public.admin_clinic_assignments USING btree (clinic_id);
CREATE UNIQUE INDEX admin_clinic_assignments_one_admin_per_clinic ON public.admin_clinic_assignments USING btree (clinic_id);
ALTER TABLE public.admin_clinic_assignments ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.admin_clinic_assignments FROM PUBLIC, anon, authenticated;

CREATE TABLE public.account_management_events (
    id uuid PRIMARY KEY DEFAULT extensions.gen_random_uuid(),
    target_id uuid NOT NULL REFERENCES public.user_accounts(id),
    actor_id uuid NOT NULL REFERENCES public.user_accounts(id),
    action text NOT NULL CHECK (action IN ('account_created', 'deactivated', 'reactivated')),
    reason text CHECK (reason IS NULL OR char_length(reason) <= 500),
    details jsonb NOT NULL DEFAULT '{}'::jsonb CHECK (jsonb_typeof(details) = 'object'),
    created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX account_management_events_target_idx ON public.account_management_events USING btree (target_id, created_at DESC);
ALTER TABLE public.account_management_events ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.account_management_events FROM PUBLIC, anon, authenticated;

CREATE FUNCTION doctor_internal.account_events_immutable()
 RETURNS trigger
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
begin
    raise exception 'Account management events are append-only.' using errcode = '42501';
end
$function$;

CREATE TRIGGER account_events_no_change
    BEFORE DELETE OR UPDATE ON public.account_management_events
    FOR EACH ROW EXECUTE FUNCTION doctor_internal.account_events_immutable();

CREATE OR REPLACE FUNCTION doctor_internal.report_validate(p_from date, p_to date, p_clinic uuid, p_doctor uuid, p_service uuid)
 RETURNS void
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
    perform doctor_internal.require_admin();
    if p_from is null or p_to is null or p_from > p_to then
        raise exception 'The start date must be on or before the end date.' using errcode = '22023';
    end if;
    if p_to - p_from > 365 then
        raise exception 'Choose a period of 12 months (366 days) or less.' using errcode = '22023';
    end if;
    if p_clinic is not null and not exists (select 1 from public.clinics where id = p_clinic) then
        raise exception 'Unknown clinic.' using errcode = '22023';
    end if;
    if p_doctor is not null and not exists (select 1 from public.doctor_profiles where id = p_doctor) then
        raise exception 'Unknown doctor.' using errcode = '22023';
    end if;
    if p_service is not null and not exists (select 1 from public.healthcare_services where id = p_service) then
        raise exception 'Unknown service.' using errcode = '22023';
    end if;
    if p_clinic is not null and p_service is not null and not exists (
        select 1 from public.clinic_services where clinic_id = p_clinic and service_id = p_service) then
        raise exception 'That service is not offered at the selected clinic.' using errcode = '22023';
    end if;
    if p_clinic is not null and p_doctor is not null and not (
        exists (select 1 from public.doctor_clinic_assignments dca
                join public.clinic_services cs on cs.id = dca.clinic_service_id
                where dca.doctor_id = p_doctor and cs.clinic_id = p_clinic)
        or exists (select 1 from public.doctor_schedules where doctor_id = p_doctor and clinic_id = p_clinic)
        or exists (select 1 from public.appointments where doctor_id = p_doctor and clinic_id = p_clinic)) then
        raise exception 'That doctor has no assignment, schedule or appointments at the selected clinic.' using errcode = '22023';
    end if;
end
$function$;

CREATE OR REPLACE FUNCTION doctor_internal.role_label(p_role text, p_level text)
 RETURNS text
 LANGUAGE sql
 IMMUTABLE
 SET search_path TO ''
AS $function$
    select case when p_role = 'admin'
                then case p_level when 'system' then 'system_admin' when 'clinic' then 'clinic_admin' else 'legacy_admin' end
                else p_role end
$function$;

CREATE OR REPLACE FUNCTION public.admin_deactivate_self(p_reason text DEFAULT NULL::text)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
    v_remaining integer;
begin
    perform doctor_internal.require_system_admin();
    perform 1 from public.user_accounts ua join public.admin_profiles ap on ap.account_id = ua.id
    where ap.admin_level = 'system' order by ua.id for update of ua;
    select count(*) into v_remaining from public.user_accounts ua join public.admin_profiles ap on ap.account_id = ua.id
    where ap.admin_level = 'system' and ua.status = 'active' and ua.id <> v_me;
    if v_remaining = 0 then
        raise exception 'You are the only system administrator, so your account cannot be deactivated. Create or assign another system administrator first.'
            using errcode = '22023';
    end if;
    update public.user_accounts set status = 'inactive', password_session_floor = now() where id = v_me;
    insert into public.account_management_events(target_id, actor_id, action, reason, details)
    values (v_me, v_me, 'deactivated', left(coalesce(nullif(btrim(p_reason), ''), 'Self-deactivated from My Profile'), 500),
            jsonb_build_object('source', 'self', 'previous_status', 'active', 'new_status', 'inactive'));
    perform doctor_internal.audit('admin_self_deactivated', 'user_account', v_me, array['status']);
    return jsonb_build_object('status', 'inactive');
end
$function$;
REVOKE ALL ON FUNCTION public.admin_deactivate_self(p_reason text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_deactivate_self(p_reason text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_email_available(p_email text)
 RETURNS boolean
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
    perform doctor_internal.require_system_admin();
    return not exists (select 1 from auth.users where lower(email) = lower(btrim(coalesce(p_email, ''))) and id <> auth.uid());
end
$function$;
REVOKE ALL ON FUNCTION public.admin_email_available(p_email text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_email_available(p_email text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_is_system_admin()
 RETURNS boolean
 LANGUAGE sql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
    select doctor_internal.is_system_admin()
$function$;
REVOKE ALL ON FUNCTION public.admin_is_system_admin() FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_is_system_admin() TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_my_identity()
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
    if doctor_internal.role() is distinct from 'admin' then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    return (select jsonb_build_object('name', coalesce(ap.full_name, au.email::text), 'level', ap.admin_level)
            from auth.users au left join public.admin_profiles ap on ap.account_id = au.id where au.id = auth.uid());
end
$function$;
REVOKE ALL ON FUNCTION public.admin_my_identity() FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_my_identity() TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_my_profile()
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
    perform doctor_internal.require_system_admin();
    return (select jsonb_build_object(
        'name', ap.full_name, 'contact', ap.contact_number, 'email', au.email::text, 'level', ap.admin_level, 'status', ua.status,
        'created', to_char(ua.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'last_login', to_char(au.last_sign_in_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'updated', to_char(ap.updated_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'))
        from public.user_accounts ua
        join auth.users au on au.id = ua.id
        join public.admin_profiles ap on ap.account_id = ua.id
        where ua.id = auth.uid());
end
$function$;
REVOKE ALL ON FUNCTION public.admin_my_profile() FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_my_profile() TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_precheck_new_admin(p_email text)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_email text := lower(btrim(coalesce(p_email, '')));
    v_id uuid;
begin
    perform doctor_internal.require_system_admin();
    select id into v_id from auth.users where lower(email) = v_email;
    if v_id is null then
        return jsonb_build_object('available', true);
    end if;
    return jsonb_build_object('available', false,
        'conflict', case when exists (select 1 from public.user_accounts where id = v_id) then 'application_account' else 'auth_identity' end);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_precheck_new_admin(p_email text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_precheck_new_admin(p_email text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
    v_fields text[] := '{}';
begin
    perform doctor_internal.require_system_admin();
    if coalesce(p_email, false) then v_fields := pg_catalog.array_append(v_fields, 'email address'); end if;
    if coalesce(p_password, false) then v_fields := pg_catalog.array_append(v_fields, 'password'); end if;
    if cardinality(v_fields) = 0 then
        raise exception 'Nothing to record.' using errcode = '22023';
    end if;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (v_me, v_me, 'profile-credentials:' || coalesce(p_request_key::text, extensions.gen_random_uuid()::text), 'profile_credentials_updated',
            'Sign-in details changed', 'Your ' || array_to_string(v_fields, ' and ') || ' was changed and all sessions were signed out. '
            || 'Sign in with your new details. If this was not you, contact another system administrator.', 'profile', v_me)
    on conflict (recipient_id, event_key) do nothing;
    perform doctor_internal.audit('admin_credentials_changed', 'admin_profile', v_me, v_fields);
    update public.user_accounts set password_session_floor = now() where id = v_me;
    return jsonb_build_object('recorded', true);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_profile_record_failure(p_request_key uuid, p_field text)
 RETURNS boolean
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
begin
    perform doctor_internal.require_system_admin();
    if p_field not in ('email', 'password', 'account') then
        raise exception 'Unknown field.' using errcode = '22023';
    end if;
    if (select count(*) from public.notifications where recipient_id = v_me and type = 'profile_update_failed'
        and created_at > now() - interval '1 hour') >= 10 then
        return false;
    end if;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (v_me, v_me, 'profile-failed:' || coalesce(p_request_key::text, extensions.gen_random_uuid()::text), 'profile_update_failed',
            'Profile update not completed', 'A change to your ' || p_field || ' was attempted but could not be completed. No changes were made.', 'profile', v_me)
    on conflict (recipient_id, event_key) do nothing;
    return true;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_profile_record_failure(p_request_key uuid, p_field text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_profile_record_failure(p_request_key uuid, p_field text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_register_new_admin(p_account uuid, p_full_name text, p_contact text, p_level text, p_clinic_name text DEFAULT NULL::text)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_actor uuid := auth.uid();
    v_name text := btrim(coalesce(p_full_name, ''));
    v_contact text := nullif(btrim(coalesce(p_contact, '')), '');
    v_clinic_name text := btrim(regexp_replace(coalesce(p_clinic_name, ''), '\s+', ' ', 'g'));
    v_clinic uuid;
    v_created timestamptz;
    v_label text;
    v_notified integer := 0;
begin
    perform doctor_internal.require_system_admin();
    if p_level not in ('system', 'clinic') then
        raise exception 'Choose Clinic Administrator or System Administrator.' using errcode = '22023';
    end if;
    if char_length(v_name) < 2 or char_length(v_name) > 120 then
        raise exception 'Enter a full name of 2 to 120 characters.' using errcode = '22023';
    end if;
    select created_at into v_created from auth.users where id = p_account;
    if not found then
        raise exception 'The authentication identity was not found.' using errcode = '22023';
    end if;
    if exists (select 1 from public.user_accounts where id = p_account) then
        if exists (select 1 from public.admin_profiles where account_id = p_account and created_by = v_actor) then
            return jsonb_build_object('account_id', p_account, 'created', false, 'notification_created', false);
        end if;
        raise exception 'That identity already belongs to an application account.' using errcode = '22023';
    end if;
    if v_created < now() - interval '30 minutes' then
        raise exception 'Only a newly created identity can be registered.' using errcode = '22023';
    end if;
    if p_level = 'clinic' then
        if char_length(v_clinic_name) < 2 or char_length(v_clinic_name) > 120 then
            raise exception 'Enter the new clinic name (2 to 120 characters).' using errcode = '22023';
        end if;
        perform pg_advisory_xact_lock(hashtext('clinic-name:' || lower(v_clinic_name)));
        if exists (select 1 from public.clinics where lower(btrim(name)) = lower(v_clinic_name)) then
            raise exception 'A clinic with this name already exists. Each clinic has one clinic administrator account.' using errcode = '22023';
        end if;
    end if;

    insert into public.user_accounts(id, role, status, must_change_password) values (p_account, 'admin', 'active', true);
    insert into public.admin_profiles(account_id, full_name, contact_number, admin_level, created_by)
    values (p_account, v_name, v_contact, p_level, v_actor);
    if p_level = 'clinic' then
        insert into public.clinics(name) values (v_clinic_name) returning id into v_clinic;
        insert into public.admin_clinic_assignments(account_id, clinic_id, assigned_by) values (p_account, v_clinic, v_actor);
        perform doctor_internal.audit('clinic_created', 'clinic', v_clinic, array['name']);
    end if;

    v_label := case p_level when 'system' then 'System Administrator' else 'Clinic Administrator' end;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (p_account, v_actor, 'account-welcome:' || p_account, 'account_welcome', 'Welcome to Healthcare Clinic',
            'Welcome, ' || v_name || '. Your ' || v_label || ' account has been created. You must change your temporary password '
            || 'when you first sign in, before using the system. You can review your account on your Profile page.',
            'profile', p_account)
    on conflict (recipient_id, event_key) do nothing;
    get diagnostics v_notified = row_count;

    insert into public.account_management_events(target_id, actor_id, action, details)
    values (p_account, v_actor, 'account_created',
            jsonb_build_object('role_label', doctor_internal.role_label('admin', p_level),
                               'clinic_count', case when v_clinic is null then 0 else 1 end));
    perform doctor_internal.audit('admin_account_created', 'user_account', p_account, array['role', 'admin_level', 'clinics']);
    return jsonb_build_object('account_id', p_account, 'created', true, 'notification_created', v_notified > 0, 'clinic_id', v_clinic);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_register_new_admin(p_account uuid, p_full_name text, p_contact text, p_level text, p_clinic_name text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_register_new_admin(p_account uuid, p_full_name text, p_contact text, p_level text, p_clinic_name text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_report_bookings(p_from date, p_to date, p_basis text DEFAULT 'created'::text, p_clinic uuid DEFAULT NULL::uuid, p_doctor uuid DEFAULT NULL::uuid, p_service uuid DEFAULT NULL::uuid, p_status text DEFAULT NULL::text, p_group text DEFAULT 'day'::text, p_sort text DEFAULT 'created_at'::text, p_dir text DEFAULT 'desc'::text, p_limit integer DEFAULT 15, p_offset integer DEFAULT 0)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_start timestamptz := p_from::timestamp at time zone 'Asia/Colombo';
    v_end timestamptz := (p_to + 1)::timestamp at time zone 'Asia/Colombo';
    v_basis text := case when p_basis = 'scheduled' then 'scheduled' else 'created' end;
    v_grp text := case when p_group in ('week', 'month') then p_group else 'day' end;
    v_step interval := case when p_group = 'week' then interval '1 week' when p_group = 'month' then interval '1 month' else interval '1 day' end;
    v_dir text := case when p_dir = 'asc' then 'asc' else 'desc' end;
    v_sort text := case when p_sort in ('created_at', 'scheduled', 'code', 'status', 'doctor', 'clinic', 'service') then p_sort else 'created_at' end;
    v_lim integer := least(greatest(coalesce(p_limit, 15), 1), 500);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
begin
    perform doctor_internal.report_validate(p_from, p_to, p_clinic, p_doctor, p_service);
    if p_status is not null and p_status not in ('pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show') then
        raise exception 'Unknown appointment status.' using errcode = '22023';
    end if;
    with base as (
        select a.id, a.appointment_code, a.patient_id, a.doctor_id, a.clinic_id, a.status, a.created_at,
               a.appointment_start, cs.service_id as service_id,
               case when v_basis = 'scheduled' then a.appointment_start else a.created_at end as basis_at
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        where (case when v_basis = 'scheduled' then a.appointment_start else a.created_at end) >= v_start
          and (case when v_basis = 'scheduled' then a.appointment_start else a.created_at end) < v_end
          and (p_clinic is null or a.clinic_id = p_clinic)
          and (p_doctor is null or a.doctor_id = p_doctor)
          and (p_service is null or cs.service_id = p_service)
          and (p_status is null or a.status = p_status)
    ), periods as (
        select generate_series(date_trunc(v_grp, p_from::timestamp), p_to::timestamp, v_step) as p
    )
    select jsonb_build_object(
        'total', (select count(*) from base),
        'distinct_patients', (select count(distinct patient_id) from base),
        'by_status', (select coalesce(jsonb_object_agg(s.status, s.n), '{}'::jsonb)
                      from (select status, count(*) as n from base group by status) s),
        'series', (select coalesce(jsonb_agg(jsonb_build_object('period', to_char(pe.p, 'YYYY-MM-DD'), 'count', coalesce(c.n, 0)) order by pe.p), '[]'::jsonb)
                   from periods pe
                   left join (select date_trunc(v_grp, b.basis_at at time zone 'Asia/Colombo') as p, count(*) as n from base b group by 1) c on c.p = pe.p),
        'rows', (select coalesce(jsonb_agg(to_jsonb(r) - 'k_text' - 'k_num' order by
                        case when v_dir = 'asc' then r.k_text end asc nulls last, case when v_dir = 'desc' then r.k_text end desc nulls last,
                        case when v_dir = 'asc' then r.k_num end asc nulls last, case when v_dir = 'desc' then r.k_num end desc nulls last, r.id), '[]'::jsonb)
                 from (select b.id, b.appointment_code as code, pp.patient_code, dp.full_name as doctor, c.name as clinic,
                              hs.name as service, b.status,
                              to_char(b.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as created_at,
                              to_char(b.appointment_start at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as scheduled,
                              case v_sort when 'code' then b.appointment_code when 'status' then b.status
                                          when 'doctor' then dp.full_name when 'clinic' then c.name when 'service' then hs.name end as k_text,
                              case v_sort when 'created_at' then extract(epoch from b.created_at)
                                          when 'scheduled' then extract(epoch from b.appointment_start) end as k_num
                       from base b
                       join public.patient_profiles pp on pp.id = b.patient_id
                       join public.doctor_profiles dp on dp.id = b.doctor_id
                       join public.clinics c on c.id = b.clinic_id
                       join public.healthcare_services hs on hs.id = b.service_id
                       order by
                        case when v_dir = 'asc' then (case v_sort when 'code' then b.appointment_code when 'status' then b.status when 'doctor' then dp.full_name when 'clinic' then c.name when 'service' then hs.name end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'code' then b.appointment_code when 'status' then b.status when 'doctor' then dp.full_name when 'clinic' then c.name when 'service' then hs.name end) end desc nulls last,
                        case when v_dir = 'asc' then (case v_sort when 'created_at' then extract(epoch from b.created_at) when 'scheduled' then extract(epoch from b.appointment_start) end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'created_at' then extract(epoch from b.created_at) when 'scheduled' then extract(epoch from b.appointment_start) end) end desc nulls last,
                        b.id
                       limit v_lim offset v_off) r)
    ) into result;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_report_bookings(p_from date, p_to date, p_basis text, p_clinic uuid, p_doctor uuid, p_service uuid, p_status text, p_group text, p_sort text, p_dir text, p_limit integer, p_offset integer) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_report_bookings(p_from date, p_to date, p_basis text, p_clinic uuid, p_doctor uuid, p_service uuid, p_status text, p_group text, p_sort text, p_dir text, p_limit integer, p_offset integer) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_report_cancellations(p_from date, p_to date, p_clinic uuid DEFAULT NULL::uuid, p_doctor uuid DEFAULT NULL::uuid, p_service uuid DEFAULT NULL::uuid, p_actor text DEFAULT NULL::text, p_reason text DEFAULT NULL::text, p_group text DEFAULT 'day'::text, p_limit integer DEFAULT 15, p_offset integer DEFAULT 0)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_start timestamptz := p_from::timestamp at time zone 'Asia/Colombo';
    v_end timestamptz := (p_to + 1)::timestamp at time zone 'Asia/Colombo';
    v_grp text := case when p_group in ('week', 'month') then p_group else 'day' end;
    v_step interval := case when p_group = 'week' then interval '1 week' when p_group = 'month' then interval '1 month' else interval '1 day' end;
    v_lim integer := least(greatest(coalesce(p_limit, 15), 1), 500);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
    v_reason text := nullif(btrim(coalesce(p_reason, '')), '');
begin
    perform doctor_internal.report_validate(p_from, p_to, p_clinic, p_doctor, p_service);
    if p_actor is not null and p_actor not in ('patient', 'doctor', 'receptionist', 'admin', 'unknown') then
        raise exception 'Unknown cancellation actor.' using errcode = '22023';
    end if;
    with base as (
        select a.id, a.appointment_code, a.clinic_id, a.doctor_id, a.appointment_start, a.cancelled_at,
               nullif(btrim(a.cancellation_reason), '') as reason, cs.service_id as service_id,
               coalesce(ev.actor_role, 'unknown') as actor_role
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        left join lateral (
            select coalesce(h.new_values ->> 'actor_role', ua.role) as actor_role
            from public.appointment_history h
            left join public.user_accounts ua on ua.id = h.changed_by
            where h.appointment_id = a.id and h.action = 'appointment_cancelled'
            order by h.created_at desc limit 1) ev on true
        where a.status = 'cancelled' and a.cancelled_at >= v_start and a.cancelled_at < v_end
          and (p_clinic is null or a.clinic_id = p_clinic)
          and (p_doctor is null or a.doctor_id = p_doctor)
          and (p_service is null or cs.service_id = p_service)
    ), f as (
        select * from base b
        where (p_actor is null or b.actor_role = p_actor)
          and (v_reason is null or b.reason ilike '%' || v_reason || '%')
    ), periods as (
        select generate_series(date_trunc(v_grp, p_from::timestamp), p_to::timestamp, v_step) as p
    )
    select jsonb_build_object(
        'total', (select count(*) from f),
        'patient', (select count(*) from f where actor_role = 'patient'),
        'staff', (select count(*) from f where actor_role in ('doctor', 'receptionist', 'admin')),
        'unknown_actor', (select count(*) from f where actor_role = 'unknown'),
        'series', (select coalesce(jsonb_agg(jsonb_build_object('period', to_char(pe.p, 'YYYY-MM-DD'), 'count', coalesce(c.n, 0)) order by pe.p), '[]'::jsonb)
                   from periods pe
                   left join (select date_trunc(v_grp, x.cancelled_at at time zone 'Asia/Colombo') as p, count(*) as n from f x group by 1) c on c.p = pe.p),
        'reasons', (select coalesce(jsonb_agg(jsonb_build_object('reason', g.reason, 'count', g.n) order by g.n desc, g.reason), '[]'::jsonb)
                    from (select coalesce(min(reason), 'Not recorded') as reason, count(*) as n
                          from f group by coalesce(lower(reason), '') order by n desc limit 50) g),
        'by_clinic', (select coalesce(jsonb_agg(jsonb_build_object('clinic', g.name, 'count', g.n) order by g.n desc, g.name), '[]'::jsonb)
                      from (select c.name, count(*) as n from f x join public.clinics c on c.id = x.clinic_id group by c.id, c.name) g),
        'rows', (select coalesce(jsonb_agg(to_jsonb(r) - 'sort_at' order by r.sort_at desc, r.id), '[]'::jsonb)
                 from (select x.id, x.appointment_code as code,
                              to_char(x.appointment_start at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as scheduled,
                              to_char(x.cancelled_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as cancelled_at,
                              c.name as clinic, dp.full_name as doctor, hs.name as service,
                              x.actor_role, coalesce(x.reason, 'Not recorded') as reason, x.cancelled_at as sort_at
                       from f x
                       join public.clinics c on c.id = x.clinic_id
                       join public.doctor_profiles dp on dp.id = x.doctor_id
                       join public.healthcare_services hs on hs.id = x.service_id
                       order by x.cancelled_at desc, x.id limit v_lim offset v_off) r)
    ) into result;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_report_cancellations(p_from date, p_to date, p_clinic uuid, p_doctor uuid, p_service uuid, p_actor text, p_reason text, p_group text, p_limit integer, p_offset integer) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_report_cancellations(p_from date, p_to date, p_clinic uuid, p_doctor uuid, p_service uuid, p_actor text, p_reason text, p_group text, p_limit integer, p_offset integer) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_report_clinics(p_from date, p_to date, p_clinic uuid DEFAULT NULL::uuid, p_doctor uuid DEFAULT NULL::uuid, p_service uuid DEFAULT NULL::uuid, p_group text DEFAULT 'week'::text, p_hide_empty boolean DEFAULT false, p_limit integer DEFAULT 15, p_offset integer DEFAULT 0)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_start timestamptz := p_from::timestamp at time zone 'Asia/Colombo';
    v_end timestamptz := (p_to + 1)::timestamp at time zone 'Asia/Colombo';
    v_grp text := case when p_group in ('day', 'month') then p_group else 'week' end;
    v_step interval := case when p_group = 'day' then interval '1 day' when p_group = 'month' then interval '1 month' else interval '1 week' end;
    v_lim integer := least(greatest(coalesce(p_limit, 15), 1), 500);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
begin
    perform doctor_internal.report_validate(p_from, p_to, p_clinic, p_doctor, p_service);
    with base as (
        select a.id, a.appointment_code, a.patient_id, a.doctor_id, a.clinic_id, a.status, a.appointment_start, cs.service_id as service_id
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        where a.appointment_start >= v_start and a.appointment_start < v_end
          and (p_clinic is null or a.clinic_id = p_clinic)
          and (p_doctor is null or a.doctor_id = p_doctor)
          and (p_service is null or cs.service_id = p_service)
    ), per_clinic as (
        select c.id, c.clinic_code, c.name, c.status as clinic_status,
               count(b.id) as total,
               count(b.id) filter (where b.status = 'pending') as pending,
               count(b.id) filter (where b.status = 'confirmed') as confirmed,
               count(b.id) filter (where b.status = 'in_progress') as in_progress,
               count(b.id) filter (where b.status = 'completed') as completed,
               count(b.id) filter (where b.status = 'cancelled') as cancelled,
               count(b.id) filter (where b.status = 'no_show') as no_show,
               count(distinct b.patient_id) as patients, count(distinct b.doctor_id) as doctors
        from public.clinics c left join base b on b.clinic_id = c.id
        where p_clinic is null or c.id = p_clinic
        group by c.id, c.clinic_code, c.name, c.status
    ), shown as (
        select * from per_clinic where not coalesce(p_hide_empty, false) or total > 0
    ), top5 as (
        select id, name from per_clinic where total > 0 order by total desc, name limit 5
    ), periods as (
        select generate_series(date_trunc(v_grp, p_from::timestamp), p_to::timestamp, v_step) as p
    )
    select jsonb_build_object(
        'overall', jsonb_build_object(
            'total', (select count(*) from base),
            'completed', (select count(*) from base where status = 'completed'),
            'cancelled', (select count(*) from base where status = 'cancelled'),
            'no_show', (select count(*) from base where status = 'no_show'),
            'distinct_patients', (select count(distinct patient_id) from base),
            'clinics_with_appointments', (select count(*) from per_clinic where total > 0)),
        'clinics', (select coalesce(jsonb_agg(to_jsonb(s) order by s.total desc, s.name), '[]'::jsonb) from shown s),
        'series', (select coalesce(jsonb_agg(jsonb_build_object('period', to_char(pe.p, 'YYYY-MM-DD'), 'clinic', t.name, 'count', coalesce(c.n, 0)) order by pe.p, t.name), '[]'::jsonb)
                   from periods pe cross join top5 t
                   left join (select date_trunc(v_grp, b.appointment_start at time zone 'Asia/Colombo') as p, b.clinic_id, count(*) as n from base b group by 1, 2) c
                          on c.p = pe.p and c.clinic_id = t.id),
        'row_total', case when p_clinic is null then 0 else (select count(*) from base) end,
        'rows', case when p_clinic is null then '[]'::jsonb else
                (select coalesce(jsonb_agg(to_jsonb(r) - 'sort_at' order by r.sort_at desc, r.id), '[]'::jsonb)
                 from (select b.id, b.appointment_code as code,
                              to_char(b.appointment_start at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as scheduled,
                              pp.patient_code, dp.full_name as doctor, hs.name as service, b.status, b.appointment_start as sort_at
                       from base b
                       join public.patient_profiles pp on pp.id = b.patient_id
                       join public.doctor_profiles dp on dp.id = b.doctor_id
                       join public.healthcare_services hs on hs.id = b.service_id
                       order by b.appointment_start desc, b.id limit v_lim offset v_off) r) end
    ) into result;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_report_clinics(p_from date, p_to date, p_clinic uuid, p_doctor uuid, p_service uuid, p_group text, p_hide_empty boolean, p_limit integer, p_offset integer) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_report_clinics(p_from date, p_to date, p_clinic uuid, p_doctor uuid, p_service uuid, p_group text, p_hide_empty boolean, p_limit integer, p_offset integer) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_report_services(p_from date, p_to date, p_clinic uuid DEFAULT NULL::uuid, p_service uuid DEFAULT NULL::uuid, p_group text DEFAULT 'week'::text, p_compare boolean DEFAULT false)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_len integer := (p_to - p_from) + 1;
    v_prev_from date := p_from - ((p_to - p_from) + 1);
    v_prev_to date := p_from - 1;
    v_start timestamptz := p_from::timestamp at time zone 'Asia/Colombo';
    v_end timestamptz := (p_to + 1)::timestamp at time zone 'Asia/Colombo';
    v_pstart timestamptz := (p_from - ((p_to - p_from) + 1))::timestamp at time zone 'Asia/Colombo';
    v_grp text := case when p_group in ('day', 'month') then p_group else 'week' end;
    v_step interval := case when p_group = 'day' then interval '1 day' when p_group = 'month' then interval '1 month' else interval '1 week' end;
begin
    perform doctor_internal.report_validate(p_from, p_to, p_clinic, null, p_service);
    with scope as (
        select a.id, a.status, a.clinic_id, a.appointment_start, cs.service_id as service_id
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        where a.appointment_start >= v_pstart and a.appointment_start < v_end
          and (p_clinic is null or a.clinic_id = p_clinic)
          and (p_service is null or cs.service_id = p_service)
    ), cur as (
        select * from scope where appointment_start >= v_start
    ), prev as (
        select * from scope where appointment_start < v_start
    ), svc as (
        select hs.id, hs.name,
               count(c.id) as total,
               count(c.id) filter (where c.status = 'completed') as completed,
               count(c.id) filter (where c.status = 'cancelled') as cancelled,
               (select count(*) from prev pv where pv.service_id = hs.id) as prev_total
        from public.healthcare_services hs
        left join cur c on c.service_id = hs.id
        group by hs.id, hs.name
    ), shown as (
        select * from svc where total > 0 or (coalesce(p_compare, false) and prev_total > 0)
    ), grand as (
        select coalesce(sum(total), 0) as n, coalesce(sum(prev_total), 0) as pn from shown
    ), top5 as (
        select id, name from svc where total > 0 order by total desc, name limit 5
    ), periods as (
        select generate_series(date_trunc(v_grp, p_from::timestamp), p_to::timestamp, v_step) as p
    )
    select jsonb_build_object(
        'total', (select n from grand),
        'previous_total', case when coalesce(p_compare, false) then (select pn from grand) end,
        'previous_from', case when coalesce(p_compare, false) then to_char(v_prev_from, 'YYYY-MM-DD') end,
        'previous_to', case when coalesce(p_compare, false) then to_char(v_prev_to, 'YYYY-MM-DD') end,
        'services', (select coalesce(jsonb_agg(jsonb_build_object(
                        'id', s.id, 'name', s.name, 'total', s.total, 'completed', s.completed, 'cancelled', s.cancelled,
                        'share', case when g.n = 0 then null else round(100.0 * s.total / g.n, 1) end,
                        'previous', case when coalesce(p_compare, false) then s.prev_total end)
                        order by s.total desc, s.name), '[]'::jsonb)
                     from shown s cross join grand g),
        'trend', (select coalesce(jsonb_agg(jsonb_build_object('period', to_char(pe.p, 'YYYY-MM-DD'), 'service', t.name, 'count', coalesce(c.n, 0)) order by pe.p, t.name), '[]'::jsonb)
                  from periods pe cross join top5 t
                  left join (select date_trunc(v_grp, x.appointment_start at time zone 'Asia/Colombo') as p, x.service_id, count(*) as n from cur x group by 1, 2) c
                         on c.p = pe.p and c.service_id = t.id),
        'by_clinic', (select coalesce(jsonb_agg(jsonb_build_object('clinic', g.clinic, 'service', g.service, 'count', g.n) order by g.clinic, g.service), '[]'::jsonb)
                      from (select cl.name as clinic, t.name as service, count(*) as n
                            from cur x join top5 t on t.id = x.service_id join public.clinics cl on cl.id = x.clinic_id
                            group by cl.id, cl.name, t.name) g)
    ) into result;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_report_services(p_from date, p_to date, p_clinic uuid, p_service uuid, p_group text, p_compare boolean) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_report_services(p_from date, p_to date, p_clinic uuid, p_service uuid, p_group text, p_compare boolean) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_set_account_status(p_account uuid, p_status text, p_reason text)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_actor uuid := auth.uid();
    v_reason text := btrim(coalesce(p_reason, ''));
    v_old text;
    v_level text;
    v_remaining integer;
begin
    perform doctor_internal.require_system_admin();
    if p_status not in ('inactive', 'active') then
        raise exception 'Unknown account status.' using errcode = '22023';
    end if;
    if char_length(v_reason) < 5 or char_length(v_reason) > 500 then
        raise exception 'Enter a reason of 5 to 500 characters.' using errcode = '22023';
    end if;
    if p_status = 'inactive' and p_account = v_actor then
        raise exception 'You cannot deactivate your own account in this module.' using errcode = '22023';
    end if;
    perform 1 from public.user_accounts ua join public.admin_profiles ap on ap.account_id = ua.id
    where ap.admin_level = 'system' order by ua.id for update of ua;
    select ua.status, ap.admin_level into v_old, v_level
    from public.user_accounts ua left join public.admin_profiles ap on ap.account_id = ua.id
    where ua.id = p_account for update of ua;
    if not found then
        raise exception 'Account not found.' using errcode = 'P0002';
    end if;
    if v_old = p_status then
        raise exception 'The account is already %.', case p_status when 'inactive' then 'deactivated' else 'enabled' end using errcode = '22023';
    end if;
    if p_status = 'inactive' and v_level = 'system' then
        select count(*) into v_remaining from public.user_accounts ua join public.admin_profiles ap on ap.account_id = ua.id
        where ap.admin_level = 'system' and ua.status = 'active' and ua.id <> p_account;
        if v_remaining = 0 then
            raise exception 'The last enabled system administrator cannot be deactivated.' using errcode = '22023';
        end if;
    end if;
    update public.user_accounts
    set status = p_status,
        password_session_floor = case when p_status = 'inactive' then now() else password_session_floor end
    where id = p_account;
    insert into public.account_management_events(target_id, actor_id, action, reason, details)
    values (p_account, v_actor, case p_status when 'inactive' then 'deactivated' else 'reactivated' end, v_reason,
            jsonb_build_object('previous_status', v_old, 'new_status', p_status));
    perform doctor_internal.audit(case p_status when 'inactive' then 'account_deactivated' else 'account_reactivated' end,
                                  'user_account', p_account, array['status']);
    return jsonb_build_object('account_id', p_account, 'status', p_status);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_set_account_status(p_account uuid, p_status text, p_reason text) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_set_account_status(p_account uuid, p_status text, p_reason text) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid DEFAULT NULL::uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
    v_name text := btrim(coalesce(p_full_name, ''));
    v_contact text := nullif(btrim(coalesce(p_contact, '')), '');
    v_old public.admin_profiles;
    v_fields text[] := '{}';
begin
    perform doctor_internal.require_system_admin();
    if p_request_key is not null and exists (
        select 1 from public.notifications where recipient_id = v_me and event_key = 'profile-update:' || p_request_key) then
        return jsonb_build_object('duplicate', true, 'changed', false);
    end if;
    if char_length(v_name) < 2 or char_length(v_name) > 120 then
        raise exception 'Enter a full name of 2 to 120 characters.' using errcode = '22023';
    end if;
    if v_contact is not null and v_contact !~ '^[0-9+()\-\s]{7,20}$' then
        raise exception 'Use 7 to 20 digits, spaces, +, - or brackets for the contact number.' using errcode = '22023';
    end if;
    select * into v_old from public.admin_profiles where account_id = v_me for update;
    if v_old.full_name is distinct from v_name then
        v_fields := pg_catalog.array_append(v_fields, 'full name');
    end if;
    if v_old.contact_number is distinct from v_contact then
        v_fields := pg_catalog.array_append(v_fields, 'contact number');
    end if;
    if cardinality(v_fields) = 0 then
        return jsonb_build_object('duplicate', false, 'changed', false);
    end if;
    update public.admin_profiles set full_name = v_name, contact_number = v_contact, updated_at = now() where account_id = v_me;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (v_me, v_me, 'profile-update:' || coalesce(p_request_key::text, extensions.gen_random_uuid()::text), 'profile_updated',
            'Profile updated', 'Your profile was updated: ' || array_to_string(v_fields, ', ') || '.', 'profile', v_me)
    on conflict (recipient_id, event_key) do nothing;
    perform doctor_internal.audit('admin_profile_updated', 'admin_profile', v_me, v_fields);
    return jsonb_build_object('duplicate', false, 'changed', true);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_user_detail(p_account uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_me uuid := auth.uid();
    v_status text;
    v_level text;
    v_remaining integer;
begin
    perform doctor_internal.require_system_admin();
    select ua.status, ap.admin_level into v_status, v_level
    from public.user_accounts ua left join public.admin_profiles ap on ap.account_id = ua.id where ua.id = p_account;
    if not found then
        raise exception 'Account not found.' using errcode = 'P0002';
    end if;
    select count(*) into v_remaining from public.user_accounts ua join public.admin_profiles ap on ap.account_id = ua.id
    where ap.admin_level = 'system' and ua.status = 'active' and ua.id <> p_account;
    select jsonb_build_object(
        'id', ua.id,
        'reference', coalesce(dp.doctor_code, pp.patient_code, 'USR-' || upper(left(ua.id::text, 8))),
        'name', coalesce(dp.full_name, pp.full_name, ap.full_name, au.email::text),
        'email', au.email::text,
        'contact', coalesce(dp.contact_number, pp.contact_number, ap.contact_number),
        'role', ua.role, 'role_label', doctor_internal.role_label(ua.role, ap.admin_level),
        'status', ua.status, 'must_change_password', ua.must_change_password,
        'created', to_char(ua.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'created_by', (select coalesce(cp.full_name, cu.email::text) from public.admin_profiles cp
                       join auth.users cu on cu.id = cp.account_id where cp.account_id = ap.created_by),
        'last_login', to_char(au.last_sign_in_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'clinics', (select coalesce(jsonb_agg(jsonb_build_object('name', c.name, 'code', c.clinic_code) order by c.name), '[]'::jsonb)
                    from (select cs.clinic_id from public.doctor_clinic_assignments dca
                          join public.doctor_profiles d2 on d2.id = dca.doctor_id
                          join public.clinic_services cs on cs.id = dca.clinic_service_id
                          where d2.account_id = ua.id and dca.status = 'active'
                          union select clinic_id from public.admin_clinic_assignments where account_id = ua.id) x
                    join public.clinics c on c.id = x.clinic_id),
        'deactivation', case when ua.status = 'inactive' then (
            select jsonb_build_object('at', to_char(e.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'), 'reason', e.reason,
                   'by', (select coalesce(a2.full_name, u2.email::text) from auth.users u2 left join public.admin_profiles a2 on a2.account_id = u2.id where u2.id = e.actor_id))
            from public.account_management_events e where e.target_id = ua.id and e.action = 'deactivated'
            order by e.created_at desc limit 1) end,
        'upcoming_appointments', case
            when pp.id is not null then (select count(*) from public.appointments a where a.patient_id = pp.id and a.appointment_start > now() and a.status in ('pending', 'confirmed'))
            when dp.id is not null then (select count(*) from public.appointments a where a.doctor_id = dp.id and a.appointment_start > now() and a.status in ('pending', 'confirmed'))
            end,
        'history', (select coalesce(jsonb_agg(jsonb_build_object(
                        'at', to_char(e.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'), 'action', e.action, 'reason', e.reason,
                        'by', (select coalesce(a3.full_name, u3.email::text) from auth.users u3 left join public.admin_profiles a3 on a3.account_id = u3.id where u3.id = e.actor_id),
                        'details', e.details) order by e.created_at desc), '[]'::jsonb)
                    from (select * from public.account_management_events where target_id = ua.id order by created_at desc limit 20) e),
        'is_self', (ua.id = v_me),
        'can_deactivate', (ua.status = 'active' and ua.id <> v_me and not (v_level = 'system' and v_remaining = 0)),
        'can_reactivate', (ua.status = 'inactive'),
        'block_reason', case
            when ua.status = 'inactive' then null
            when ua.id = v_me then 'You cannot deactivate your own account in this module.'
            when v_level = 'system' and v_remaining = 0 then 'This is the last enabled system administrator, so it cannot be deactivated.'
            end
    ) into result
    from public.user_accounts ua
    join auth.users au on au.id = ua.id
    left join public.doctor_profiles dp on dp.account_id = ua.id
    left join public.patient_profiles pp on pp.account_id = ua.id
    left join public.admin_profiles ap on ap.account_id = ua.id
    where ua.id = p_account;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_user_detail(p_account uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_user_detail(p_account uuid) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_users_overview(p_search text DEFAULT NULL::text, p_role text DEFAULT NULL::text, p_status text DEFAULT NULL::text, p_clinic uuid DEFAULT NULL::uuid, p_from date DEFAULT NULL::date, p_to date DEFAULT NULL::date, p_sort text DEFAULT 'created'::text, p_dir text DEFAULT 'desc'::text, p_limit integer DEFAULT 10, p_offset integer DEFAULT 0)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_search text := nullif(btrim(coalesce(p_search, '')), '');
    v_sort text := case when p_sort in ('name', 'email', 'role', 'status', 'created', 'last_login') then p_sort else 'created' end;
    v_dir text := case when p_dir = 'asc' then 'asc' else 'desc' end;
    v_lim integer := least(greatest(coalesce(p_limit, 10), 1), 100);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
begin
    perform doctor_internal.require_system_admin();
    if p_role is not null and p_role not in ('patient', 'doctor', 'receptionist', 'clinic_admin', 'system_admin', 'legacy_admin') then
        raise exception 'Unknown role filter.' using errcode = '22023';
    end if;
    if p_status is not null and p_status not in ('active', 'inactive') then
        raise exception 'Unknown status filter.' using errcode = '22023';
    end if;
    if p_from is not null and p_to is not null and p_from > p_to then
        raise exception 'The start date must be on or before the end date.' using errcode = '22023';
    end if;
    with accounts as (
        select ua.id, ua.role, ua.status, ua.created_at, au.email::text as email, au.last_sign_in_at,
               coalesce(dp.full_name, pp.full_name, ap.full_name, au.email::text) as name,
               coalesce(dp.doctor_code, pp.patient_code, 'USR-' || upper(left(ua.id::text, 8))) as reference,
               doctor_internal.role_label(ua.role, ap.admin_level) as role_label
        from public.user_accounts ua
        join auth.users au on au.id = ua.id
        left join public.doctor_profiles dp on dp.account_id = ua.id
        left join public.patient_profiles pp on pp.account_id = ua.id
        left join public.admin_profiles ap on ap.account_id = ua.id
    ), account_clinics as (
        select dp.account_id, cs.clinic_id
        from public.doctor_clinic_assignments dca
        join public.doctor_profiles dp on dp.id = dca.doctor_id
        join public.clinic_services cs on cs.id = dca.clinic_service_id
        where dca.status = 'active'
        union
        select account_id, clinic_id from public.admin_clinic_assignments
    ), f as (
        select a.* from accounts a
        where (p_role is null or a.role_label = p_role)
          and (p_status is null or a.status = p_status)
          and (p_clinic is null or exists (select 1 from account_clinics c where c.account_id = a.id and c.clinic_id = p_clinic))
          and (p_from is null or (a.created_at at time zone 'Asia/Colombo')::date >= p_from)
          and (p_to is null or (a.created_at at time zone 'Asia/Colombo')::date <= p_to)
          and (v_search is null or a.name ilike '%' || v_search || '%' or a.email ilike '%' || v_search || '%'
               or a.reference ilike '%' || v_search || '%' or a.id::text ilike v_search || '%')
    )
    select jsonb_build_object(
        'totals', (select jsonb_build_object('total', count(*), 'active', count(*) filter (where status = 'active'),
                                              'inactive', count(*) filter (where status = 'inactive')) from accounts),
        'matching', (select count(*) from f),
        'rows', (select coalesce(jsonb_agg(to_jsonb(r) - 'k_text' - 'k_num' order by
                        case when v_dir = 'asc' then r.k_text end asc nulls last, case when v_dir = 'desc' then r.k_text end desc nulls last,
                        case when v_dir = 'asc' then r.k_num end asc nulls last, case when v_dir = 'desc' then r.k_num end desc nulls last, r.id), '[]'::jsonb)
                 from (select x.id, x.reference, x.name, x.email, x.role, x.role_label, x.status,
                              (select string_agg(c.name, ', ' order by c.name) from account_clinics ac
                               join public.clinics c on c.id = ac.clinic_id where ac.account_id = x.id) as clinics,
                              to_char(x.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD') as created,
                              to_char(x.last_sign_in_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as last_login,
                              (x.last_sign_in_at is not null) as signed_in,
                              case v_sort when 'name' then x.name when 'email' then x.email when 'role' then x.role_label when 'status' then x.status end as k_text,
                              case v_sort when 'created' then extract(epoch from x.created_at) when 'last_login' then extract(epoch from x.last_sign_in_at) end as k_num
                       from f x
                       order by
                        case when v_dir = 'asc' then (case v_sort when 'name' then x.name when 'email' then x.email when 'role' then x.role_label when 'status' then x.status end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'name' then x.name when 'email' then x.email when 'role' then x.role_label when 'status' then x.status end) end desc nulls last,
                        case when v_dir = 'asc' then (case v_sort when 'created' then extract(epoch from x.created_at) when 'last_login' then extract(epoch from x.last_sign_in_at) end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'created' then extract(epoch from x.created_at) when 'last_login' then extract(epoch from x.last_sign_in_at) end) end desc nulls last,
                        x.id
                       limit v_lim offset v_off) r)
    ) into result;
    return result;
end
$function$;
REVOKE ALL ON FUNCTION public.admin_users_overview(p_search text, p_role text, p_status text, p_clinic uuid, p_from date, p_to date, p_sort text, p_dir text, p_limit integer, p_offset integer) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_users_overview(p_search text, p_role text, p_status text, p_clinic uuid, p_from date, p_to date, p_sort text, p_dir text, p_limit integer, p_offset integer) TO authenticated;

CREATE OR REPLACE FUNCTION public.mark_admin_notifications_read()
 RETURNS bigint
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    caller_id uuid := auth.uid();
    affected_rows bigint;
begin
    if caller_id is null or doctor_internal.role() is distinct from 'admin' then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    update public.notifications set is_read = true, read_at = pg_catalog.statement_timestamp()
    where recipient_id = caller_id and not is_read;
    get diagnostics affected_rows = row_count;
    return affected_rows;
end
$function$;
REVOKE ALL ON FUNCTION public.mark_admin_notifications_read() FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.mark_admin_notifications_read() TO authenticated;

COMMIT;
