begin;

create table public.user_accounts (
    id uuid primary key references auth.users(id) on delete cascade,
    role text not null check (role in ('admin', 'doctor', 'patient', 'receptionist')),
    status text not null default 'active' check (status in ('active', 'inactive')),
    must_change_password boolean not null default false,
    created_at timestamptz not null default now(),
    updated_at timestamptz not null default now(),
    check (not must_change_password or role in ('doctor', 'receptionist'))
);

create function public.set_user_account_updated_at() returns trigger
language plpgsql set search_path = '' as $$
begin
    new.updated_at := now();
    return new;
end;
$$;

revoke all on function public.set_user_account_updated_at() from public, anon, authenticated;
create trigger user_accounts_updated_at before update on public.user_accounts
for each row execute function public.set_user_account_updated_at();

alter table public.user_accounts enable row level security;
revoke all on public.user_accounts from public, anon, authenticated, service_role;
grant select (id, role, status, must_change_password) on public.user_accounts to authenticated;
grant select, insert on public.user_accounts to service_role;

create policy read_own_account on public.user_accounts for select to authenticated
using (id = (select auth.uid()));

-- Future business policies must use this predicate in addition to ownership/role checks.
create function public.has_application_access() returns boolean
language sql stable security invoker set search_path = '' as $$
    select exists (
        select 1 from public.user_accounts
        where id = (select auth.uid()) and status = 'active' and not must_change_password
    );
$$;
revoke all on function public.has_application_access() from public, anon, authenticated;
grant execute on function public.has_application_access() to authenticated;

commit;

