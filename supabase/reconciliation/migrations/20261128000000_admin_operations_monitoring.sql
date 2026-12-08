-- Admin operations monitoring: read-only, admin-only aggregate functions.
-- Admins cannot read appointments, accounts or audit logs through table policies,
-- so these SECURITY DEFINER functions return operational summaries only.
-- No consultation notes, diagnoses or NIC numbers are exposed.

create or replace function doctor_internal.require_admin() returns void
language plpgsql stable security definer set search_path = '' as $$
begin
    if doctor_internal.role() is distinct from 'admin' then
        raise exception 'Access denied' using errcode = '42501';
    end if;
end
$$;

-- 1. Appointment activity -----------------------------------------------------
create or replace function public.admin_monitor_appointments(
    p_from date, p_to date, p_clinic uuid default null, p_doctor uuid default null,
    p_service uuid default null, p_status text default null, p_group text default 'day',
    p_limit integer default 10, p_offset integer default 0)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare
    result jsonb;
    v_lim integer := least(greatest(coalesce(p_limit, 10), 1), 100);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
    v_grp text := case when p_group = 'week' then 'week' else 'day' end;
begin
    perform doctor_internal.require_admin();
    with base as (
        select a.*, cs.service_id as service_id,
               (a.appointment_start at time zone 'Asia/Colombo')::date as local_day
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        where (a.appointment_start at time zone 'Asia/Colombo')::date between p_from and p_to
          and (p_clinic is null or a.clinic_id = p_clinic)
          and (p_doctor is null or a.doctor_id = p_doctor)
          and (p_service is null or cs.service_id = p_service)
    ), listed as (
        select * from base where p_status is null or status = p_status
    )
    select jsonb_build_object(
        'total', (select count(*) from base),
        'by_status', (select coalesce(jsonb_object_agg(s.status, s.n), '{}'::jsonb)
                      from (select status, count(*) as n from base group by status) s),
        'reasons', (select coalesce(jsonb_agg(jsonb_build_object('reason', r.reason, 'count', r.n) order by r.n desc, r.reason), '[]'::jsonb)
                    from (select coalesce(nullif(btrim(cancellation_reason), ''), 'No reason recorded') as reason, count(*) as n
                          from base where status = 'cancelled' group by 1 order by n desc limit 10) r),
        'daily', (select coalesce(jsonb_agg(jsonb_build_object('period', d.period, 'total', d.total, 'cancelled', d.cancelled) order by d.period), '[]'::jsonb)
                  from (select to_char(date_trunc(v_grp, local_day::timestamp)::date, 'YYYY-MM-DD') as period,
                               count(*) as total, count(*) filter (where status = 'cancelled') as cancelled
                        from base group by 1) d),
        'utilisation', (select coalesce(jsonb_agg(to_jsonb(u) order by u.utilisation desc nulls last, u.doctor), '[]'::jsonb)
                        from (select dp.full_name as doctor, c.name as clinic,
                                     count(*) filter (where s.status in ('available', 'booked', 'held')) as total_slots,
                                     count(*) filter (where s.status in ('booked', 'held')) as booked_slots,
                                     count(*) filter (where s.status = 'available') as available_slots,
                                     round(100.0 * count(*) filter (where s.status in ('booked', 'held'))
                                           / nullif(count(*) filter (where s.status in ('available', 'booked', 'held')), 0), 1) as utilisation
                              from public.appointment_slots s
                              join public.doctor_profiles dp on dp.id = s.doctor_id
                              join public.clinics c on c.id = s.clinic_id
                              join public.doctor_schedules ds on ds.id = s.schedule_id
                              where (s.start_at at time zone 'Asia/Colombo')::date between p_from and p_to
                                and (p_clinic is null or s.clinic_id = p_clinic)
                                and (p_doctor is null or s.doctor_id = p_doctor)
                                and (p_service is null or exists (
                                      select 1 from public.clinic_services x
                                      where x.service_id = p_service and x.id = any (ds.clinic_service_ids)))
                              group by dp.id, c.id, dp.full_name, c.name
                              limit 100) u),
        'list_total', (select count(*) from listed),
        'rows', (select coalesce(jsonb_agg(to_jsonb(r) - 'sort_at' order by r.sort_at desc), '[]'::jsonb)
                 from (select l.id, l.appointment_code as code, pp.full_name as patient, dp.full_name as doctor,
                              c.name as clinic, hs.name as service, l.status,
                              to_char(l.appointment_start at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as starts_at,
                              l.appointment_start as sort_at
                       from listed l
                       join public.patient_profiles pp on pp.id = l.patient_id
                       join public.doctor_profiles dp on dp.id = l.doctor_id
                       join public.clinics c on c.id = l.clinic_id
                       join public.healthcare_services hs on hs.id = l.service_id
                       order by l.appointment_start desc, l.id
                       limit v_lim offset v_off) r)
    ) into result;
    return result;
end
$$;

-- 2. Service demand -----------------------------------------------------------
create or replace function public.admin_monitor_services(
    p_from date, p_to date, p_clinic uuid default null, p_group text default 'week')
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare
    result jsonb;
    v_grp text := case when p_group = 'month' then 'month' else 'week' end;
begin
    perform doctor_internal.require_admin();
    with base as (
        select a.id, a.status, a.clinic_id, cs.service_id as service_id,
               (a.appointment_start at time zone 'Asia/Colombo')::date as local_day
        from public.appointments a
        join public.clinic_services cs on cs.id = a.clinic_service_id
        where (a.appointment_start at time zone 'Asia/Colombo')::date between p_from and p_to
          and (p_clinic is null or a.clinic_id = p_clinic)
    ), counts as (
        select service_id, count(*) as total,
               count(*) filter (where status = 'completed') as completed,
               count(*) filter (where status = 'cancelled') as cancelled
        from base group by service_id
    ), slot_counts as (
        select cs.service_id,
               count(*) filter (where s.status in ('booked', 'held')) as booked_slots,
               count(*) filter (where s.status = 'available') as available_slots
        from public.appointment_slots s
        join public.doctor_schedules ds on ds.id = s.schedule_id
        cross join lateral unnest(ds.clinic_service_ids) as sid(id)
        join public.clinic_services cs on cs.id = sid.id
        where (s.start_at at time zone 'Asia/Colombo')::date between p_from and p_to
          and (p_clinic is null or s.clinic_id = p_clinic)
        group by cs.service_id
    ), svc as (
        select hs.id, hs.service_code, hs.name, hs.status,
               coalesce(c.total, 0) as total, coalesce(c.completed, 0) as completed,
               coalesce(c.cancelled, 0) as cancelled,
               coalesce(sc.booked_slots, 0) as booked_slots, coalesce(sc.available_slots, 0) as available_slots
        from public.healthcare_services hs
        left join counts c on c.service_id = hs.id
        left join slot_counts sc on sc.service_id = hs.id
    ), grand as (
        select coalesce(sum(total), 0) as n from svc
    ), top5 as (
        select id from svc where total > 0 order by total desc, name limit 5
    )
    select jsonb_build_object(
        'total', (select n from grand),
        'services', (select coalesce(jsonb_agg(jsonb_build_object(
                        'id', s.id, 'code', s.service_code, 'name', s.name, 'status', s.status,
                        'total', s.total, 'completed', s.completed, 'cancelled', s.cancelled,
                        'share', case when g.n = 0 then 0 else round(100.0 * s.total / g.n, 1) end,
                        'booked_slots', s.booked_slots, 'available_slots', s.available_slots)
                        order by s.total desc, s.name), '[]'::jsonb)
                     from svc s cross join grand g),
        'trend', (select coalesce(jsonb_agg(jsonb_build_object('period', t.period, 'service', t.name, 'count', t.n) order by t.period, t.name), '[]'::jsonb)
                  from (select to_char(date_trunc(v_grp, b.local_day::timestamp)::date, 'YYYY-MM-DD') as period, hs.name, count(*) as n
                        from base b join public.healthcare_services hs on hs.id = b.service_id
                        where b.service_id in (select id from top5) group by 1, 2) t),
        'by_clinic', (select coalesce(jsonb_agg(jsonb_build_object('clinic', t.clinic, 'service', t.service, 'count', t.n) order by t.clinic, t.service), '[]'::jsonb)
                      from (select c.name as clinic, hs.name as service, count(*) as n
                            from base b
                            join public.clinics c on c.id = b.clinic_id
                            join public.healthcare_services hs on hs.id = b.service_id
                            where b.service_id in (select id from top5) group by 1, 2) t)
    ) into result;
    return result;
end
$$;

-- 3. User activity ------------------------------------------------------------
-- "Active" means the account signed in within p_inactive_days (auth.users.last_sign_in_at).
-- The activity log reads audit_logs, which only contains actions the application records.
create or replace function public.admin_monitor_users(
    p_from date, p_to date, p_role text default null, p_search text default null,
    p_inactive_days integer default 30, p_inactive_only boolean default false,
    p_log_search text default null, p_log_action text default null,
    p_log_from date default null, p_log_to date default null,
    p_acc_limit integer default 10, p_acc_offset integer default 0,
    p_log_limit integer default 10, p_log_offset integer default 0)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare
    result jsonb;
    v_days integer := least(greatest(coalesce(p_inactive_days, 30), 1), 365);
    v_acc_lim integer := least(greatest(coalesce(p_acc_limit, 10), 1), 100);
    v_acc_off integer := greatest(coalesce(p_acc_offset, 0), 0);
    v_log_lim integer := least(greatest(coalesce(p_log_limit, 10), 1), 100);
    v_log_off integer := greatest(coalesce(p_log_offset, 0), 0);
    v_search text := nullif(btrim(coalesce(p_search, '')), '');
    v_log_search text := nullif(btrim(coalesce(p_log_search, '')), '');
    v_log_action text := nullif(btrim(coalesce(p_log_action, '')), '');
begin
    perform doctor_internal.require_admin();
    with accounts as (
        select ua.id, ua.role, ua.status, ua.created_at, au.email::text as email, au.last_sign_in_at,
               coalesce(dp.full_name, pp.full_name, au.email::text) as display_name
        from public.user_accounts ua
        join auth.users au on au.id = ua.id
        left join public.doctor_profiles dp on dp.account_id = ua.id
        left join public.patient_profiles pp on pp.account_id = ua.id
    ), fa as (
        select * from accounts a
        where (p_role is null or a.role = p_role)
          and (v_search is null or a.display_name ilike '%' || v_search || '%' or a.email ilike '%' || v_search || '%')
          and (not coalesce(p_inactive_only, false) or a.last_sign_in_at is null
               or a.last_sign_in_at < now() - make_interval(days => v_days))
    ), lg as (
        select al.created_at, al.action, al.entity_type, al.entity_id, a.display_name, a.role
        from public.audit_logs al
        join accounts a on a.id = al.actor_id
        where (p_log_from is null or (al.created_at at time zone 'Asia/Colombo')::date >= p_log_from)
          and (p_log_to is null or (al.created_at at time zone 'Asia/Colombo')::date <= p_log_to)
          and (v_log_action is null or al.action = v_log_action)
          and (v_log_search is null or a.display_name ilike '%' || v_log_search || '%' or a.email ilike '%' || v_log_search || '%')
    )
    select jsonb_build_object(
        'roles', (select coalesce(jsonb_object_agg(r.role, jsonb_build_object('total', r.total, 'active', r.active, 'inactive', r.inactive)), '{}'::jsonb)
                  from (select role, count(*) as total,
                               count(*) filter (where status = 'active') as active,
                               count(*) filter (where status = 'inactive') as inactive
                        from accounts group by role) r),
        'new_registrations', (select count(*) from accounts
                              where (created_at at time zone 'Asia/Colombo')::date between p_from and p_to),
        'registrations', (select coalesce(jsonb_agg(jsonb_build_object('period', t.period, 'count', t.n) order by t.period), '[]'::jsonb)
                          from (select to_char(date_trunc('week', (created_at at time zone 'Asia/Colombo')::date::timestamp)::date, 'YYYY-MM-DD') as period,
                                       count(*) as n
                                from accounts
                                where (created_at at time zone 'Asia/Colombo')::date between p_from and p_to
                                group by 1) t),
        'recent_days', v_days,
        'signed_in_recently', (select count(*) from accounts
                               where last_sign_in_at >= now() - make_interval(days => v_days)),
        'accounts_total', (select count(*) from fa),
        'accounts', (select coalesce(jsonb_agg(to_jsonb(x) - 'sort_at' order by x.sort_at desc, x.id), '[]'::jsonb)
                     from (select f.id, f.display_name as name, f.role, f.email, f.status,
                                  to_char(f.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD') as created,
                                  to_char(f.last_sign_in_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as last_login,
                                  f.created_at as sort_at
                           from fa f order by f.created_at desc, f.id limit v_acc_lim offset v_acc_off) x),
        'actions', (select coalesce(jsonb_agg(a.action order by a.action), '[]'::jsonb)
                    from (select distinct action from public.audit_logs) a),
        'log_total', (select count(*) from lg),
        'log', (select coalesce(jsonb_agg(to_jsonb(x) - 'sort_at' order by x.sort_at desc), '[]'::jsonb)
                from (select to_char(l.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as time,
                             l.display_name as "user", l.role, l.action,
                             coalesce(
                                 case l.entity_type
                                     when 'appointment' then (select appointment_code from public.appointments where id = l.entity_id)
                                     when 'doctor_profile' then (select doctor_code from public.doctor_profiles where id = l.entity_id)
                                     when 'clinic' then (select clinic_code from public.clinics where id = l.entity_id)
                                 end,
                                 initcap(replace(l.entity_type, '_', ' ')) || ' ' || left(l.entity_id::text, 8)) as record,
                             l.created_at as sort_at
                      from lg l order by l.created_at desc limit v_log_lim offset v_log_off) x)
    ) into result;
    return result;
end
$$;

-- Permissions: only signed-in users may call; each function checks the admin role itself.
revoke all on function doctor_internal.require_admin() from public, anon, authenticated;
revoke all on function public.admin_monitor_appointments(date, date, uuid, uuid, uuid, text, text, integer, integer) from public, anon;
revoke all on function public.admin_monitor_services(date, date, uuid, text) from public, anon;
revoke all on function public.admin_monitor_users(date, date, text, text, integer, boolean, text, text, date, date, integer, integer, integer, integer) from public, anon;
grant execute on function public.admin_monitor_appointments(date, date, uuid, uuid, uuid, text, text, integer, integer) to authenticated;
grant execute on function public.admin_monitor_services(date, date, uuid, text) to authenticated;
grant execute on function public.admin_monitor_users(date, date, text, text, integer, boolean, text, text, date, date, integer, integer, integer, integer) to authenticated;