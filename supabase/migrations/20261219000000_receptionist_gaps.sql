-- Receptionist / clinic admin gap fixes (GAPS_BUILD.md).
-- G2: review and publish doctors at this clinic.
-- G4: pending bookings starting within 24 hours, with a "Remind doctor" action.
-- G5: pending bookings whose start time has passed are cancelled ("Not confirmed by the doctor in time").
-- Additive: new reception_* functions and new reception_internal helpers only. No table, policy or other
-- module's function changes. Every function derives the clinic from the caller (reception_internal.clinic()).
begin;
set local search_path = public, extensions, pg_catalog;

-- ---------------------------------------------------------------- G2: review and publish doctors
-- Fields the patient directory shows that the doctor must fill in before the clinic can publish them.
-- Full name and registration number are already required when the account is created. Photo and languages are optional.
create function reception_internal.profile_missing(d public.doctor_profiles) returns text[]
language sql immutable set search_path = '' as $$
    select array_remove(array[
        case when nullif(btrim(coalesce(d.designation, '')), '') is null then 'Designation' end,
        case when coalesce(cardinality(d.specialisations), 0) = 0 then 'Specialisations' end,
        case when d.qualifications is null or jsonb_typeof(d.qualifications) <> 'array'
            or d.qualifications = '[]'::jsonb then 'Qualifications' end,
        case when nullif(btrim(coalesce(d.biography, '')), '') is null then 'Biography' end
    ], null)
$$;

-- awaiting_sign_in | public | incomplete | ready
create function reception_internal.visibility_state(d public.doctor_profiles, must_change_password boolean) returns text
language sql immutable set search_path = '' as $$
    select case when must_change_password then 'awaiting_sign_in'
                when d.is_public then 'public'
                when cardinality(reception_internal.profile_missing(d)) > 0 then 'incomplete'
                else 'ready' end
$$;

-- A doctor with an active assignment at the caller's clinic, or "not found" (same answer for other clinics' doctors).
create function reception_internal.require_clinic_doctor(doctor uuid, clinic uuid) returns void
language plpgsql stable set search_path = '' as $$
begin
    if not exists (select 1 from public.doctor_clinic_assignments x join public.clinic_services k on k.id = x.clinic_service_id
        where x.doctor_id = doctor and k.clinic_id = clinic and x.status = 'active') then
        raise exception 'Doctor not found' using errcode = 'P0002';
    end if;
end
$$;

revoke all on function reception_internal.profile_missing(public.doctor_profiles),
    reception_internal.visibility_state(public.doctor_profiles, boolean),
    reception_internal.require_clinic_doctor(uuid, uuid) from public, anon, authenticated;

-- Same as the deployed reception_list_doctors, plus visibility, version and missing profile fields.
create or replace function public.reception_list_doctors()
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic();
begin
    return jsonb_build_object(
        'doctors', coalesce((select jsonb_agg(jsonb_build_object('id', d.id, 'code', d.doctor_code, 'full_name', d.full_name,
            'registration_number', d.registration_number, 'specialisations', d.specialisations, 'contact_number', d.contact_number,
            'account_status', u.status, 'must_change_password', u.must_change_password,
            'is_public', d.is_public, 'version', d.version,
            'visibility', reception_internal.visibility_state(d, u.must_change_password),
            'missing', to_jsonb(reception_internal.profile_missing(d)),
            'services', (select coalesce(jsonb_agg(jsonb_build_object('clinic_service_id', k.id, 'name', h.name)
                order by h.name), '[]'::jsonb) from public.doctor_clinic_assignments x
                join public.clinic_services k on k.id = x.clinic_service_id join public.healthcare_services h on h.id = k.service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic and x.status = 'active')) order by d.full_name)
            from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
            where exists (select 1 from public.doctor_clinic_assignments x join public.clinic_services k on k.id = x.clinic_service_id
                where x.doctor_id = d.id and k.clinic_id = my_clinic)), '[]'::jsonb),
        'services', coalesce((select jsonb_agg(jsonb_build_object('id', k.id, 'name', h.name) order by h.name)
            from public.clinic_services k join public.healthcare_services h on h.id = k.service_id
            where k.clinic_id = my_clinic and k.status = 'active' and h.status = 'active'), '[]'::jsonb)
    );
end
$$;

