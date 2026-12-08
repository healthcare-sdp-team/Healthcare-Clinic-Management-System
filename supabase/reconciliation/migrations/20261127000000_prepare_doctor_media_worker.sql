begin;

create role doctor_media_worker nologin noinherit nosuperuser nocreatedb nocreaterole noreplication nobypassrls;
create schema doctor_media_private;
revoke all on schema doctor_media_private from public, anon, authenticated, service_role;

create table doctor_media_private.operations (
    id uuid primary key,
    actor uuid not null,
    auth_session uuid not null,
    kind text not null check (kind in ('picture', 'remove_picture', 'correction')),
    expected_version integer not null check (expected_version > 0),
    intent_hash bytea not null,
    expires_at timestamptz not null default (clock_timestamp() + interval '30 minutes'),
    state text not null default 'open' check (state in ('open', 'committed', 'expired')),
    result jsonb
);

create table doctor_media_private.objects (
    bucket text not null check (bucket in ('doctor-profile-pictures', 'profile-correction-documents')),
    object_key text not null,
    operation_id uuid not null references doctor_media_private.operations(id),
    ordinal integer,
    mime text,
    bytes bigint,
    digest text,
    state text not null check (state in ('reserved', 'staged', 'linked', 'retired', 'deleted')),
    retry_at timestamptz not null default clock_timestamp(),
    delete_successes integer not null default 0,
    primary key (bucket, object_key),
    unique (operation_id, ordinal)
);
create index media_open_expiry on doctor_media_private.operations(expires_at) where state = 'open';
create index media_cleanup_due on doctor_media_private.objects(retry_at) where state = 'retired';
alter table doctor_media_private.operations enable row level security;
alter table doctor_media_private.objects enable row level security;
revoke all on all tables in schema doctor_media_private from public, anon, authenticated, service_role, doctor_media_worker;

-- Called only within bridge functions. Never retain caller-controlled Auth context.
create function doctor_media_private.set_actor(actor_id uuid, session_id uuid) returns uuid
language plpgsql set search_path = '' as $$
declare doctor_id uuid;
begin
    perform set_config('request.jwt.claim.sub', actor_id::text, true);
    perform set_config('request.jwt.claims', jsonb_build_object(
        'sub', actor_id, 'session_id', session_id, 'role', 'authenticated')::text, true);
    if not exists (
        select 1 from auth.sessions s where s.id = session_id and s.user_id = actor_id
          and (s.not_after is null or s.not_after > clock_timestamp())
    ) or doctor_internal.role() is distinct from 'doctor' then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    select p.id into doctor_id from public.doctor_profiles p where p.account_id = actor_id;
    if doctor_id is null then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    return doctor_id;
end
$$;

create function doctor_media_private.storage_matches(bucket_name text, key_name text, media_type text, byte_count bigint)
returns boolean language sql stable set search_path = '' as $$
    select exists (select 1 from storage.objects o where o.bucket_id = bucket_name and o.name = key_name
        and o.metadata->>'mimetype' = media_type and o.metadata->>'size' = byte_count::text)
$$;

create or replace function doctor_internal.verified_object(bucket text, object_key text, owner uuid, mime text, bytes bigint)
returns boolean language sql stable set search_path = '' as $$
    select exists (select 1 from storage.objects o where o.bucket_id = bucket and o.name = object_key
        and to_jsonb(o)->>'owner_id' = owner::text
        and o.metadata->>'mimetype' = mime and o.metadata->>'size' = bytes::text)
    or (
        doctor_media_private.storage_matches(bucket, object_key, mime, bytes)
        and exists (
            select 1 from doctor_media_private.objects f join doctor_media_private.operations op on op.id = f.operation_id
            where f.bucket = verified_object.bucket and f.object_key = verified_object.object_key
              and f.mime = verified_object.mime and f.bytes = verified_object.bytes and f.state = 'staged'
              and op.actor = owner and op.actor = auth.uid() and op.state = 'open'
              and op.expires_at > transaction_timestamp()
              and op.id::text = current_setting('clinic.media_operation', true)
        )
    )
$$;

create function doctor_media_private.intent(kind text, ver integer, correction jsonb, files jsonb)
returns bytea language sql immutable set search_path = '' as $$
    select sha256(convert_to(jsonb_build_array(kind, ver, correction, files)::text, 'UTF8'))
$$;

create function doctor_media_private.reserve(operation uuid, actor_id uuid, session_id uuid, operation_kind text,
    ver integer, correction jsonb, files jsonb) returns jsonb
