-- DB02: Canonical Support Foundation (schema-only export from healthcare-development xkpikqcytpfjezzgaxgf)
-- Additive prerequisite ordered before 20261215000000_patient_support_status_history.sql.
-- Preserves existing admin_profiles if already present.

BEGIN;

ALTER TABLE public.notifications
    ADD COLUMN IF NOT EXISTS sender_id uuid REFERENCES public.user_accounts(id);

CREATE SEQUENCE IF NOT EXISTS doctor_internal.support_codes START 1 INCREMENT 1;

CREATE TABLE IF NOT EXISTS public.admin_profiles (
    account_id uuid PRIMARY KEY REFERENCES public.user_accounts(id),
    full_name text NOT NULL CHECK (btrim(full_name) <> '' AND char_length(full_name) <= 120),
    contact_number text CHECK (contact_number IS NULL OR char_length(contact_number) <= 30),
    admin_level text NOT NULL CHECK (admin_level IN ('system', 'clinic')),
    created_by uuid REFERENCES public.user_accounts(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

ALTER TABLE public.admin_profiles ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.admin_profiles FROM PUBLIC, anon, authenticated;

CREATE OR REPLACE FUNCTION doctor_internal.is_system_admin()
 RETURNS boolean
 LANGUAGE sql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
    select coalesce(doctor_internal.role() = 'admin' and exists (
        select 1 from public.admin_profiles where account_id = auth.uid() and admin_level = 'system'), false)
$function$;

CREATE OR REPLACE FUNCTION doctor_internal.require_system_admin()
 RETURNS void
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
    if not doctor_internal.is_system_admin() then
        raise exception 'Only system administrators can manage users.' using errcode = '42501';
    end if;
end
$function$;

CREATE TABLE IF NOT EXISTS public.support_submissions (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    reference text NOT NULL UNIQUE DEFAULT doctor_internal.code('SUP'::text, 'doctor_internal.support_codes'::regclass),
    patient_id uuid NOT NULL REFERENCES public.patient_profiles(id),
    type text NOT NULL CHECK (type IN ('system', 'clinic')),
    category text NOT NULL CHECK (category IN ('inquiry', 'complaint', 'feedback', 'appointment_request')),
    subject text NOT NULL CHECK (btrim(subject) <> '' AND char_length(subject) <= 150),
    message text NOT NULL CHECK (btrim(message) <> '' AND char_length(message) <= 4000),
    status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'in_progress', 'resolved', 'closed')),
    clinic_id uuid REFERENCES public.clinics(id),
    appointment_id uuid REFERENCES public.appointments(id),
    request_key uuid,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    resolved_at timestamptz,
    resolved_by uuid REFERENCES public.user_accounts(id),
    CONSTRAINT support_patient_request_key UNIQUE (patient_id, request_key),
    CONSTRAINT support_destination_rules CHECK (
        ((type = 'system') AND (category IN ('inquiry', 'complaint', 'feedback')) AND (clinic_id IS NULL) AND (appointment_id IS NULL))
        OR ((type = 'clinic') AND (clinic_id IS NOT NULL) AND ((category = 'appointment_request') = (appointment_id IS NOT NULL)))
    ),
    CONSTRAINT support_resolution_rules CHECK (
        (status IN ('resolved', 'closed')) = ((resolved_at IS NOT NULL) AND (resolved_by IS NOT NULL))
    )
);

CREATE TABLE IF NOT EXISTS public.support_messages (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    submission_id uuid NOT NULL REFERENCES public.support_submissions(id),
    sender_id uuid NOT NULL REFERENCES public.user_accounts(id),
    body text NOT NULL CHECK (btrim(body) <> '' AND char_length(body) <= 4000),
    request_key uuid,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (submission_id, request_key)
);

