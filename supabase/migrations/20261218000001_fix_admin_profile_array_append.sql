-- Forward-only hosted SQL delta for healthcare-development (xkpikqcytpfjezzgaxgf)
-- Fixes SQLSTATE 22P02 ("malformed array literal") in public.admin_profile_record_credential_change
-- and public.admin_update_profile caused by `v_fields || 'literal'` under `SET search_path TO ''`.

BEGIN;

CREATE OR REPLACE FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
    v_fields text[] := '{}';
begin
    perform doctor_internal.require_system_admin();
    if coalesce(p_email, false) then v_fields := pg_catalog.array_append(v_fields, 'email address'); end if;
    if coalesce(p_password, false) then v_fields := pg_catalog.array_append(v_fields, 'password'); end if;
    if cardinality(v_fields) = 0 then
        raise exception 'Nothing to record.' using errcode = '22023';
    end if;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (v_me, v_me, 'profile-credentials:' || coalesce(p_request_key::text, extensions.gen_random_uuid()::text), 'profile_credentials_updated',
            'Sign-in details changed', 'Your ' || array_to_string(v_fields, ' and ') || ' was changed and all sessions were signed out. '
            || 'Sign in with your new details. If this was not you, contact another system administrator.', 'profile', v_me)
    on conflict (recipient_id, event_key) do nothing;
    perform doctor_internal.audit('admin_credentials_changed', 'admin_profile', v_me, v_fields);
    update public.user_accounts set password_session_floor = now() where id = v_me;
    return jsonb_build_object('recorded', true);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_profile_record_credential_change(p_request_key uuid, p_email boolean, p_password boolean) TO authenticated;

CREATE OR REPLACE FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid DEFAULT NULL::uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_me uuid := auth.uid();
    v_name text := btrim(coalesce(p_full_name, ''));
    v_contact text := nullif(btrim(coalesce(p_contact, '')), '');
    v_old public.admin_profiles;
    v_fields text[] := '{}';
begin
    perform doctor_internal.require_system_admin();
    if p_request_key is not null and exists (
        select 1 from public.notifications where recipient_id = v_me and event_key = 'profile-update:' || p_request_key) then
        return jsonb_build_object('duplicate', true, 'changed', false);
    end if;
    if char_length(v_name) < 2 or char_length(v_name) > 120 then
        raise exception 'Enter a full name of 2 to 120 characters.' using errcode = '22023';
    end if;
    if v_contact is not null and v_contact !~ '^[0-9+()\-\s]{7,20}$' then
        raise exception 'Use 7 to 20 digits, spaces, +, - or brackets for the contact number.' using errcode = '22023';
    end if;
    select * into v_old from public.admin_profiles where account_id = v_me for update;
    if v_old.full_name is distinct from v_name then
        v_fields := pg_catalog.array_append(v_fields, 'full name');
    end if;
    if v_old.contact_number is distinct from v_contact then
        v_fields := pg_catalog.array_append(v_fields, 'contact number');
    end if;
    if cardinality(v_fields) = 0 then
        return jsonb_build_object('duplicate', false, 'changed', false);
    end if;
    update public.admin_profiles set full_name = v_name, contact_number = v_contact, updated_at = now() where account_id = v_me;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    values (v_me, v_me, 'profile-update:' || coalesce(p_request_key::text, extensions.gen_random_uuid()::text), 'profile_updated',
            'Profile updated', 'Your profile was updated: ' || array_to_string(v_fields, ', ') || '.', 'profile', v_me)
    on conflict (recipient_id, event_key) do nothing;
    perform doctor_internal.audit('admin_profile_updated', 'admin_profile', v_me, v_fields);
    return jsonb_build_object('duplicate', false, 'changed', true);
end
$function$;
REVOKE ALL ON FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_update_profile(p_full_name text, p_contact text, p_request_key uuid) TO authenticated;

COMMIT;