-- The doctor's profile as patients see it in the directory, with its review state. Active doctors here only.
create function public.reception_doctor_review(p_doctor uuid)
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); d public.doctor_profiles; u public.user_accounts;
begin
    perform reception_internal.require_clinic_doctor(p_doctor, my_clinic);
    select * into d from public.doctor_profiles where id = p_doctor;
    select * into u from public.user_accounts where id = d.account_id;
    return jsonb_build_object('id', d.id, 'code', d.doctor_code, 'full_name', d.full_name, 'designation', d.designation,
        'specialisations', d.specialisations, 'qualifications', d.qualifications, 'languages', d.languages,
        'biography', d.biography, 'has_picture', d.profile_picture_path is not null,
        'is_public', d.is_public, 'version', d.version, 'account_status', u.status,
        'visibility', reception_internal.visibility_state(d, u.must_change_password),
        'missing', to_jsonb(reception_internal.profile_missing(d)),
        'assignments', coalesce((select jsonb_agg(jsonb_build_object('clinic', c.name, 'service', h.name) order by c.name, h.name)
            from public.doctor_clinic_assignments a
            join public.clinic_services cs on cs.id = a.clinic_service_id
            join public.clinics c on c.id = cs.clinic_id
            join public.healthcare_services h on h.id = cs.service_id
            where a.doctor_id = d.id and a.status = 'active' and cs.status = 'active'
              and c.status = 'active' and h.status = 'active'), '[]'::jsonb));
end
$$;

-- Publish (is_public = true) or unpublish a doctor of this clinic. Visibility applies in every clinic.
-- Publishing is refused before the first sign-in, for a disabled account, or while the profile is incomplete.
create function public.reception_set_doctor_visibility(p_doctor uuid, p_visible boolean, p_version integer)
returns integer language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); d public.doctor_profiles; u public.user_accounts;
    missing text[]; new_version integer;
begin
    if p_visible is null then raise exception 'Choose publish or unpublish' using errcode = '22023'; end if;
    perform reception_internal.require_clinic_doctor(p_doctor, my_clinic);
    perform doctor_internal.lock_doctor(p_doctor);
    select * into d from public.doctor_profiles where id = p_doctor for update;
    if d.version is distinct from p_version then
        raise exception 'This doctor''s profile changed while you were viewing it. Reload and try again' using errcode = '40001';
    end if;
    if d.is_public = p_visible then
        raise exception '%', case when p_visible then 'This doctor is already public' else 'This doctor is already hidden from patients' end
            using errcode = '22023';
    end if;
    if p_visible then
        select * into u from public.user_accounts where id = d.account_id;
        if u.status <> 'active' then
            raise exception 'The doctor''s account is disabled. It cannot be published' using errcode = '22023';
        end if;
        if u.must_change_password then
            raise exception 'The doctor has not signed in and changed the temporary password yet' using errcode = '22023';
        end if;
        missing := reception_internal.profile_missing(d);
        if cardinality(missing) > 0 then
            raise exception 'The profile is incomplete. Missing: %', array_to_string(missing, ', ') using errcode = '22023';
        end if;
    end if;
    update public.doctor_profiles set is_public = p_visible, version = version + 1 where id = d.id returning version into new_version;
    perform doctor_internal.audit('visibility_changed', 'doctor_profile', d.id, array['is_public']);
    perform doctor_internal.notify(d.account_id, 'visibility:' || d.id || ':' || new_version, 'profile_visibility',
        case when p_visible then 'Your profile is now public' else 'Your profile was hidden from patients' end,
        case when p_visible
            then (select name from public.clinics where id = my_clinic) || ' reviewed your profile and published it. Patients can now find and book you.'
            else (select name from public.clinics where id = my_clinic) || ' hid your profile from patients. Contact the clinic for details.' end,
        'doctor_profile', d.id);
    return new_version;
end
$$;

