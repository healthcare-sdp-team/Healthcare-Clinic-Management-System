begin;

-- Combines user_accounts lookup and canonical has_application_access() verification
-- into a single authenticated RPC round-trip without duplicating security logic.
create or replace function public.get_authenticated_account_access()
returns table (
    id uuid,
    role text,
    status text,
    must_change_password boolean,
    has_access boolean
)
language sql
stable
security definer
set search_path = ''
as $$
    select
        account.id,
        account.role,
        account.status,
        account.must_change_password,
        case
            when not account.must_change_password then public.has_application_access()
            else false
        end as has_access
    from public.user_accounts as account
    where account.id = (select auth.uid());
$$;

revoke all on function public.get_authenticated_account_access() from public, anon, authenticated, service_role;
grant execute on function public.get_authenticated_account_access() to authenticated;

commit;
