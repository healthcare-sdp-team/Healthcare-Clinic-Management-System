begin;

create function public.update_patient_profile(p_patch jsonb, p_expected jsonb)
returns jsonb
language plpgsql volatile security definer set search_path = ''
as $$
declare
    caller_id uuid := auth.uid();
    claims jsonb := auth.jwt();
    session_id text := claims ->> 'session_id';
    profile_id uuid;
    original jsonb;
    changes jsonb := '{}'::jsonb;
    field text;
    value jsonb;
    input text;
    birth_date date;
    allowed constant text[] := array['date_of_birth','gender','contact_number','address'];
begin
    -- Check before locking so an unauthorized request cannot lock a profile.
    if caller_id is null
       or (claims ->> 'role') is distinct from 'authenticated'
       or doctor_internal.role() is distinct from 'patient'
       or pg_catalog.pg_input_is_valid(session_id, 'uuid') is not true then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if not exists (
        select 1 from auth.sessions s
        where s.id = session_id::uuid and s.user_id = caller_id
          and (s.not_after is null or s.not_after > pg_catalog.clock_timestamp())
    ) then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if pg_catalog.jsonb_typeof(p_patch) is distinct from 'object'
       or pg_catalog.jsonb_typeof(p_expected) is distinct from 'object' then
        raise exception 'Expected profile objects' using errcode = '22023';
    end if;

    if not (p_expected ?& allowed) or exists (
        select 1 from pg_catalog.jsonb_each(p_expected) e
        where not (e.key = any(allowed))
           or pg_catalog.jsonb_typeof(e.value) not in ('string','null')
    ) then
        raise exception 'Invalid profile snapshot' using errcode = '22023';
    end if;

    for field, value in select e.key, e.value from pg_catalog.jsonb_each(p_patch) e
    loop
        if not (field = any(allowed)) then
            raise exception 'Unsupported profile field' using errcode = '22023';
        end if;
        if pg_catalog.jsonb_typeof(value) not in ('string','null') then
            raise exception 'Invalid profile field type' using errcode = '22023', detail = field;
        end if;

        -- Match the prototype PHP trim set for text representable in PostgreSQL.
        input := nullif(pg_catalog.btrim(p_patch ->> field, E' \t\n\r\x0b'), '');
        if input is not null then
            case field
                when 'date_of_birth' then
                    if input !~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
                       or pg_catalog.left(input, 4) = '0000' then
                        raise exception 'Invalid date of birth' using errcode = '22023', detail = field;
                    end if;
                    begin
                        birth_date := pg_catalog.make_date(
                            pg_catalog.substr(input, 1, 4)::integer,
                            pg_catalog.substr(input, 6, 2)::integer,
                            pg_catalog.substr(input, 9, 2)::integer
                        );
                    exception when datetime_field_overflow then
                        raise exception 'Invalid date of birth' using errcode = '22023', detail = field;
                    end;
                    if birth_date > (pg_catalog.clock_timestamp() at time zone 'Asia/Colombo')::date then
                        raise exception 'Future date of birth' using errcode = '22023', detail = field;
                    end if;
                when 'gender' then
                    if input not in ('Male','Female','Other') then
                        raise exception 'Invalid gender' using errcode = '22023', detail = field;
                    end if;
                when 'contact_number' then
                    if input !~ '^[+]?[0-9]{9,15}$' then
                        raise exception 'Invalid contact number' using errcode = '22023', detail = field;
                    end if;
                when 'address' then
                    if pg_catalog.char_length(input) > 500 then
                        raise exception 'Address exceeds maximum length' using errcode = '22023', detail = field;
                    end if;
            end case;
        end if;
        changes := changes || pg_catalog.jsonb_build_object(field, input);
    end loop;

    select p.id, pg_catalog.jsonb_build_object(
        'date_of_birth', p.date_of_birth, 'gender', p.gender,
        'contact_number', p.contact_number, 'address', p.address
    ) into profile_id, original
    from public.patient_profiles p
    where p.account_id = caller_id
    for update;

    -- Recheck after any row-lock wait, before disclosing the result or writing.
    if doctor_internal.role() is distinct from 'patient' or not exists (
        select 1 from auth.sessions s
        where s.id = session_id::uuid and s.user_id = caller_id
          and (s.not_after is null or s.not_after > pg_catalog.clock_timestamp())
    ) then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if profile_id is null then
        return pg_catalog.jsonb_build_object('status', 'profile_unavailable');
    end if;
    if original is distinct from p_expected then
        return pg_catalog.jsonb_build_object('status', 'stale');
    end if;
    if (original || changes) = original then
        return pg_catalog.jsonb_build_object('status', 'unchanged');
    end if;

    update public.patient_profiles p
    set date_of_birth = case when changes ? 'date_of_birth' then birth_date else p.date_of_birth end,
        gender = case when changes ? 'gender' then changes ->> 'gender' else p.gender end,
        contact_number = case when changes ? 'contact_number' then changes ->> 'contact_number' else p.contact_number end,
        address = case when changes ? 'address' then changes ->> 'address' else p.address end
    where p.id = profile_id and p.account_id = caller_id;

    if not found then
        raise exception 'Profile update unavailable' using errcode = 'P0001';
    end if;
    return pg_catalog.jsonb_build_object('status', 'updated');
end;
$$;

alter function public.update_patient_profile(jsonb, jsonb) owner to postgres;
revoke all on function public.update_patient_profile(jsonb, jsonb)
    from public, anon, authenticated, service_role;
grant execute on function public.update_patient_profile(jsonb, jsonb) to authenticated;

commit;