-- ---------------------------------------------------------------- G4: pending bookings near start time
-- Same as the deployed reception_dashboard, plus 'awaiting_confirmation': pending bookings starting within
-- 24 hours, with the last reminder sent to the doctor (from the audit log).
create or replace function public.reception_dashboard()
returns jsonb language plpgsql stable security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); tz text := reception_internal.tz(my_clinic); today date; result jsonb;
begin
    today := (clock_timestamp() at time zone tz)::date;
    with todays as (
        select a.id, a.appointment_code, a.appointment_start, a.appointment_end, a.status,
               p.full_name as patient, d.full_name as doctor, h.name as service
        from public.appointments a
        join public.patient_profiles p on p.id = a.patient_id
        join public.doctor_profiles d on d.id = a.doctor_id
        join public.clinic_services cs on cs.id = a.clinic_service_id
        join public.healthcare_services h on h.id = cs.service_id
        where a.clinic_id = my_clinic
          and a.appointment_start >= (today::timestamp at time zone tz)
          and a.appointment_start < ((today + 1)::timestamp at time zone tz)
    ), needs_action as (
        -- Future bookings whose doctor no longer offers the service here, or is on approved leave that day.
        select a.id, a.appointment_code, a.appointment_start, d.full_name as doctor, a.doctor_id, 'doctor' as kind,
               case when not exists (select 1 from public.doctor_clinic_assignments x
                    where x.doctor_id = a.doctor_id and x.clinic_service_id = a.clinic_service_id and x.status = 'active')
                    then 'Doctor removed from this service' else 'Doctor on approved leave' end as issue
        from public.appointments a join public.doctor_profiles d on d.id = a.doctor_id
        where a.clinic_id = my_clinic and a.status in ('pending','confirmed')
          and a.appointment_start > clock_timestamp()
          and (not exists (select 1 from public.doctor_clinic_assignments x
                           where x.doctor_id = a.doctor_id and x.clinic_service_id = a.clinic_service_id and x.status = 'active')
               or exists (select 1 from public.doctor_leaves l
                          where l.doctor_id = a.doctor_id and l.status in ('approved','active')
                            and (l.clinic_id is null or l.clinic_id = my_clinic)
                            and (a.appointment_start at time zone tz)::date between l.start_date and l.end_date))
        union all
        -- G5: auto-cancelled in the last 7 days because the doctor never confirmed, until the patient books again here.
        select a.id, a.appointment_code, a.appointment_start, d.full_name, a.doctor_id, 'expired', 'Expired, not confirmed'
        from public.appointments a join public.doctor_profiles d on d.id = a.doctor_id
        where a.clinic_id = my_clinic and a.status = 'cancelled' and a.cancelled_at > clock_timestamp() - interval '7 days'
          and exists (select 1 from public.audit_logs l where l.entity_type = 'appointment' and l.entity_id = a.id
                      and l.action = 'appointment_auto_expired')
          and not exists (select 1 from public.appointments b where b.patient_id = a.patient_id and b.clinic_id = my_clinic
                          and b.created_at > a.cancelled_at)
    ), awaiting as (
        select a.id, a.appointment_code, a.appointment_start, d.full_name as doctor, p.full_name as patient,
               (select max(l.created_at) from public.audit_logs l where l.entity_type = 'appointment'
                    and l.entity_id = a.id and l.action = 'doctor_confirmation_reminded') as reminded_at
        from public.appointments a
        join public.doctor_profiles d on d.id = a.doctor_id
        join public.patient_profiles p on p.id = a.patient_id
        where a.clinic_id = my_clinic and a.status = 'pending'
          and a.appointment_start > clock_timestamp() and a.appointment_start <= clock_timestamp() + interval '24 hours'
    )
    select jsonb_build_object(
        'clinic', (select jsonb_build_object('id', c.id, 'name', c.name, 'timezone', c.timezone) from public.clinics c where c.id = my_clinic),
        'today', today,
        'appointments', coalesce((select jsonb_agg(jsonb_build_object(
                'id', t.id, 'code', t.appointment_code, 'starts_at', t.appointment_start, 'ends_at', t.appointment_end,
                'status', t.status, 'patient', t.patient, 'doctor', t.doctor, 'service', t.service)
                order by t.appointment_start, t.appointment_code) from todays t), '[]'::jsonb),
        'counts', coalesce((select jsonb_object_agg(s.status, s.n)
                from (select status, count(*) as n from todays group by status) s), '{}'::jsonb),
        'pending_leave', (select count(*) from public.doctor_leaves l where l.clinic_id = my_clinic and l.status = 'pending'),
        'open_inquiries', (select count(*) from public.support_submissions r where reception_internal.support_in_clinic(r,my_clinic) and r.status in ('open','in_progress')),
        'needs_action', coalesce((select jsonb_agg(jsonb_build_object('id', n.id, 'code', n.appointment_code,
                'starts_at', n.appointment_start, 'doctor', n.doctor, 'doctor_id', n.doctor_id, 'kind', n.kind,
                'issue', n.issue) order by n.appointment_start)
                from needs_action n), '[]'::jsonb),
        'awaiting_confirmation', coalesce((select jsonb_agg(jsonb_build_object('id', w.id, 'code', w.appointment_code,
                'starts_at', w.appointment_start, 'doctor', w.doctor, 'patient', w.patient, 'reminded_at', w.reminded_at,
                'can_remind', w.reminded_at is null or w.reminded_at <= clock_timestamp() - interval '2 hours')
                order by w.appointment_start) from awaiting w), '[]'::jsonb)
    ) into result;
    return result;
end
$$;

-- Remind the doctor to confirm a pending booking that starts within 24 hours. One reminder per booking every
-- 2 hours. Recorded in the audit log ('doctor_confirmation_reminded'). Only the doctor can confirm.
create function public.reception_remind_doctor(p_appointment uuid)
returns timestamptz language plpgsql security definer set search_path = '' as $$
declare a public.appointments := reception_internal.appointment(p_appointment); tz text := reception_internal.tz(a.clinic_id);
    last_sent timestamptz; recipient uuid;