language plpgsql security definer set search_path = ''
set "request.jwt.claim" = '' set "request.jwt.claims" = '{}' set "request.jwt.claim.sub" = '' as $$
declare op doctor_media_private.operations; item jsonb; i integer := 0; key_id uuid; bucket_name text;
        byte_count bigint; media_type text; current_version integer;
begin
    perform doctor_media_private.set_actor(actor_id, session_id);
    if operation_kind is null or operation_kind not in ('picture', 'remove_picture', 'correction')
       or jsonb_typeof(files) is distinct from 'array' or ver is null or ver < 1 then
        raise exception 'Invalid media operation' using errcode = '22023';
    end if;
    if operation_kind = 'correction' then
        if jsonb_array_length(files) not between 1 and 3
           or jsonb_typeof(correction) is distinct from 'object'
           or not coalesce(doctor_internal.correction_enabled(correction->>'field'), false)
           or not coalesce(doctor_internal.correction_value(correction->>'field', correction->'proposed'), false)
           or jsonb_typeof(correction->'reason') is distinct from 'string'
           or btrim(correction->>'reason') = '' then
            raise exception 'Invalid evidence operation' using errcode = '22023';
        end if;
    elsif correction is distinct from 'null'::jsonb
        or jsonb_array_length(files) <> (case operation_kind when 'picture' then 1 else 0 end) then
        raise exception 'Invalid picture operation' using errcode = '22023';
    end if;
    insert into doctor_media_private.operations(id, actor, auth_session, kind, expected_version, intent_hash)
    values (operation, actor_id, session_id, operation_kind, ver,
        doctor_media_private.intent(operation_kind, ver, correction, files))
    on conflict (id) do nothing;
    select * into op from doctor_media_private.operations where id = operation for update;
    if op.actor is distinct from actor_id or op.auth_session is distinct from session_id then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    if op.intent_hash is distinct from doctor_media_private.intent(operation_kind, ver, correction, files) then
        raise exception 'Media operation already has a different intent' using errcode = '22023';
    end if;
    if op.state = 'committed' then
        return op.result;
    end if;
    select p.version into current_version from public.doctor_profiles p where p.account_id = actor_id;
    if op.state <> 'open' or op.expires_at <= clock_timestamp() or current_version is distinct from ver then
        raise exception 'Stale or expired media operation' using errcode = '40001';
    end if;
    bucket_name := case operation_kind when 'correction' then 'profile-correction-documents' else 'doctor-profile-pictures' end;
    for item in select value from jsonb_array_elements(files) loop
        i := i + 1;
        if jsonb_typeof(item) is distinct from 'object' or item - 'mime' - 'bytes' - 'digest' <> '{}'::jsonb
           or jsonb_typeof(item->'mime') is distinct from 'string'
           or jsonb_typeof(item->'bytes') is distinct from 'number'
           or coalesce(item->>'bytes','') !~ '^[1-9][0-9]{0,7}$'
           or coalesce(item->>'digest','') !~ '^[0-9a-f]{64}$' then
            raise exception 'Invalid media metadata' using errcode = '22023';
        end if;
        byte_count := (item->>'bytes')::bigint;
        media_type := item->>'mime';
        if (operation_kind = 'picture' and (byte_count > 5242880 or media_type not in ('image/jpeg','image/png','image/webp')))
           or (operation_kind = 'correction' and (byte_count > 10485760 or media_type not in ('application/pdf','image/jpeg','image/png'))) then
            raise exception 'Unsupported media' using errcode = '22023';
        end if;
        key_id := gen_random_uuid();
        insert into doctor_media_private.objects(bucket, object_key, operation_id, ordinal, mime, bytes, digest, state)
        values (bucket_name,
            case operation_kind when 'correction' then actor_id::text || '/' || key_id::text else key_id::text end,
            operation, i, media_type, byte_count, item->>'digest', 'reserved')
        on conflict (operation_id, ordinal) do nothing;
    end loop;
    return jsonb_build_object('state', 'open');
end
$$;

