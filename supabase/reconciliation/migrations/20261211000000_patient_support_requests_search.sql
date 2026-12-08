begin;

-- Add search parameter to get_patient_support_requests RPC function
create or replace function public.get_patient_support_requests(
    p_limit integer default 20,
    p_offset integer default 0,
    p_request_type text default null,
    p_status text default null,
    p_search text default null
)
returns setof public.patient_support_requests
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
begin
    v_patient_id := (select auth.uid());

    return query
    select r.*
    from public.patient_support_requests r
    where r.patient_id = v_patient_id
      and (p_request_type is null or r.request_type = p_request_type)
      and (p_status is null or r.status = p_status)
      and (p_search is null or
           r.subject ilike '%' || p_search || '%' or
           r.description ilike '%' || p_search || '%' or
           r.reference ilike '%' || p_search || '%')
    order by r.created_at desc
    limit p_limit
    offset p_offset;
end;
$$;

revoke all on function public.get_patient_support_requests(integer, integer, text, text, text)
    from public, anon, authenticated, service_role;
grant execute on function public.get_patient_support_requests(integer, integer, text, text, text) to authenticated;

-- Add search parameter to count_patient_support_requests RPC function
create or replace function public.count_patient_support_requests(
    p_request_type text default null,
    p_status text default null,
    p_search text default null
)
returns integer
language plpgsql volatile security definer set search_path = '' as $$
declare
    v_patient_id uuid;
    v_count integer;
begin
    v_patient_id := (select auth.uid());

    select count(*) into v_count
    from public.patient_support_requests r
    where r.patient_id = v_patient_id
      and (p_request_type is null or r.request_type = p_request_type)
      and (p_status is null or r.status = p_status)
      and (p_search is null or
           r.subject ilike '%' || p_search || '%' or
           r.description ilike '%' || p_search || '%' or
           r.reference ilike '%' || p_search || '%');

    return v_count;
end;
$$;

revoke all on function public.count_patient_support_requests(text, text, text)
    from public, anon, authenticated, service_role;
grant execute on function public.count_patient_support_requests(text, text, text) to authenticated;

commit;