begin
    -- Serialises reminders for the doctor so two desks cannot both pass the 2-hour check.
    perform doctor_internal.lock_doctor(a.doctor_id);
    a := reception_internal.appointment(p_appointment, true);
    if a.status <> 'pending' or a.appointment_start <= clock_timestamp()
        or a.appointment_start > clock_timestamp() + interval '24 hours' then
        raise exception 'Reminders are only for pending bookings starting within 24 hours' using errcode = '22023';
    end if;
    select max(created_at) into last_sent from public.audit_logs
    where entity_type = 'appointment' and entity_id = a.id and action = 'doctor_confirmation_reminded';
    if last_sent > clock_timestamp() - interval '2 hours' then
        raise exception 'The doctor was reminded at %. You can send another reminder after %',
            to_char(last_sent at time zone tz, 'HH24:MI'), to_char((last_sent + interval '2 hours') at time zone tz, 'HH24:MI')
            using errcode = '22023';
    end if;
    select account_id into recipient from public.doctor_profiles where id = a.doctor_id;
    perform doctor_internal.notify(recipient, 'confirm_reminder:' || a.id || ':' || extract(epoch from clock_timestamp())::bigint,
        'appointment_confirmation_reminder', 'Booking awaiting your confirmation',
        'Booking ' || a.appointment_code || ' on ' || to_char(a.appointment_start at time zone tz, 'DD Mon') || ' at '
        || to_char(a.appointment_start at time zone tz, 'HH24:MI') || ' is still awaiting your confirmation',
        'appointment', a.id);
    perform doctor_internal.audit('doctor_confirmation_reminded', 'appointment', a.id);
    return now();
end
$$;

-- ---------------------------------------------------------------- G5: unconfirmed bookings whose time has passed
-- Cancels this clinic's pending bookings whose start time has passed, with the same steps as
-- reception_cancel_appointment (which refuses past bookings). Called by the dashboard and appointments list on load.
-- Each booking is re-read under the doctor lock and skipped unless still pending, so repeated or concurrent runs
-- never cancel a booking twice. Recorded as 'appointment_auto_expired' in the audit log; the history row's actor
-- role is the calling receptionist because doctor_internal.appointment_event (doctor module) sets it.
create function public.reception_expire_unconfirmed()
returns integer language plpgsql security definer set search_path = '' as $$
declare my_clinic uuid := reception_internal.clinic(); target record; previous public.appointments; a public.appointments;
    r public.appointment_reschedule_requests; reason constant text := 'Not confirmed by the doctor in time'; done integer := 0;
begin
    -- shortcut: at most 50 per page load to keep the page fast; any rest are cancelled on the next load.
    for target in select x.id, x.doctor_id from public.appointments x
        where x.clinic_id = my_clinic and x.status = 'pending' and x.appointment_start <= clock_timestamp()
        order by x.appointment_start limit 50
    loop
        perform doctor_internal.lock_doctor(target.doctor_id);
        select * into previous from public.appointments where id = target.id and clinic_id = my_clinic for update;
        continue when previous.status is distinct from 'pending' or previous.appointment_start > clock_timestamp();
        perform doctor_internal.expire_doctor_requests(previous.doctor_id, previous.id);
        select * into r from public.appointment_reschedule_requests where appointment_id = previous.id and status = 'pending' for update;
        if found then perform doctor_internal.close_reschedule(r, 'cancelled', auth.uid()); end if;
        update public.appointments set status = 'cancelled', cancelled_at = clock_timestamp(),
            cancellation_reason = reason, version = version + 1 where id = previous.id returning * into a;
        perform doctor_internal.release_slot(a.slot_id, 'booked');
        perform doctor_internal.appointment_event(a, previous, 'appointment_cancelled', reason);
        perform doctor_internal.audit('appointment_auto_expired', 'appointment', a.id, array['status']);
        done := done + 1;
    end loop;
    return done;
end
$$;

-- ---------------------------------------------------------------- grants
do $$
declare f text;
begin
    foreach f in array array[
        'public.reception_list_doctors()', 'public.reception_doctor_review(uuid)',
        'public.reception_set_doctor_visibility(uuid,boolean,integer)',
        'public.reception_dashboard()', 'public.reception_remind_doctor(uuid)',
        'public.reception_expire_unconfirmed()']
    loop
        execute format('revoke all on function %s from public, anon, authenticated, service_role', f);
        execute format('grant execute on function %s to authenticated', f);
    end loop;
end
$$;

commit;