-- Worker must hold this transaction open during the bounded upload/verification call.
create function doctor_media_private.begin_upload(operation uuid, actor_id uuid, session_id uuid, file_number integer)
returns jsonb language plpgsql security definer set search_path = ''
set "request.jwt.claim" = '' set "request.jwt.claims" = '{}' set "request.jwt.claim.sub" = '' as $$
declare op doctor_media_private.operations; item doctor_media_private.objects;
begin
    perform doctor_media_private.set_actor(actor_id, session_id);
    select * into op from doctor_media_private.operations where id = operation for update;
    if op.actor is distinct from actor_id or op.auth_session is distinct from session_id then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    if op.state = 'committed' then return op.result; end if;
    if op.state <> 'open' or op.expires_at <= clock_timestamp() then
        raise exception 'Expired media operation' using errcode = '40001';
    end if;
    select * into strict item from doctor_media_private.objects where operation_id = operation and ordinal = file_number;
    return jsonb_build_object('state', item.state, 'bucket', item.bucket, 'key', item.object_key,
        'mime', item.mime, 'bytes', item.bytes, 'digest', item.digest);
end
$$;

create function doctor_media_private.finish_upload(operation uuid, actor_id uuid, session_id uuid, file_number integer, verified_digest text)
returns void language plpgsql security definer set search_path = ''
set "request.jwt.claim" = '' set "request.jwt.claims" = '{}' set "request.jwt.claim.sub" = '' as $$
declare item jsonb;
begin
    item := doctor_media_private.begin_upload(operation, actor_id, session_id, file_number);
    if item->>'state' not in ('reserved','staged') or item->>'digest' is distinct from verified_digest
       or not doctor_media_private.storage_matches(item->>'bucket', item->>'key', item->>'mime', (item->>'bytes')::bigint) then
        raise exception 'Media metadata could not be verified' using errcode = '22023';
    end if;
    update doctor_media_private.objects set state = 'staged' where operation_id = operation and ordinal = file_number;
end
$$;

create function doctor_media_private.commit_operation(operation uuid, actor_id uuid, session_id uuid, correction jsonb)
returns jsonb language plpgsql security definer set search_path = ''
set "request.jwt.claim" = '' set "request.jwt.claims" = '{}' set "request.jwt.claim.sub" = '' set "clinic.media_operation" = '' as $$
declare op doctor_media_private.operations; doctor_id uuid; request_id uuid; old_key text; item doctor_media_private.objects;
        files jsonb; documents jsonb; outcome jsonb;
begin
    doctor_id := doctor_media_private.set_actor(actor_id, session_id);
    select * into op from doctor_media_private.operations where id = operation for update;
    if op.actor is distinct from actor_id or op.auth_session is distinct from session_id then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    select coalesce(jsonb_agg(jsonb_build_object('mime', mime, 'bytes', bytes, 'digest', digest) order by ordinal), '[]'::jsonb),
           coalesce(jsonb_agg(jsonb_build_object('path', object_key, 'mime_type', mime, 'size_bytes', bytes) order by ordinal), '[]'::jsonb)
    into files, documents from doctor_media_private.objects where operation_id = operation and ordinal is not null;
    if op.intent_hash is distinct from doctor_media_private.intent(op.kind, op.expected_version, correction, files) then
        raise exception 'Media operation already has a different intent' using errcode = '22023';
    end if;
    if op.state = 'committed' then return op.result; end if;
    if op.state <> 'open' or op.expires_at <= clock_timestamp() then
        raise exception 'Expired media operation' using errcode = '40001';
    end if;
    if exists (select 1 from doctor_media_private.objects where operation_id = operation and state <> 'staged') then
        raise exception 'Staged media is incomplete' using errcode = '22023';
    end if;
    perform doctor_internal.lock_doctor(doctor_id);
    -- Serialize final authorisation with concurrent account changes and session revocation.
    perform 1 from public.user_accounts a where a.id = actor_id for share;
    perform 1 from auth.sessions s where s.id = session_id and s.user_id = actor_id for share;
    perform doctor_media_private.set_actor(actor_id, session_id);
    perform set_config('clinic.media_operation', operation::text, true);
    if op.kind = 'correction' then
        request_id := public.submit_doctor_profile_correction(
            correction->>'field', correction->'proposed', correction->>'reason', op.expected_version);
        perform doctor_internal.attach_validated_correction_evidence(request_id, documents);
    else
        select * into item from doctor_media_private.objects where operation_id = operation and ordinal = 1;
        old_key := doctor_internal.replace_validated_doctor_picture(
            op.expected_version, item.object_key::uuid, item.mime, item.bytes);
        if old_key is not null then
            insert into doctor_media_private.objects(bucket, object_key, operation_id, state)
            values ('doctor-profile-pictures', old_key, operation, 'retired')
            on conflict (bucket, object_key) do update
                set state = 'retired', retry_at = clock_timestamp(), delete_successes = 0;
        end if;
    end if;
    update doctor_media_private.objects set state = 'linked'
      where operation_id = operation and state = 'staged';
    outcome := jsonb_build_object('state', 'committed', 'request_id', request_id);
    update doctor_media_private.operations set state = 'committed', result = outcome where id = operation;
    return outcome;
