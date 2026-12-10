begin;

-- Clinic-table policies remain available to their existing callers.
-- Patient support only needs active clinic names and IDs.
create function public.list_patient_support_clinics()
returns table (id uuid, name text)
language plpgsql stable security definer set search_path = '' as $$
begin
    perform patient_internal.require_support_patient();
    return query select c.id, c.name from public.clinics c
    where c.status = 'active'
    order by c.name, c.id;
end;
$$;

revoke all on function public.list_patient_support_clinics() from public, anon, authenticated, service_role;
grant execute on function public.list_patient_support_clinics() to authenticated;

commit;
