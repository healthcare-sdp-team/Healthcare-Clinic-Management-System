begin;

create function public.mark_patient_notifications_read()
returns bigint
language plpgsql
volatile
security definer
set search_path = ''
as $$
declare
    caller_id uuid := auth.uid();
    affected_rows bigint;
begin
    if caller_id is null
       or doctor_internal.role() is distinct from 'patient' then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    update public.notifications
    set is_read = true,
        read_at = pg_catalog.statement_timestamp()
    where recipient_id = caller_id
      and not is_read;

    get diagnostics affected_rows = row_count;
    return affected_rows;
end;
$$;

revoke execute on function public.mark_patient_notifications_read()
    from public, anon, authenticated, service_role;

grant execute on function public.mark_patient_notifications_read()
    to authenticated;

commit;
