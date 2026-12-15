begin;

do $$
begin
    if exists (select 1 from storage.buckets
        where id in ('doctor-profile-pictures','profile-correction-documents')
          and (public is distinct from false or name <> id)) then
        raise exception 'Existing Doctor Storage bucket is incompatible';
    end if;
    insert into storage.buckets(id,name,public)
    select n,n,false from unnest(array['doctor-profile-pictures','profile-correction-documents']) n
    where not exists (select 1 from storage.buckets b where b.id = n);
end
$$;

create function doctor_internal.can_read_doctor_object(bucket text, object_key text)
returns boolean language sql stable security definer set search_path = '' as $$
    select case
      when bucket = 'doctor-profile-pictures' then exists (
          select 1 from public.doctor_profiles d join public.user_accounts u on u.id = d.account_id
          where d.profile_picture_path = object_key and (
              doctor_internal.owns_doctor(d.id)
              or (doctor_internal.role() = 'patient' and d.is_public and u.role = 'doctor'
                  and u.status = 'active' and not u.must_change_password)
          )
      )
      when bucket = 'profile-correction-documents' then exists (
          select 1 from public.profile_correction_requests r
          join public.doctor_profiles d on d.id = r.doctor_id
          cross join lateral jsonb_array_elements(r.supporting_documents) doc
          where doc->>'path' = object_key and split_part(object_key,'/',1) = d.account_id::text and (
              doctor_internal.owns_doctor(r.doctor_id) or doctor_internal.role() = 'admin'
          )
      )
      else false end
$$;
revoke execute on function doctor_internal.can_read_doctor_object(text,text) from public, anon, authenticated, service_role;
grant execute on function doctor_internal.can_read_doctor_object(text,text) to authenticated;

-- Restrictive policies prevent a pre-existing broad policy from granting access to these buckets.
create policy doctor_object_anon_boundary on storage.objects as restrictive for select to anon
using (bucket_id not in ('doctor-profile-pictures','profile-correction-documents'));
create policy doctor_object_read_boundary on storage.objects as restrictive for select to authenticated
using (bucket_id not in ('doctor-profile-pictures','profile-correction-documents')
    or doctor_internal.can_read_doctor_object(bucket_id,name));
create policy doctor_object_read on storage.objects for select to authenticated
using (bucket_id in ('doctor-profile-pictures','profile-correction-documents')
    and doctor_internal.can_read_doctor_object(bucket_id,name));

-- Uploads stay disabled until formats, size and a trusted byte-validation/publishing path are approved.
create policy doctor_object_insert_boundary on storage.objects as restrictive for insert to anon, authenticated
with check (bucket_id not in ('doctor-profile-pictures','profile-correction-documents'));
create policy doctor_object_update_boundary on storage.objects as restrictive for update to anon, authenticated
using (bucket_id not in ('doctor-profile-pictures','profile-correction-documents'))
with check (bucket_id not in ('doctor-profile-pictures','profile-correction-documents'));
create policy doctor_object_delete_boundary on storage.objects as restrictive for delete to anon, authenticated
using (bucket_id not in ('doctor-profile-pictures','profile-correction-documents'));

commit;
