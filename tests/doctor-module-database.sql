\set ON_ERROR_STOP on
begin;

create function pg_temp.expect(value boolean, description text) returns void
language plpgsql as $$
begin
    if value is distinct from true then raise exception 'Doctor database test failed: %',description; end if;
end
$$;
create function pg_temp.fid(tag text) returns uuid
language sql immutable as $$ select md5('clinic-doctor-fixture-v1:' || tag)::uuid $$;
create function pg_temp.actor(label text) returns void
language sql as $$
    select set_config('request.jwt.claims',jsonb_build_object('sub',current_setting('clinic.test.' || label),'role','authenticated')::text,true)
$$;

select pg_temp.expect(count(*) = 18 and bool_and(c.relrowsecurity),'18 application tables with RLS')
from pg_class c join pg_namespace n on n.oid = c.relnamespace
where n.nspname = 'public' and c.relkind = 'r' and c.relname in (
    'doctor_profiles','profile_correction_requests','clinics','healthcare_services','clinic_services',
    'doctor_clinic_assignments','patient_profiles','doctor_schedules','doctor_leaves','appointment_slots',
    'appointments','appointment_history','appointment_reschedule_requests','consultations','consultation_versions',
    'prescription_items','notifications','audit_logs');
select pg_temp.expect(count(*) = 2 and bool_and(not public)
    and bool_and(case id when 'doctor-profile-pictures' then file_size_limit = 5242880
        and allowed_mime_types = array['image/jpeg','image/png','image/webp']
        else file_size_limit = 10485760 and allowed_mime_types = array['application/pdf','image/jpeg','image/png'] end),
    'private Storage buckets have approved size and MIME limits')
from storage.buckets where id in ('doctor-profile-pictures','profile-correction-documents');
select pg_temp.expect(not doctor_internal.periods('[{"start":"09:00","end":"10:00"},{"start":"09:30","end":"11:00"}]'),
    'overlapping breaks rejected');
select pg_temp.expect(not doctor_internal.qualifications('[{"title":"Incomplete"}]'),'incomplete qualification rejected');
select pg_temp.expect(not doctor_internal.text_list(array['English',' english ']), 'normalised duplicates rejected');
select pg_temp.expect(not doctor_internal.approved_evidence(
    '[{"path":"11111111-1111-1111-1111-111111111111/11111111-1111-1111-1111-111111111112","mime_type":"application/pdf","size_bytes":10485761}]'),
    'oversized evidence metadata rejected');
select pg_temp.expect(not doctor_internal.approved_evidence(
    (select jsonb_agg(jsonb_build_object('path',
        '11111111-1111-1111-1111-111111111111/' || pg_temp.fid('excess:' || n),
        'mime_type','application/pdf','size_bytes',1)) from generate_series(1,4) n)),
    'four supporting documents are rejected');
select pg_temp.expect(not exists (select 1 from public.consultations c join public.appointments a on a.id=c.appointment_id
    where c.started_at < a.appointment_start or c.completed_at < a.appointment_start),
    'fixture consultations respect appointment timing');
select pg_temp.expect(doctor_internal.correction_enabled('designation')
    and not doctor_internal.correction_enabled('role')
    and doctor_internal.reschedule_hold() = interval '24 hours','approved correction and hold rules');

select set_config('clinic.test.' || replace(split_part(email,'@',1),'-','_'), id::text, true)
from auth.users where email like '%@doctor-fixture.example.com' and raw_app_meta_data @> '{"doctor_module_fixture":true}';
select pg_temp.expect((select count(*) from public.appointments where id in (
    select pg_temp.fid('appointment:' || i) from generate_series(1,27) i)) = 27,'27 fixture appointments');
select pg_temp.expect((select count(distinct status) from public.appointments where id in (
    select pg_temp.fid('appointment:' || i) from generate_series(1,27) i)) = 6,'fixture covers every appointment status');
select pg_temp.expect((select count(distinct status) from public.appointment_slots) = 5,
    'fixture covers every slot status');
