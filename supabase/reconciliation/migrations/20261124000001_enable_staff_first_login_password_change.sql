begin;

alter table public.user_accounts
    drop constraint user_accounts_check,
    add constraint user_accounts_password_change_staff_check
        check (not must_change_password or role in ('admin', 'doctor', 'receptionist')),
    add column password_session_floor timestamptz;

-- Access tokens can outlive logout. For completed accounts, require a live Auth
-- session created no earlier than the verified replacement-password session.
create or replace function public.has_application_access() returns boolean
language sql stable security definer set search_path = '' as $$
    select exists (
        select 1 from public.user_accounts as account
        where account.id = (select auth.uid()) and account.status = 'active'
          and not account.must_change_password
          and (account.password_session_floor is null or exists (
              select 1 from auth.sessions as session
              where session.user_id = account.id
                and session.id::text = (select auth.jwt() ->> 'session_id')
                and session.created_at >= account.password_session_floor
          ))
    );
$$;
revoke all on function public.has_application_access() from public, anon, authenticated, service_role;
grant execute on function public.has_application_access() to authenticated;

-- Only the server invokes this after verifying a successful Auth password update.
create function public.complete_first_login_password_change(
    account_id uuid, expected_role text, replacement_session_id uuid
)
returns boolean
language sql volatile security definer set search_path = '' as $$
    with completed as (
        update public.user_accounts as account
        set must_change_password = false, password_session_floor = session.created_at
        from auth.sessions as session
        where account.id = account_id and account.role = expected_role and account.status = 'active'
          and account.role in ('admin', 'doctor', 'receptionist') and account.must_change_password
          and session.id = replacement_session_id and session.user_id = account.id
          and session.created_at is not null
        returning account.id
    )
    select exists (select 1 from completed);
$$;

revoke all on function public.complete_first_login_password_change(uuid, text, uuid)
    from public, anon, authenticated, service_role;
grant execute on function public.complete_first_login_password_change(uuid, text, uuid) to service_role;

commit;

