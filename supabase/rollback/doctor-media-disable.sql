begin;

-- Stop worker processes and allow active transactions to drain before running.
-- Keep the ledger, referenced objects and audit history available for recovery.
revoke usage on schema doctor_media_private from doctor_media_worker;
revoke execute on all functions in schema doctor_media_private from doctor_media_worker;

create or replace function doctor_internal.verified_object(bucket text, object_key text, owner uuid, mime text, bytes bigint)
returns boolean language sql stable set search_path = '' as $$
    select exists (select 1 from storage.objects o where o.bucket_id = bucket and o.name = object_key
        and to_jsonb(o)->>'owner_id' = owner::text
        and to_jsonb(o)->'metadata'->>'mimetype' = mime
        and to_jsonb(o)->'metadata'->>'size' = bytes::text)
$$;

commit;