select pg_temp.expect((select count(distinct r.status) from public.appointment_reschedule_requests r where r.appointment_id in (
    select pg_temp.fid('appointment:' || i) from generate_series(1,27) i)) = 5,'fixture covers every reschedule status');
select pg_temp.expect((select count(*) from public.consultations where appointment_id in (
    select pg_temp.fid('appointment:' || i) from generate_series(1,27) i)) = 10,'fixture consultation count');
select pg_temp.expect(not exists (
    select 1 from public.appointment_reschedule_requests r join public.appointment_slots s on s.id = r.proposed_slot_id
    where r.status = 'pending' and (s.status <> 'held' or s.hold_expires_at <> r.expires_at)),
    'pending reschedules reference corresponding held slots');
select pg_temp.expect(not exists (select 1 from public.consultations c join public.appointments a on a.id=c.appointment_id
    where (c.status='completed' and a.status<>'completed') or (c.status='draft' and a.status<>'in_progress')),
    'consultation/appointment status consistency');
select pg_temp.expect(not exists (select 1 from public.appointments a join public.appointment_slots s on s.id = a.slot_id
    where a.status <> 'cancelled' and s.status <> 'booked'),'noncancelled appointments own booked slots');
select pg_temp.expect(not exists (
    select 1 from public.appointment_slots s join public.doctor_schedules d on d.id = s.schedule_id
    where s.status = 'available' and s.start_at >= now()
      and not exists (select 1 from doctor_internal.slot_candidates(s.doctor_id,now()) c
          where (c.schedule_id,c.start_at,c.end_at) = (s.schedule_id,s.start_at,s.end_at))),
    'available slots respect hours, exceptions, breaks and leave');

-- Metadata-only fixtures exercise RLS in this rollback transaction.
update public.doctor_profiles set profile_picture_path = pg_temp.fid('test-avatar')::text
where id = pg_temp.fid('doctor:1');
insert into storage.objects(bucket_id,name)
select 'doctor-profile-pictures',profile_picture_path from public.doctor_profiles where id = pg_temp.fid('doctor:1');
insert into storage.objects(bucket_id,name) values
    ('profile-correction-documents',current_setting('clinic.test.doctor_01') || '/' || pg_temp.fid('test-document')),
    ('profile-correction-documents',current_setting('clinic.test.doctor_02') || '/' || pg_temp.fid('test-foreign-document'));
update public.profile_correction_requests set supporting_documents = jsonb_build_array(
    jsonb_build_object('path',current_setting('clinic.test.doctor_01') || '/' || pg_temp.fid('test-document'),
        'mime_type','application/pdf','size_bytes',1),
    jsonb_build_object('path',current_setting('clinic.test.doctor_02') || '/' || pg_temp.fid('test-foreign-document'),
        'mime_type','application/pdf','size_bytes',1))
where doctor_id = pg_temp.fid('doctor:1') and status = 'pending';

set local role anon;
do $$
begin
    begin
        perform 1 from public.doctor_profiles;
        raise exception 'Anonymous direct profile read succeeded';
    exception when insufficient_privilege then null; end;
    begin
        perform public.list_public_doctors();
        raise exception 'Anonymous projection succeeded';
    exception when insufficient_privilege then null; end;
end
$$;
reset role;

set local role authenticated;
select pg_temp.actor('doctor_04');
select pg_temp.expect(not exists (select 1 from public.doctor_profiles),'inactive Doctor excluded');
select pg_temp.actor('doctor_05');
select pg_temp.expect(not exists (select 1 from public.doctor_profiles),'first-login restricted Doctor excluded');
select pg_temp.actor('doctor_01');
select pg_temp.expect((select count(*) from public.doctor_profiles) = 1,'Doctor reads own profile only');
select pg_temp.expect(not exists (select 1 from public.patient_profiles),'Doctor receives no unrestricted patient profiles');
select pg_temp.expect(not exists (select 1 from public.appointments where doctor_id <> pg_temp.fid('doctor:1')),
    'Doctor sees assigned appointments only');