end
$$;

create function doctor_media_private.is_linked(bucket_name text, key_name text) returns boolean
language sql stable set search_path = '' as $$
    select case bucket_name
        when 'doctor-profile-pictures' then exists (
            select 1 from public.doctor_profiles p where p.profile_picture_path = key_name)
        when 'profile-correction-documents' then exists (
            select 1 from public.profile_correction_requests r
            where r.supporting_documents @> jsonb_build_array(jsonb_build_object('path', key_name)))
        else true end
$$;

create function doctor_media_private.operation_result(operation uuid, actor_id uuid, session_id uuid) returns jsonb
language plpgsql security definer set search_path = ''
set "request.jwt.claim" = '' set "request.jwt.claims" = '{}' set "request.jwt.claim.sub" = '' as $$
declare op doctor_media_private.operations;
begin
    perform doctor_media_private.set_actor(actor_id, session_id);
    select * into op from doctor_media_private.operations where id = operation;
    if op.actor is distinct from actor_id or op.auth_session is distinct from session_id then
        raise exception 'Media operation not authorised' using errcode = '42501';
    end if;
    if op.state = 'committed' then return op.result; end if;
    return jsonb_build_object('state', case
        when op.state = 'expired' or op.expires_at <= clock_timestamp() then 'expired' else 'open' end);
end
$$;

create function doctor_media_private.expire_operations() returns void
language plpgsql security definer set search_path = '' as $$
begin
    with due as (
        select id from doctor_media_private.operations
        where state = 'open' and expires_at <= clock_timestamp() - interval '2 minutes'
        order by expires_at limit 100 for update skip locked
    ), expired as (
        update doctor_media_private.operations op set state = 'expired' from due where op.id = due.id returning op.id
    )
    update doctor_media_private.objects f set state = 'retired', retry_at = clock_timestamp()
    from expired where f.operation_id = expired.id and f.state in ('reserved','staged');
end
$$;

-- The caller holds the candidate row lock in the same transaction through the Storage DELETE.
create function doctor_media_private.next_cleanup() returns jsonb
language plpgsql security definer set search_path = '' as $$
declare item doctor_media_private.objects;
begin
    select * into item from doctor_media_private.objects f
    where f.state = 'retired' and f.retry_at <= clock_timestamp()
      and not doctor_media_private.is_linked(f.bucket, f.object_key)
    order by f.retry_at, f.bucket, f.object_key limit 1 for update skip locked;
    if item.object_key is null then return null; end if;
    return jsonb_build_object('bucket', item.bucket, 'key', item.object_key);
end
$$;

create function doctor_media_private.finish_cleanup(bucket_name text, key_name text, removed boolean)
returns void language plpgsql security definer set search_path = '' as $$
begin
    if doctor_media_private.is_linked(bucket_name, key_name) then
        raise exception 'Media object is still linked' using errcode = '42501';
    end if;
    update doctor_media_private.objects
    set delete_successes = delete_successes + case when removed then 1 else 0 end,
        state = case when removed and delete_successes > 0 then 'deleted' else 'retired' end,
        retry_at = clock_timestamp() + case when removed then interval '10 minutes' else interval '5 minutes' end
    where bucket = bucket_name and object_key = key_name and state = 'retired';
end
$$;

revoke all on all functions in schema doctor_media_private from public, anon, authenticated, service_role, doctor_media_worker;
grant usage on schema doctor_media_private to doctor_media_worker;
grant execute on function doctor_media_private.reserve(uuid,uuid,uuid,text,integer,jsonb,jsonb),
    doctor_media_private.begin_upload(uuid,uuid,uuid,integer),
    doctor_media_private.finish_upload(uuid,uuid,uuid,integer,text),
    doctor_media_private.commit_operation(uuid,uuid,uuid,jsonb),
    doctor_media_private.operation_result(uuid,uuid,uuid),
    doctor_media_private.expire_operations(), doctor_media_private.next_cleanup(),
    doctor_media_private.finish_cleanup(text,text,boolean) to doctor_media_worker;

commit;
