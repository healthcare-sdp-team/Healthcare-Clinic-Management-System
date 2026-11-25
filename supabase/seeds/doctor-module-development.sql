\set ON_ERROR_STOP on
begin;

do $$
begin
    if current_setting('clinic.doctor_fixture', true) is distinct from 'confirmed-local'
        or (inet_server_addr() is not null and inet_server_addr() not in ('127.0.0.1'::inet,'::1'::inet)) then
        raise exception 'This fixture requires explicit confirmation on a dedicated local database';
    end if;
end
$$;

create function pg_temp.fixture_uuid(tag text) returns uuid
language sql immutable as $$ select md5('clinic-doctor-fixture-v1:' || tag)::uuid $$;

create function pg_temp.fixture_actor(actor uuid) returns void
language sql as $$
    select set_config('request.jwt.claims',jsonb_build_object('sub',actor,'role','authenticated')::text,true)::text
$$;

do $$
declare
    local_today date := (now() at time zone 'Asia/Colombo')::date;
    admin uuid;
    doctors uuid[];
    patients uuid[];
    d uuid;
    p uuid;
    profile public.doctor_profiles;
    clinic uuid := pg_temp.fixture_uuid('clinic:1');
    service uuid;
    hours jsonb;
    i integer;
    j integer;
    week_day smallint;
    s public.appointment_slots;
    next_slot public.appointment_slots;
    a public.appointments;
    consult_version uuid;
    consult uuid;
    timestamp_version timestamptz;
    correction uuid;
    reschedule uuid;
    baseline integer;
    fixture_patient integer;