select pg_temp.expect((select count(*) from storage.objects where bucket_id = 'profile-correction-documents'
    and name like '%/' || pg_temp.fid('test-document')) = 1,'Doctor sees owned referenced evidence');
select pg_temp.expect(not exists (select 1 from storage.objects where bucket_id = 'profile-correction-documents'
    and name like '%/' || pg_temp.fid('test-foreign-document')),'mislinked foreign evidence stays private');

do $$
declare v integer; changed integer; ver public.consultation_versions;
begin
    select version into v from public.doctor_profiles;
    changed := public.update_doctor_profile(v,'{"biography":"Temporary rollback test.","contact_number":"TEST","languages":["Sinhala"]}');
    perform pg_temp.expect(changed = v + 1,'profile revision moves forward');
    perform pg_temp.expect(exists(select 1 from public.doctor_profiles
        where contact_number = 'TEST' and languages = array['Sinhala']), 'approved contact and language update');
    begin
        perform public.update_doctor_profile(changed,'{"languages":["Tamil"," tamil "]}');
        raise exception 'Duplicate language succeeded';
    exception when invalid_parameter_value then null; end;
    begin
        perform public.start_doctor_consultation(pg_temp.fid('appointment:14'),2);
        raise exception 'Future consultation start succeeded';
    exception when serialization_failure then null; end;
    begin
        perform public.change_doctor_appointment_status(pg_temp.fid('appointment:14'),2,'no_show');
        raise exception 'Early no-show succeeded';
    exception when invalid_parameter_value then null; end;
    begin
        perform public.set_doctor_public_visibility(pg_temp.fid('doctor:1'),changed,false);
        raise exception 'Doctor visibility update succeeded';
    exception when insufficient_privilege then null; end;
    begin
        perform public.submit_doctor_profile_correction('email','"fixture@example.com"','Invalid target',changed);
        raise exception 'Email correction accepted';
    exception when invalid_parameter_value then null; end;
    begin
        perform public.submit_doctor_profile_correction('designation','"Duplicate test"','Duplicate field',changed);
        raise exception 'Duplicate pending correction accepted';
    exception when unique_violation then null; end;
    begin
        perform doctor_internal.replace_validated_doctor_picture(changed,pg_temp.fid('test-avatar'));
        raise exception 'Doctor directly attached a picture';
    exception when insufficient_privilege then null; end;
    begin
        perform public.update_doctor_profile(v,'{"biography":"Stale update"}');
        raise exception 'Stale profile update succeeded';
    exception when serialization_failure then null; end;
    begin
        perform public.update_doctor_profile(changed,'{"registration_number":"FORBIDDEN"}');
        raise exception 'Restricted field update succeeded';
    exception when invalid_parameter_value then null; end;
    begin
        update public.user_accounts set status = 'inactive' where id = auth.uid();
        raise exception 'Account status update succeeded';
    exception when insufficient_privilege then null; end;
    begin
        perform public.save_doctor_schedule(null,null,pg_temp.fid('clinic:1'),'weekly',1::smallint,null,
            time '09:00',time '10:00',15,'[]',true,true,'{}');
        raise exception 'Overlapping schedule succeeded';
    exception when check_violation then null; end;
    begin
        perform public.save_doctor_schedule(null,null,pg_temp.fid('clinic:1'),'exception',null,
            (now() at time zone 'Asia/Colombo')::date + 10,time '07:00',time '08:00',15,'[]',true,true,'{}');
        raise exception 'Out-of-hours schedule succeeded';
    exception when check_violation then null; end;
    begin
        perform public.save_doctor_schedule(null,null,pg_temp.fid('clinic:1'),'exception',null,
            (now() at time zone 'Asia/Colombo')::date + 10,time '09:00',time '10:00',17,'[]',true,true,'{}');
        raise exception 'Invalid slot duration succeeded';
    exception when check_violation then null; end;
    begin
        perform public.change_doctor_appointment_status(pg_temp.fid('appointment:14'),1,'cancelled','test');
        raise exception 'Stale appointment update succeeded';
    exception when serialization_failure then null; end;
    begin
        perform public.change_doctor_appointment_status(pg_temp.fid('appointment:14'),2,'cancelled','');
        raise exception 'Cancellation without reason succeeded';
    exception when invalid_parameter_value then null; end;
    select v2.* into strict ver from public.consultation_versions v2
        join public.consultations c on c.id = v2.consultation_id where c.appointment_id = pg_temp.fid('appointment:11');
    begin
        perform public.save_doctor_consultation_draft(ver.id,ver.updated_at,
            'Fixture symptoms','Fixture diagnosis',null,null,null,null,
            '[{"medicine_name":"TEST","frequency":"Fixture frequency"}]');
        raise exception 'Missing dosage accepted';
    exception when not_null_violation then null; end;
    begin
        perform public.publish_doctor_consultation_version(ver.id,ver.updated_at);
        raise exception 'Publication without symptoms and diagnosis succeeded';
    exception when check_violation then null; end;
    perform public.refresh_doctor_slots();
    perform pg_temp.expect(exists (select 1 from public.appointment_slots where status = 'booked'),'regeneration keeps booked slots');
    begin
        insert into storage.objects(bucket_id,name) values('doctor-profile-pictures',auth.uid()::text || '/2ba5549f-9794-4581-8fc5-480f3e33f2fd');
        raise exception 'Unapproved Storage upload succeeded';
    exception when insufficient_privilege then null; end;
