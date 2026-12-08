begin;

create or replace function patient_internal.require_support_patient()
returns uuid
language plpgsql stable set search_path = '' as $$
declare
    v_account_id uuid := auth.uid();
begin
    if auth.jwt() ->> 'role' is distinct from 'authenticated'
       or not public.has_application_access()
       or not exists (
           select 1 from public.user_accounts u
           join public.patient_profiles p on p.account_id = u.id
           where u.id = v_account_id and u.role = 'patient'
       )
       or not exists (
           select 1 from auth.sessions s where s.user_id = v_account_id
             and s.id = case
                 when pg_catalog.pg_input_is_valid(auth.jwt() ->> 'session_id', 'uuid')
                 then (auth.jwt() ->> 'session_id')::uuid
             end
             and (s.not_after is null or s.not_after > statement_timestamp())
       ) then
        raise exception 'Patient access required' using errcode = '42501';
    end if;
    return v_account_id;
end;
$$;

commit;
