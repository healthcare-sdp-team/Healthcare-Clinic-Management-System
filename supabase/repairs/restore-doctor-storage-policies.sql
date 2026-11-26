begin;

-- Apply only to the inspected drifted state. Preserve policies owned by other modules.
do $$
begin
    -- Restore the bucket's private setting through the Storage dashboard or API first.
    if not exists (
        select 1 from storage.buckets where id='doctor-profile-pictures' and public=false
    ) then
        raise exception 'Make the Doctor picture bucket private before applying this repair.';
    end if;
    if not exists (
        select 1 from pg_policies where schemaname='storage' and tablename='objects'
          and policyname='doctors_upload_own_picture' and cmd='INSERT'
          and permissive='PERMISSIVE' and roles=array['authenticated'::name] and with_check='true'
    ) or not exists (
        select 1 from pg_policies where schemaname='storage' and tablename='objects'
          and policyname='doctor_object_read_boundary' and cmd='SELECT'
          and permissive='RESTRICTIVE' and roles=array['authenticated'::name] and qual='true'
    ) or exists (
        select 1 from pg_policies where schemaname='storage' and tablename='objects'
          and policyname in ('doctor_object_anon_boundary','doctor_object_read','doctor_object_insert_boundary',
                             'doctor_object_update_boundary','doctor_object_delete_boundary')
    ) then
        raise exception 'Storage policy baseline changed. Review before applying this repair.';
    end if;
end
$$;
drop policy doctors_upload_own_picture on storage.objects;
drop policy doctor_object_read_boundary on storage.objects;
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

-- Restore the original field allowlist. Picture mutations belong to the worker.
create or replace function public.update_doctor_profile(expected_version integer, changes jsonb)
returns integer language plpgsql security definer set search_path = '' as $$
declare profile public.doctor_profiles; fields text[];
begin
    if doctor_internal.role() is distinct from 'doctor' then raise exception 'Access denied' using errcode = '42501'; end if;
    if jsonb_typeof(changes) is distinct from 'object' or changes = '{}' then
        raise exception 'Invalid profile update' using errcode = '22023';
    end if;
    if exists (select 1 from jsonb_each(changes) x where x.key not in ('contact_number','biography','languages')
        or case when x.key = 'languages' then case when jsonb_typeof(x.value) = 'array' then
            not doctor_internal.text_list(array(select jsonb_array_elements_text(x.value)))
            or exists (select 1 from jsonb_array_elements(x.value) e where jsonb_typeof(e) <> 'string')
          else true end else jsonb_typeof(x.value) not in ('string','null') end) then
        raise exception 'Invalid or restricted profile field' using errcode = '22023';
    end if;
    select * into profile from public.doctor_profiles where account_id = auth.uid() for update;
    if profile.version is distinct from expected_version or profile.id is null then
        raise exception 'Profile unavailable or stale' using errcode = '40001';
    end if;
    select array_agg(key order by key) into fields from jsonb_each(changes)
    where value is distinct from coalesce(to_jsonb(profile)->key,'null'::jsonb);
    if fields is null then return profile.version; end if;
    update public.doctor_profiles set
        contact_number = case when changes ? 'contact_number' then changes->>'contact_number' else profile.contact_number end,
        biography = case when changes ? 'biography' then changes->>'biography' else profile.biography end,
        languages = case when changes ? 'languages' then array(select jsonb_array_elements_text(changes->'languages'))
            else profile.languages end,
        version = version + 1 where id = profile.id;
    perform doctor_internal.audit('profile_updated','doctor_profile',profile.id,fields);
    return profile.version + 1;
end
$$;
commit;