end
$$;

select pg_temp.expect(exists(select 1 from public.list_doctor_care_history(pg_temp.fid('appointment:11'))
    where patient_summary = 'Fictional patient summary'),'In-progress appointment grants patient-facing care history');
select pg_temp.actor('doctor_03');
select pg_temp.expect(exists(select 1 from public.list_doctor_care_history(pg_temp.fid('appointment:13'))
    where patient_summary = 'Fictional patient summary'),'Confirmed appointment grants patient-facing care history');
select pg_temp.expect(not exists(select 1 from public.list_doctor_care_history(pg_temp.fid('appointment:22'))),
    'Pending appointment does not grant cross-Doctor history');
select pg_temp.expect(not exists(select 1 from public.list_doctor_care_history(pg_temp.fid('appointment:14'))),
    'Unrelated Doctor cannot use another Doctor care appointment');

select pg_temp.actor('patient_01');
select pg_temp.expect(not exists (select 1 from public.doctor_profiles),'Patient cannot see full profile rows');
select pg_temp.expect(not exists (select 1 from public.consultation_versions),'Patient cannot see clinical rows');
select pg_temp.expect(not exists (select 1 from public.appointments where patient_id <> pg_temp.fid('patient:1')),
    'Patient sees owned appointments only');
select pg_temp.expect((select count(*) from public.list_public_doctors()) = 3,'Patient listing excludes inactive and restricted Doctors');
select pg_temp.expect(not exists(select 1 from public.list_public_doctors() d
    where to_jsonb(d) ?| array['registration_number','contact_number','profile_picture_path','account_id']),
    'directory projection contains no private profile identifiers or contact data');
select pg_temp.expect(not exists (select 1 from storage.objects where bucket_id = 'profile-correction-documents'),
    'Patient cannot read correction evidence');
select pg_temp.expect(not exists (select 1 from storage.objects where bucket_id = 'doctor-profile-pictures')
    and public.can_read_public_doctor_picture(pg_temp.fid('test-avatar')),
    'Patient cannot list avatar objects and can request a visible opaque picture');
with first_page as (
    select * from public.list_doctor_booking_slots(pg_temp.fid('clinic-service:1:1'),null,null,1)
)
select pg_temp.expect(exists(select 1 from first_page f
    cross join lateral public.list_doctor_booking_slots(pg_temp.fid('clinic-service:1:1'),f.start_at,f.slot_id,1) n
    where (n.start_at,n.slot_id) > (f.start_at,f.slot_id)), 'stable slot cursor advances past first result');
