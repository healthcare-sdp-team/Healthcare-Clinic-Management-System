-- Run the entire file in the migrated development project's SQL Editor as postgres.
-- These passwordless test rows are isolated in this transaction and are rolled back.
begin;

do $$
declare
    fixture record;
    fixture_id uuid;
begin
    for fixture in select * from (values
        ('active', 'doctor', 'active', false),
        ('restricted', 'admin', 'active', true),
        ('doctor', 'doctor', 'active', true),
        ('receptionist', 'receptionist', 'active', true),
        ('patient', 'patient', 'active', false),
        ('inactive', 'admin', 'inactive', false)
    ) as entries(label, role, status, must_change_password)
    loop
        fixture_id := gen_random_uuid();
        insert into auth.users (id, email)
        values (fixture_id, 'rls-' || fixture_id || '@clinic-auth.example.com');
        insert into public.user_accounts (id, role, status, must_change_password)
        values (fixture_id, fixture.role, fixture.status, fixture.must_change_password);
        perform set_config('clinic_test.' || fixture.label || '_id', fixture_id::text, true);
    end loop;
end;
$$;

-- These session rows exist only within the transaction. Their ordering models
-- a temporary-password session and a replacement-password session.
insert into auth.sessions (id, user_id, created_at, updated_at)
select fixtures.session_id, auth.users.id, fixtures.created_at, fixtures.created_at
from auth.users cross join (values
    ('bba52e0d-24c3-4ec7-a8e0-10237465a001'::uuid, now() - interval '1 minute'),
    ('bba52e0d-24c3-4ec7-a8e0-10237465a002'::uuid, now())
) as fixtures(session_id, created_at)
where auth.users.id::text = current_setting('clinic_test.restricted_id');

insert into auth.sessions (id, user_id, created_at, updated_at)
values ('bba52e0d-24c3-4ec7-a8e0-10237465a003', nullif(current_setting('clinic_test.active_id'), '')::uuid, now(), now());

do $$
begin
    if has_any_column_privilege('anon', 'public.user_accounts', 'select') then
        raise exception 'Anonymous users can read account fields';
    end if;
    if has_function_privilege('authenticated', 'public.complete_first_login_password_change(uuid,text,uuid)', 'execute')
        or has_function_privilege('anon', 'public.complete_first_login_password_change(uuid,text,uuid)', 'execute')
        or not has_function_privilege('service_role', 'public.complete_first_login_password_change(uuid,text,uuid)', 'execute') then
        raise exception 'Unexpected completion RPC privileges';
    end if;
    begin
        update public.user_accounts set must_change_password = true
        where id = current_setting('clinic_test.patient_id')::uuid;
        raise exception 'Expected the Patient constraint to reject the update';
    exception when check_violation then
        null;
    end;
    if has_any_column_privilege('authenticated', 'public.user_accounts', 'insert')
        or has_any_column_privilege('authenticated', 'public.user_accounts', 'update')
        or has_table_privilege('authenticated', 'public.user_accounts', 'delete') then
        raise exception 'Authenticated users have account write privileges';
    end if;
end;
$$;

set local role anon;
do $$
begin
    perform public.complete_first_login_password_change(null, null, null);
    raise exception 'Anonymous completion RPC call succeeded';
exception when insufficient_privilege then
    null;
end;
$$;

set local role authenticated;
select set_config('request.jwt.claims',
    json_build_object('sub', current_setting('clinic_test.active_id'), 'role', 'authenticated')::text, true);

do $$
begin
    if not public.has_application_access() then
        raise exception 'Active account denied';
    end if;
    if (select count(id) from public.user_accounts) <> 1
        or not exists (select id from public.user_accounts where id = auth.uid()) then
        raise exception 'Own-account visibility failed';
    end if;
end;
$$;

do $$
declare
    fixture text;
begin
    foreach fixture in array array['doctor', 'receptionist', 'inactive', 'patient'] loop
        perform set_config('request.jwt.claims', json_build_object(
            'sub', current_setting('clinic_test.' || fixture || '_id'), 'role', 'authenticated'
        )::text, true);
        if public.has_application_access() is distinct from (fixture = 'patient') then
            raise exception 'Unexpected business access for %', fixture;
        end if;
    end loop;
end;
$$;

select set_config('request.jwt.claims',
    json_build_object('sub', current_setting('clinic_test.restricted_id'), 'role', 'authenticated',
        'session_id', 'bba52e0d-24c3-4ec7-a8e0-10237465a001')::text, true);

do $$
begin
    if public.has_application_access() then
        raise exception 'Restricted account has business access';
    end if;
    if not exists (select id from public.user_accounts where id = auth.uid() and must_change_password) then
        raise exception 'Restricted account bootstrap read failed';
    end if;
    begin
        perform public.complete_first_login_password_change(
            auth.uid(), 'admin', 'bba52e0d-24c3-4ec7-a8e0-10237465a002');
        raise exception 'Authenticated completion RPC call succeeded';
    exception when insufficient_privilege then
        null;
    end;
end;
$$;

reset role;
set local role service_role;
do $$
declare
    fixture_id uuid := current_setting('clinic_test.restricted_id')::uuid;
    replacement uuid := 'bba52e0d-24c3-4ec7-a8e0-10237465a002';
begin
    if public.complete_first_login_password_change(null, null, null)
        or public.complete_first_login_password_change(fixture_id, 'admin', null) then
        raise exception 'Completion RPC accepted missing parameters';
    end if;
    if public.complete_first_login_password_change(fixture_id, 'doctor', replacement) then
        raise exception 'Completion RPC accepted the wrong role';
    end if;
    if public.complete_first_login_password_change(fixture_id, 'admin', 'bba52e0d-24c3-4ec7-a8e0-10237465a003') then
        raise exception 'Completion RPC accepted another account session';
    end if;
    if not public.complete_first_login_password_change(fixture_id, 'admin', replacement) then
        raise exception 'Completion RPC did not clear the restricted Admin';
    end if;
    if public.complete_first_login_password_change(fixture_id, 'admin', replacement) then
        raise exception 'Completion RPC cleared an already-completed account';
    end if;
end;
$$;
set local role authenticated;
do $$
begin
    if public.has_application_access() then
        raise exception 'Temporary-password session gained access after completion';
    end if;
end;
$$;
select set_config('request.jwt.claims',
    json_build_object('sub', current_setting('clinic_test.restricted_id'), 'role', 'authenticated',
        'session_id', 'bba52e0d-24c3-4ec7-a8e0-10237465a002')::text, true);
do $$
begin
    if not public.has_application_access() then
        raise exception 'Completed Admin account denied';
    end if;
end;
$$;

reset role;
delete from auth.sessions where id = 'bba52e0d-24c3-4ec7-a8e0-10237465a002';
set local role authenticated;
do $$
begin
    if public.has_application_access() then
        raise exception 'Revoked replacement session retained application access';
    end if;
end;
$$;

rollback;