begin
    perform pg_advisory_xact_lock(hashtextextended('clinic-doctor-fixture-v1',0));
    if exists (select 1 from public.audit_logs where id = pg_temp.fixture_uuid('completion-marker')
        and action = 'development_fixture_loaded' and entity_id = pg_temp.fixture_uuid('doctor:1')) then
        if (select count(*) from public.doctor_profiles where id in
                (select pg_temp.fixture_uuid('doctor:' || n) from generate_series(1,5) n)) <> 5
            or (select count(*) from public.patient_profiles where id in
                (select pg_temp.fixture_uuid('patient:' || n) from generate_series(1,10) n)) <> 10
            or (select count(*) from public.appointments where id in
                (select pg_temp.fixture_uuid('appointment:' || n) from generate_series(1,27) n)) <> 27
            or (select count(*) from public.clinics where id in
                (select pg_temp.fixture_uuid('clinic:' || n) from generate_series(1,3) n)) <> 3
            or (select count(*) from public.healthcare_services where id in
                (select pg_temp.fixture_uuid('service:' || n) from generate_series(1,5) n)) <> 5
            or (select count(*) from public.profile_correction_requests where doctor_id in
                (select pg_temp.fixture_uuid('doctor:' || n) from generate_series(1,5) n)) <> 6
            or (select count(*) from public.consultations where appointment_id in
                (select pg_temp.fixture_uuid('appointment:' || n) from generate_series(1,27) n)) <> 10 then
            raise exception 'Doctor fixture data is incomplete; recreate the dedicated local database';
        end if;
        raise notice 'Doctor fixtures already loaded; preserved existing fixture state';
        return;
    end if;

    select ua.id into strict admin from public.user_accounts ua join auth.users u on u.id = ua.id
    where u.email = 'admin-01@doctor-fixture.example.com' and ua.role = 'admin'
        and u.raw_app_meta_data @> '{"doctor_module_fixture":true}';
    select array_agg(ua.id order by u.email) into doctors
        from public.user_accounts ua join auth.users u on u.id = ua.id
        where u.email ~ '^doctor-0[1-5]@doctor-fixture\.example\.com$' and ua.role = 'doctor'
            and u.raw_app_meta_data @> '{"doctor_module_fixture":true}';
    select array_agg(ua.id order by u.email) into patients
        from public.user_accounts ua join auth.users u on u.id = ua.id
        where u.email ~ '^patient-(0[1-9]|10)@doctor-fixture\.example\.com$' and ua.role = 'patient'
            and u.raw_app_meta_data @> '{"doctor_module_fixture":true}';
    if cardinality(doctors) is distinct from 5 or cardinality(patients) is distinct from 10
        or (select count(*) from public.user_accounts ua join auth.users u on u.id = ua.id where ua.role = 'receptionist'
            and u.email ~ '^receptionist-0[12]@doctor-fixture\.example\.com$'
            and u.raw_app_meta_data @> '{"doctor_module_fixture":true}') <> 2 then
        raise exception 'Provision the 18 local Auth fixture accounts first';
    end if;

    for i in 1..5 loop
        insert into public.doctor_profiles(id,account_id,full_name,contact_number,registration_number,designation,
            specialisations,qualifications,languages,biography,is_public)
        values(pg_temp.fixture_uuid('doctor:' || i),doctors[i],
            (array['Dr. Mira Fern','Dr. Nilan Vale','Dr. Asha Reed','Dr. Tevan Brook','Dr. Hana Birch'])[i],
            '+1-202-555-01' || lpad(i::text,2,'0'), 'FIXTURE-REG-' || i,
            (array['General practitioner','Consultant','Specialist','Visiting Doctor','Medical officer'])[i],
            array[(array['General medicine','Cardiology','Dermatology','Paediatrics','General medicine'])[i]],
            '[{"title":"Fictional clinical degree","institution":"Example Training Institute"},{"title":"Synthetic fellowship","institution":"Example Teaching Centre"}]',
            case when i % 2 = 0 then array['English','Tamil'] else array['English','Sinhala'] end,
            'Fictional staff profile for development only.',i <> 5);
    end loop;
    for i in 1..10 loop
        insert into public.patient_profiles(id,account_id,full_name,date_of_birth,contact_number,address)
        values(pg_temp.fixture_uuid('patient:' || i),case when i < 10 then patients[i] end,
            (array['Maya Finch','Ravi Moss','Nora Lake','Adil Reed','Leena Sky','Iman Vale','Dara Ash','Sam Glen','Ari Dove','Tara Elm'])[i],
            make_date(1978 + i * 3,1 + i % 12,5 + i),'+1-202-555-02' || lpad(i::text,2,'0'),
            'Fictional development address ' || i);
    end loop;
    for i in 1..3 loop
        select jsonb_object_agg(k,jsonb_build_array(jsonb_build_object('start',
            case when i = 2 then '08:30' else '08:00' end,'end',case when i = 2 then '17:00' else '18:00' end)))
        into hours from generate_series(1,7) k;
        insert into public.clinics(id,name,address,contact_number,email,operating_hours,status)
        values(pg_temp.fixture_uuid('clinic:' || i),(array['Fernbank Demo Clinic','Harbour Demo Clinic','Cedar Demo Clinic'])[i],
            'Fictional test address ' || i,'+1-202-555-03' || lpad(i::text,2,'0'),
            'clinic-' || i || '@example.com',hours,case when i = 3 then 'inactive' else 'active' end);
    end loop;
    for i in 1..5 loop
        insert into public.healthcare_services(id,name,description)
        values(pg_temp.fixture_uuid('service:' || i),(array['General Consultation','Cardiology Consultation',
            'Dermatology Consultation','Paediatric Consultation','Follow-up Consultation'])[i],'Development catalogue fixture');
    end loop;
    for i in 1..3 loop
        for j in 1..5 loop
            if (i = 1 and j in (1,2,3,5)) or (i = 2 and j in (1,4,5)) or (i = 3 and j = 1) then
                insert into public.clinic_services(id,clinic_id,service_id)
                values(pg_temp.fixture_uuid('clinic-service:' || i || ':' || j),pg_temp.fixture_uuid('clinic:' || i),pg_temp.fixture_uuid('service:' || j));
            end if;
        end loop;
    end loop;
    for i in 1..5 loop
        insert into public.doctor_clinic_assignments(doctor_id,clinic_service_id,assigned_by)
        values(pg_temp.fixture_uuid('doctor:' || i),pg_temp.fixture_uuid('clinic-service:1:1'),admin);
    end loop;
    insert into public.doctor_clinic_assignments(doctor_id,clinic_service_id,assigned_by)
    values(pg_temp.fixture_uuid('doctor:1'),pg_temp.fixture_uuid('clinic-service:1:5'),admin),
        (pg_temp.fixture_uuid('doctor:1'),pg_temp.fixture_uuid('clinic-service:2:1'),admin),
        (pg_temp.fixture_uuid('doctor:2'),pg_temp.fixture_uuid('clinic-service:1:2'),admin),
        (pg_temp.fixture_uuid('doctor:3'),pg_temp.fixture_uuid('clinic-service:1:3'),admin);
    insert into public.doctor_clinic_assignments(doctor_id,clinic_service_id,assigned_by,status,assigned_at,ended_at)
    values(pg_temp.fixture_uuid('doctor:1'),pg_temp.fixture_uuid('clinic-service:3:1'),admin,'inactive',now()-interval '90 days',now()-interval '60 days');

    for i in 1..6 loop
        j := case when i = 6 then 1 else 1 + (i - 1) % 3 end;
        select * into profile from public.doctor_profiles where account_id = doctors[j];
        perform pg_temp.fixture_actor(doctors[j]);
        correction := public.submit_doctor_profile_correction(
            case when i = 1 then 'qualifications' else 'designation' end,
            case when i = 1 then '[{"title":"Updated fictional degree","institution":"Example Institute"}]'::jsonb
                else to_jsonb('Fixture designation ' || i) end,
            'Synthetic correction workflow scenario.',profile.version);
        if i = 1 then
            perform public.update_doctor_profile(profile.version,
                '{"biography":"Edited independently during qualification review.","languages":["Tamil","English"]}');
        end if;
        if i in (1,2,4) then
            perform pg_temp.fixture_actor(admin);
            perform public.review_doctor_profile_correction(correction,i <> 2,'Fictional reviewer response.');
        end if;
        if i = 3 then
            update public.doctor_profiles set designation = 'Fixture changed designation',version = version + 1
                where id = profile.id;
        end if;
    end loop;

    service := pg_temp.fixture_uuid('clinic-service:1:1');
    for i in 1..3 loop
        d := pg_temp.fixture_uuid('doctor:' || i);
        perform pg_temp.fixture_actor(doctors[i]);
        for week_day in 1..7 loop
            perform public.save_doctor_schedule(null,null,clinic,'weekly',week_day::smallint,null,time '09:00',time '13:00',
                (array[15,20,30])[i],'[{"start":"10:20","end":"10:30"},{"start":"11:40","end":"11:50"}]',
                true,true,array[service]);
        end loop;
    end loop;
    perform pg_temp.fixture_actor(doctors[1]);
    perform public.save_doctor_schedule(null,null,pg_temp.fixture_uuid('clinic:2'),'weekly',1::smallint,null,
        time '14:00',time '17:00',60,'[]',true,true,array[pg_temp.fixture_uuid('clinic-service:2:1')]);
    perform public.save_doctor_schedule(null,null,clinic,'exception',null,local_today+8,
        time '09:00',time '12:00',30,'[]',true,true,array[service]);
    perform public.save_doctor_schedule(null,null,clinic,'exception',null,local_today+9,null,null,30,'[]',false,true,'{}');
    perform public.set_doctor_leave(null,local_today+11,local_today+11,'Fictional single-day leave',false);
    perform public.set_doctor_leave(null,local_today+15,local_today+17,'Fictional multiple-day leave',false);
    d := public.set_doctor_leave(null,local_today+20,local_today+20,'Fictional cancelled leave',false);
    perform public.set_doctor_leave(d,null,null,null,true);

    -- Generate historical slots through the same candidate function; never invent timestamps.
    for i in 1..12 loop
        j := case when i >= 11 then i - 10 else 1 + (i - 1) % 3 end;
        d := pg_temp.fixture_uuid('doctor:' || j);
        p := pg_temp.fixture_uuid('patient:' || (1 + (i - 1) % 9));
        insert into public.appointment_slots(doctor_id,clinic_id,schedule_id,start_at,end_at,status)
        select d,c.clinic_id,c.schedule_id,c.start_at,c.end_at,'booked'
        from doctor_internal.slot_candidates(d,((local_today-15) + time '00:00') at time zone 'Asia/Colombo') c
        where c.clinic_id = clinic and c.end_at < now() and c.start_at > now()-interval '14 days'
            and not exists (select 1 from public.appointment_slots x where x.doctor_id = d and x.status <> 'expired'
                and tstzrange(x.start_at,x.end_at) && tstzrange(c.start_at,c.end_at))
        order by case when i = 1 and (c.start_at at time zone 'Asia/Colombo')::date = local_today then 0 else 1 end,
            c.start_at limit 1 returning * into strict s;
        perform pg_temp.fixture_actor(patients[1 + (i - 1) % 9]);
        insert into public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
            appointment_start,appointment_end,booking_reason,created_by,created_at,updated_at)
        values(pg_temp.fixture_uuid('appointment:' || i),p,d,clinic,service,s.id,s.start_at,s.end_at,
            'Synthetic historical booking',auth.uid(),s.start_at-interval '1 day',s.start_at-interval '1 day') returning * into a;
        perform doctor_internal.appointment_event(a,null,'appointment_created');
        perform pg_temp.fixture_actor(doctors[j]);
        baseline := public.change_doctor_appointment_status(a.id,a.version,'confirmed');
        if i <= 8 then
            consult_version := public.start_doctor_consultation(a.id,baseline);
            select updated_at into timestamp_version from public.consultation_versions where id = consult_version;
            timestamp_version := public.save_doctor_consultation_draft(consult_version,timestamp_version,
                'Synthetic symptom text','Synthetic diagnosis text','Private fictional draft note',
                'Fictional patient summary','Synthetic label; no medical advice.',local_today+30,
                case when i % 2 = 0 then '[{"medicine_name":"TEST PRODUCT - NOT FOR USE","dosage":"Fixture dosage","frequency":"Fixture frequency","duration":"Fixture duration","instructions":"Synthetic data only"}]'::jsonb else '[]'::jsonb end);
            perform public.publish_doctor_consultation_version(consult_version,timestamp_version);
            if i = 1 then
                select consultation_id into consult from public.consultation_versions where id = consult_version;
                consult_version := public.amend_doctor_consultation(consult,1,'Synthetic amendment for history testing');
                select updated_at into timestamp_version from public.consultation_versions where id = consult_version;
                perform public.publish_doctor_consultation_version(consult_version,timestamp_version);
            end if;
        elsif i = 9 then
            perform public.change_doctor_appointment_status(a.id,baseline,'no_show');
        elsif i = 10 then
            perform public.change_doctor_appointment_status(a.id,baseline,'cancelled','Fictional historical cancellation');
        else
            perform public.start_doctor_consultation(a.id,baseline);
        end if;
    end loop;

    for i in 13..27 loop
        j := 1 + (i - 11) % 3;
        fixture_patient := case when i in (13,22) then 2 else 1 + (i - 11) % 9 end;
        d := pg_temp.fixture_uuid('doctor:' || j);
        select * into strict s from public.appointment_slots x
        where x.doctor_id = d and x.clinic_id = clinic and x.start_at > now()+interval '40 minutes'
          and x.status = 'available' and doctor_internal.bookable_slot(x,service)
          and not exists (select 1 from public.appointments booked
            where booked.patient_id = pg_temp.fixture_uuid('patient:' || fixture_patient)
              and booked.status in ('pending','confirmed','in_progress')
              and tstzrange(booked.appointment_start,booked.appointment_end) && tstzrange(x.start_at,x.end_at))
        order by x.start_at,x.id limit 1;
        perform pg_temp.fixture_actor(patients[fixture_patient]);
        p := public.book_doctor_appointment(pg_temp.fixture_uuid('appointment:' || i),s.id,service,'Synthetic appointment');
        perform pg_temp.fixture_actor(doctors[j]);
        if i <= 20 then
            baseline := public.change_doctor_appointment_status(p,1,'confirmed');
            if i in (13,14,15,16,17) then
                select * into strict next_slot from public.appointment_slots x
                where x.doctor_id = d and x.clinic_id = clinic and x.start_at > s.end_at and x.status = 'available'
                    and doctor_internal.bookable_slot(x,service)
                    and not exists (select 1 from public.appointments booked
                        where booked.patient_id = pg_temp.fixture_uuid('patient:' || fixture_patient)
                          and booked.status in ('pending','confirmed','in_progress')
                          and tstzrange(booked.appointment_start,booked.appointment_end) && tstzrange(x.start_at,x.end_at))
                order by x.start_at,x.id limit 1;
                reschedule := public.request_doctor_appointment_reschedule(p,next_slot.id,baseline,'Synthetic reschedule request');
                if i in (13,14) then
                    perform pg_temp.fixture_actor(patients[fixture_patient]);
                    perform public.respond_to_doctor_appointment_reschedule(reschedule,i = 13);
                elsif i = 15 then
                    update public.appointment_reschedule_requests set created_at = now()-interval '2 hours',
                        expires_at = now()-interval '1 hour' where id = reschedule;
                    update public.appointment_slots set hold_expires_at = now()-interval '1 hour' where id = next_slot.id;
                    perform doctor_internal.expire_doctor_requests(d,p);
                elsif i = 16 then
                    perform public.change_doctor_appointment_status(p,baseline,'cancelled','Fictional cancellation with pending hold');
                end if;
            end if;
        end if;
    end loop;
    perform pg_temp.fixture_actor(doctors[1]);
    select * into strict s from public.appointment_slots where doctor_id = pg_temp.fixture_uuid('doctor:1') and status = 'available'
        and start_at > now() order by start_at limit 1;
    perform public.set_doctor_slot_block(s.id,s.version,'Fixture manual block');
    update public.notifications set is_read = true, read_at = now()
    where id in (select id from public.notifications where recipient_id = patients[1]
        and reference_type = 'appointment' and reference_id in
            (select pg_temp.fixture_uuid('appointment:' || n) from generate_series(1,27) n)
        order by created_at,id limit 2);
    insert into public.audit_logs(id,actor_id,action,entity_type,entity_id)
    values(pg_temp.fixture_uuid('completion-marker'),admin,'development_fixture_loaded','development_fixture',pg_temp.fixture_uuid('doctor:1'));
end
$$;

commit;