reset role;

do $$
declare v uuid; prescription uuid; draft uuid; own_consultation uuid;
begin
    select mc.id into own_consultation from public.consultations mc where mc.appointment_id = pg_temp.fid('appointment:1');
    perform set_config('clinic.test.own_consultation',own_consultation::text,true);
    select cv.id into v from public.consultation_versions cv where cv.status = 'published' order by id limit 1;
    select pi.id into prescription from public.prescription_items pi
    join public.consultation_versions cv on cv.id = pi.consultation_version_id where cv.status = 'published' limit 1;
    begin
        update public.consultation_versions set clinical_notes = 'FORBIDDEN' where id = v;
        raise exception 'Published record changed';
    exception when check_violation then null; end;
    begin
        delete from public.prescription_items where id = prescription;
        raise exception 'Published prescription deleted';
    exception when check_violation then null; end;
    begin
        delete from public.audit_logs where id = pg_temp.fid('completion-marker');
        raise exception 'Audit marker deleted';
    exception when check_violation then null; end;
    select cv.id into draft from public.consultation_versions cv join public.consultations c on c.id = cv.consultation_id
    where c.appointment_id = pg_temp.fid('appointment:11');
    perform set_config('clinic.test.draft',draft::text,true);
end
$$;

set local role authenticated;
select pg_temp.actor('patient_01');
select pg_temp.expect(public.get_patient_consultation_summary(current_setting('clinic.test.own_consultation')::uuid)
    ? 'patient_summary','Patient receives authorised published summary');
select pg_temp.expect(not (public.get_patient_consultation_summary(current_setting('clinic.test.own_consultation')::uuid)
    ?| array['clinical_notes','symptoms','diagnosis']),'Patient summary omits internal clinical fields');
select pg_temp.actor('patient_02');
select pg_temp.expect(public.get_patient_consultation_summary(current_setting('clinic.test.own_consultation')::uuid) is null,
    'Other Patient cannot retrieve summary');
select pg_temp.actor('admin_01');
select pg_temp.expect(not exists (select 1 from public.consultation_versions),'Admin has no clinical record by role alone');
do $$
declare stale_request uuid;
begin
    select id into strict stale_request from public.profile_correction_requests
    where doctor_id = pg_temp.fid('doctor:3') and status = 'pending';
    begin
        perform public.review_doctor_profile_correction(stale_request,true,null);
        raise exception 'Stale target correction approved';
    exception when serialization_failure then null; end;
end
$$;
select public.set_doctor_public_visibility(id,version,false)
from public.doctor_profiles where id = pg_temp.fid('doctor:1');
select pg_temp.actor('patient_01');
select pg_temp.expect(not public.can_read_public_doctor_picture(pg_temp.fid('test-avatar')),
    'hidden Doctor picture no longer authorised');
select pg_temp.actor('admin_01');
select pg_temp.expect(public.set_doctor_clinic_assignment(pg_temp.fid('doctor:1'),pg_temp.fid('clinic-service:1:1'),false)
    is not null,'Admin can end an assignment without deleting history');
select pg_temp.expect(exists(select 1 from public.doctor_clinic_assignments
    where doctor_id = pg_temp.fid('doctor:1') and clinic_service_id = pg_temp.fid('clinic-service:1:1')
        and status = 'inactive' and ended_at is not null),'Ended assignment is retained');
select pg_temp.actor('receptionist_01');
select pg_temp.expect(not exists (select 1 from public.prescription_items),'Receptionist cannot see prescriptions');
reset role;

select pg_temp.expect(not has_function_privilege('authenticated',
    'doctor_internal.maintain_doctor_availability(uuid,integer)','EXECUTE'),'maintenance not granted to clients');
select pg_temp.expect((select processed from doctor_internal.maintain_doctor_availability(null,2)) = 2,
    'maintenance processes a bounded Doctor batch');

rollback;
\echo Doctor schema, workflow and RLS checks passed.