CREATE TABLE IF NOT EXISTS public.support_status_events (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    submission_id uuid NOT NULL REFERENCES public.support_submissions(id),
    actor_id uuid NOT NULL REFERENCES public.user_accounts(id),
    from_status text NOT NULL CHECK (from_status IN ('open', 'in_progress', 'resolved', 'closed')),
    to_status text NOT NULL CHECK (to_status IN ('open', 'in_progress', 'resolved', 'closed')),
    request_key uuid,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (submission_id, request_key)
);

CREATE INDEX IF NOT EXISTS support_submissions_admin_idx ON public.support_submissions USING btree (type, category, status, created_at DESC);
CREATE INDEX IF NOT EXISTS support_submissions_patient_idx ON public.support_submissions USING btree (patient_id, created_at DESC);
CREATE INDEX IF NOT EXISTS support_messages_thread_idx ON public.support_messages USING btree (submission_id, created_at);
CREATE INDEX IF NOT EXISTS support_status_events_thread_idx ON public.support_status_events USING btree (submission_id, created_at);

ALTER TABLE public.support_submissions ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.support_messages ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.support_status_events ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON public.support_submissions, public.support_messages, public.support_status_events FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.support_submissions, public.support_messages TO authenticated;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE schemaname = 'public' AND tablename = 'support_submissions' AND policyname = 'support_submission_patient_read') THEN
        CREATE POLICY support_submission_patient_read ON public.support_submissions
            FOR SELECT TO public
            USING (public.has_application_access() AND EXISTS (
                SELECT 1 FROM public.patient_profiles pp
                WHERE pp.id = support_submissions.patient_id AND pp.account_id = auth.uid()
            ));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_policies WHERE schemaname = 'public' AND tablename = 'support_messages' AND policyname = 'support_message_patient_read') THEN
        CREATE POLICY support_message_patient_read ON public.support_messages
            FOR SELECT TO public
            USING (public.has_application_access() AND EXISTS (
                SELECT 1 FROM public.support_submissions s
                JOIN public.patient_profiles pp ON pp.id = s.patient_id
                WHERE s.id = support_messages.submission_id AND pp.account_id = auth.uid()
            ));
    END IF;
END $$;

CREATE OR REPLACE FUNCTION doctor_internal.support_validate()
 RETURNS trigger
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
begin
    if new.appointment_id is not null and not exists (
        select 1 from public.appointments a
        where a.id = new.appointment_id and a.patient_id = new.patient_id and a.clinic_id = new.clinic_id) then
        raise exception 'The appointment must belong to the patient and the selected clinic.' using errcode = '22023';
    end if;
    if tg_op = 'UPDATE' then
        if new.reference <> old.reference or new.patient_id <> old.patient_id or new.type <> old.type or new.category <> old.category
           or new.subject <> old.subject or new.message <> old.message or new.clinic_id is distinct from old.clinic_id
           or new.appointment_id is distinct from old.appointment_id or new.created_at <> old.created_at then
            raise exception 'Submission content cannot be changed.' using errcode = '42501';
        end if;
        new.updated_at := now();
    end if;
    return new;
end
$function$;

CREATE OR REPLACE FUNCTION doctor_internal.support_immutable()
 RETURNS trigger
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
begin
    raise exception 'Support history is append-only.' using errcode = '42501';
end
$function$;

CREATE OR REPLACE FUNCTION doctor_internal.support_notify_new()
 RETURNS trigger
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_sender uuid;
begin
    if new.type <> 'system' then
        return new;
    end if;
    select account_id into v_sender from public.patient_profiles where id = new.patient_id;
    insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
    select ua.id, v_sender, 'support-new:' || new.id, 'support_submission_new', 'New support ' || new.category,
           'Submission ' || new.reference || ' is waiting in the Support Inbox.', 'support_submission', new.id
    from public.user_accounts ua
    join public.admin_profiles ap on ap.account_id = ua.id
    where ap.admin_level = 'system' and ua.status = 'active'
    on conflict (recipient_id, event_key) do nothing;
    return new;
end
$function$;

