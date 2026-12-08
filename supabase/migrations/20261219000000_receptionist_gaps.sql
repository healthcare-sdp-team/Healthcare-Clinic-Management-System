-- Receptionist / clinic admin gap fixes (GAPS_BUILD.md).
-- G2: review and publish doctors at this clinic.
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

-- ---------------------------------------------------------------- grants
do $$
declare f text;
begin
    foreach f in array array[
        'public.reception_list_doctors()', 'public.reception_doctor_review(uuid)',
        'public.reception_set_doctor_visibility(uuid,boolean,integer)']
    loop
        execute format('revoke all on function %s from public, anon, authenticated, service_role', f);
        execute format('grant execute on function %s to authenticated', f);
    end loop;
end
$$;

commit;