CREATE OR REPLACE FUNCTION doctor_internal.support_next(p_status text)
 RETURNS text[]
 LANGUAGE sql
 IMMUTABLE
 SET search_path TO ''
AS $function$
    select case p_status when 'open' then array['in_progress', 'resolved'] when 'in_progress' then array['resolved', 'closed']
                         when 'resolved' then array['in_progress', 'closed'] when 'closed' then array['in_progress'] else array[]::text[] end
$function$;

DROP TRIGGER IF EXISTS support_validate ON public.support_submissions;
CREATE TRIGGER support_validate BEFORE INSERT OR UPDATE ON public.support_submissions FOR EACH ROW EXECUTE FUNCTION doctor_internal.support_validate();

DROP TRIGGER IF EXISTS support_notify_new ON public.support_submissions;
CREATE TRIGGER support_notify_new AFTER INSERT ON public.support_submissions FOR EACH ROW EXECUTE FUNCTION doctor_internal.support_notify_new();

DROP TRIGGER IF EXISTS support_messages_append_only ON public.support_messages;
CREATE TRIGGER support_messages_append_only BEFORE DELETE OR UPDATE ON public.support_messages FOR EACH ROW EXECUTE FUNCTION doctor_internal.support_immutable();

DROP TRIGGER IF EXISTS support_events_append_only ON public.support_status_events;
CREATE TRIGGER support_events_append_only BEFORE DELETE OR UPDATE ON public.support_status_events FOR EACH ROW EXECUTE FUNCTION doctor_internal.support_immutable();

CREATE OR REPLACE FUNCTION public.submit_support_request(p_type text, p_category text, p_subject text, p_message text, p_clinic uuid DEFAULT NULL::uuid, p_appointment uuid DEFAULT NULL::uuid, p_request_key uuid DEFAULT NULL::uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_patient uuid;
    v_row public.support_submissions;
begin
    if doctor_internal.role() is distinct from 'patient' then
        raise exception 'Access denied' using errcode = '42501';
    end if;
    select id into v_patient from public.patient_profiles where account_id = auth.uid();
    if v_patient is null then
        raise exception 'Patient profile not found.' using errcode = '22023';
    end if;
    if p_request_key is not null then
        select * into v_row from public.support_submissions where patient_id = v_patient and request_key = p_request_key;
        if found then
            return jsonb_build_object('id', v_row.id, 'reference', v_row.reference, 'duplicate', true);
        end if;
    end if;
    if p_type = 'clinic' and not exists (select 1 from public.clinics where id = p_clinic and status = 'active') then
        raise exception 'Select a valid clinic.' using errcode = '22023';
    end if;
    insert into public.support_submissions(patient_id, type, category, subject, message, clinic_id, appointment_id, request_key)
    values (v_patient, p_type, p_category, btrim(p_subject), btrim(p_message),
            case when p_type = 'clinic' then p_clinic end, case when p_category = 'appointment_request' then p_appointment end, p_request_key)
    returning * into v_row;
    return jsonb_build_object('id', v_row.id, 'reference', v_row.reference, 'duplicate', false);
end
$function$;

CREATE OR REPLACE FUNCTION public.admin_support_overview(p_search text DEFAULT NULL::text, p_category text DEFAULT NULL::text, p_status text DEFAULT NULL::text, p_from date DEFAULT NULL::date, p_to date DEFAULT NULL::date, p_sort text DEFAULT 'created'::text, p_dir text DEFAULT 'desc'::text, p_limit integer DEFAULT 10, p_offset integer DEFAULT 0)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
    v_search text := nullif(btrim(coalesce(p_search, '')), '');
    v_sort text := case when p_sort in ('created', 'updated', 'reference', 'subject', 'category', 'status', 'patient') then p_sort else 'created' end;
    v_dir text := case when p_dir = 'asc' then 'asc' else 'desc' end;
    v_lim integer := least(greatest(coalesce(p_limit, 10), 1), 100);
    v_off integer := greatest(coalesce(p_offset, 0), 0);
begin
    perform doctor_internal.require_system_admin();
    if p_category is not null and p_category not in ('inquiry', 'complaint', 'feedback') then
        raise exception 'Unknown category.' using errcode = '22023';
    end if;
    if p_status is not null and p_status not in ('open', 'in_progress', 'resolved', 'closed') then
        raise exception 'Unknown status.' using errcode = '22023';
    end if;
    if p_from is not null and p_to is not null and p_from > p_to then
        raise exception 'The start date must be on or before the end date.' using errcode = '22023';
    end if;
    with base as (
        select s.id, s.reference, s.subject, s.category, s.status, s.created_at, s.updated_at, pp.full_name as patient_name
        from public.support_submissions s join public.patient_profiles pp on pp.id = s.patient_id
        where s.type = 'system' and s.category in ('inquiry', 'complaint', 'feedback')
    ), f as (
        select * from base b
        where (p_category is null or b.category = p_category) and (p_status is null or b.status = p_status)
          and (p_from is null or (b.created_at at time zone 'Asia/Colombo')::date >= p_from)
          and (p_to is null or (b.created_at at time zone 'Asia/Colombo')::date <= p_to)
          and (v_search is null or b.reference ilike '%' || v_search || '%' or b.subject ilike '%' || v_search || '%' or b.patient_name ilike '%' || v_search || '%')
    )
    select jsonb_build_object(
        'totals', (select jsonb_build_object('total', count(*), 'open', count(*) filter (where status = 'open'),
                          'in_progress', count(*) filter (where status = 'in_progress'), 'resolved', count(*) filter (where status = 'resolved'),
                          'closed', count(*) filter (where status = 'closed')) from base),
        'matching', (select count(*) from f),
        'rows', (select coalesce(jsonb_agg(to_jsonb(r) - 'k_text' - 'k_num' order by
                         case when v_dir = 'asc' then r.k_text end asc nulls last, case when v_dir = 'desc' then r.k_text end desc nulls last,
                         case when v_dir = 'asc' then r.k_num end asc nulls last, case when v_dir = 'desc' then r.k_num end desc nulls last, r.id), '[]'::jsonb)
                 from (select x.id, x.reference, x.subject, x.category, x.patient_name, x.status,
                              to_char(x.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as created,
                              to_char(x.updated_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI') as updated,
                              case v_sort when 'reference' then x.reference when 'subject' then x.subject when 'category' then x.category
                                          when 'status' then x.status when 'patient' then x.patient_name end as k_text,
                              case v_sort when 'created' then extract(epoch from x.created_at) when 'updated' then extract(epoch from x.updated_at) end as k_num
                       from f x
                       order by
                        case when v_dir = 'asc' then (case v_sort when 'reference' then x.reference when 'subject' then x.subject when 'category' then x.category when 'status' then x.status when 'patient' then x.patient_name end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'reference' then x.reference when 'subject' then x.subject when 'category' then x.category when 'status' then x.status when 'patient' then x.patient_name end) end desc nulls last,
                        case when v_dir = 'asc' then (case v_sort when 'created' then extract(epoch from x.created_at) when 'updated' then extract(epoch from x.updated_at) end) end asc nulls last,
                        case when v_dir = 'desc' then (case v_sort when 'created' then extract(epoch from x.created_at) when 'updated' then extract(epoch from x.updated_at) end) end desc nulls last,
                        x.id
                       limit v_lim offset v_off) r)
    ) into result;
    return result;
end
$function$;

CREATE OR REPLACE FUNCTION public.admin_support_detail(p_id uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    result jsonb;
begin
    perform doctor_internal.require_system_admin();
    select jsonb_build_object(
        'id', s.id, 'reference', s.reference, 'subject', s.subject, 'category', s.category, 'status', s.status, 'message', s.message,
        'patient_name', pp.full_name, 'patient_email', au.email::text, 'patient_contact', pp.contact_number,
        'created', to_char(s.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'updated', to_char(s.updated_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'resolved_at', to_char(s.resolved_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
        'resolved_by', (select coalesce(a.full_name, u.email::text) from auth.users u left join public.admin_profiles a on a.account_id = u.id where u.id = s.resolved_by),
        'next_statuses', to_jsonb(doctor_internal.support_next(s.status)),
        'messages', (select coalesce(jsonb_agg(jsonb_build_object(
                        'id', m.id, 'body', m.body, 'created', to_char(m.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'),
                        'sender_name', coalesce(mp.full_name, ma.full_name, mu.email::text),
                        'sender_role', case when ma.account_id is not null then case ma.admin_level when 'system' then 'System administrator' else 'Administrator' end
                                            when mp.id is not null then 'Patient' else 'Staff' end) order by m.created_at, m.id), '[]'::jsonb)
                     from public.support_messages m
                     join auth.users mu on mu.id = m.sender_id
                     left join public.patient_profiles mp on mp.account_id = m.sender_id
                     left join public.admin_profiles ma on ma.account_id = m.sender_id
                     where m.submission_id = s.id),
        'events', (select coalesce(jsonb_agg(jsonb_build_object(
                        'at', to_char(e.created_at at time zone 'Asia/Colombo', 'YYYY-MM-DD HH24:MI'), 'from', e.from_status, 'to', e.to_status,
                        'by', (select coalesce(a2.full_name, u2.email::text) from auth.users u2 left join public.admin_profiles a2 on a2.account_id = u2.id where u2.id = e.actor_id))
                        order by e.created_at, e.id), '[]'::jsonb)
                   from public.support_status_events e where e.submission_id = s.id)
    ) into result
    from public.support_submissions s
    join public.patient_profiles pp on pp.id = s.patient_id
    left join auth.users au on au.id = pp.account_id
    where s.id = p_id and s.type = 'system' and s.category in ('inquiry', 'complaint', 'feedback');
    if result is null then
        raise exception 'Submission not found.' using errcode = 'P0002';
    end if;
    return result;
end
$function$;

CREATE OR REPLACE FUNCTION public.admin_support_reply(p_id uuid, p_body text, p_resolve boolean DEFAULT false, p_request_key uuid DEFAULT NULL::uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_actor uuid := auth.uid();
    v_body text := btrim(coalesce(p_body, ''));
    s public.support_submissions;
    v_msg uuid;
    v_new text;
    v_recipient uuid;
begin
    perform doctor_internal.require_system_admin();
    if char_length(v_body) < 1 or char_length(v_body) > 4000 then
        raise exception 'Enter the reply text (1 to 4000 characters).' using errcode = '22023';
    end if;
    select * into s from public.support_submissions
    where id = p_id and type = 'system' and category in ('inquiry', 'complaint', 'feedback') for update;
    if not found then
        raise exception 'Submission not found.' using errcode = 'P0002';
    end if;
    if p_request_key is not null and exists (select 1 from public.support_messages where submission_id = p_id and request_key = p_request_key) then
        return jsonb_build_object('duplicate', true, 'status', s.status);
    end if;
    if s.status = 'closed' then
        raise exception 'Reopen this submission before replying.' using errcode = '22023';
    end if;
    insert into public.support_messages(submission_id, sender_id, body, request_key) values (p_id, v_actor, v_body, p_request_key) returning id into v_msg;
    v_new := case when coalesce(p_resolve, false) then 'resolved' when s.status = 'open' then 'in_progress' else s.status end;
    if v_new <> s.status then
        update public.support_submissions
        set status = v_new, resolved_at = case when v_new = 'resolved' then now() end, resolved_by = case when v_new = 'resolved' then v_actor end
        where id = p_id;
        insert into public.support_status_events(submission_id, actor_id, from_status, to_status) values (p_id, v_actor, s.status, v_new);
    end if;
    select account_id into v_recipient from public.patient_profiles where id = s.patient_id;
    if v_recipient is not null then
        insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
        values (v_recipient, v_actor, 'support-reply:' || v_msg, 'support_reply', 'Reply to your support request',
                'Support has replied to ' || s.reference || case when v_new = 'resolved' and s.status <> 'resolved' then ' and marked it resolved.' else '.' end,
                'support_submission', p_id)
        on conflict (recipient_id, event_key) do nothing;
    end if;
    perform doctor_internal.audit('support_reply_sent', 'support_submission', p_id,
                                  case when v_new <> s.status then array['reply', 'status'] else array['reply'] end);
    return jsonb_build_object('duplicate', false, 'status', v_new, 'message_id', v_msg);
end
$function$;

CREATE OR REPLACE FUNCTION public.admin_support_set_status(p_id uuid, p_status text, p_request_key uuid DEFAULT NULL::uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    v_actor uuid := auth.uid();
    s public.support_submissions;
    v_event uuid;
    v_recipient uuid;
begin
    perform doctor_internal.require_system_admin();
    select * into s from public.support_submissions
    where id = p_id and type = 'system' and category in ('inquiry', 'complaint', 'feedback') for update;
    if not found then
        raise exception 'Submission not found.' using errcode = 'P0002';
    end if;
    if p_request_key is not null and exists (select 1 from public.support_status_events where submission_id = p_id and request_key = p_request_key) then
        return jsonb_build_object('duplicate', true, 'status', s.status);
    end if;
    if not (p_status = any (doctor_internal.support_next(s.status))) then
        raise exception 'That status change is not allowed from %.', s.status using errcode = '22023';
    end if;
    update public.support_submissions
    set status = p_status, resolved_at = case when p_status in ('resolved', 'closed') then coalesce(resolved_at, now()) end,
        resolved_by = case when p_status in ('resolved', 'closed') then coalesce(resolved_by, v_actor) end
    where id = p_id;
    insert into public.support_status_events(submission_id, actor_id, from_status, to_status, request_key)
    values (p_id, v_actor, s.status, p_status, p_request_key) returning id into v_event;
    select account_id into v_recipient from public.patient_profiles where id = s.patient_id;
    if v_recipient is not null then
        insert into public.notifications(recipient_id, sender_id, event_key, type, title, message, reference_type, reference_id)
        values (v_recipient, v_actor, 'support-status:' || v_event, 'support_status', 'Support request updated',
                'Your request ' || s.reference || ' is now ' || case p_status when 'in_progress' then 'in progress' else p_status end || '.',
                'support_submission', p_id)
        on conflict (recipient_id, event_key) do nothing;
    end if;
    perform doctor_internal.audit(case when s.status in ('resolved', 'closed') and p_status = 'in_progress' then 'support_reopened' else 'support_status_changed' end,
                                  'support_submission', p_id, array['status']);
    return jsonb_build_object('duplicate', false, 'status', p_status);
end
$function$;

REVOKE ALL ON FUNCTION public.submit_support_request(text,text,text,text,uuid,uuid,uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.submit_support_request(text,text,text,text,uuid,uuid,uuid) TO authenticated;

REVOKE ALL ON FUNCTION public.admin_support_overview(text,text,text,date,date,text,text,integer,integer) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_support_overview(text,text,text,date,date,text,text,integer,integer) TO authenticated;

REVOKE ALL ON FUNCTION public.admin_support_detail(uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_support_detail(uuid) TO authenticated;

REVOKE ALL ON FUNCTION public.admin_support_reply(uuid,text,boolean,uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_support_reply(uuid,text,boolean,uuid) TO authenticated;

REVOKE ALL ON FUNCTION public.admin_support_set_status(uuid,text,uuid) FROM PUBLIC, anon, service_role;
GRANT EXECUTE ON FUNCTION public.admin_support_set_status(uuid,text,uuid) TO authenticated;

COMMIT;
