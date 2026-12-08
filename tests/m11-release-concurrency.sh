# Run only inside the disposable clone container after committing the synthetic E/G fixture setup.
set -eu
run() { psql -U postgres -d m11f_release_upgrade -X -qAt -v ON_ERROR_STOP=1 "$@"; }
actor() {
    printf "SELECT set_config('request.jwt.claims',jsonb_build_object('sub',md5('m11-package-e:%s')::uuid,'role','authenticated','session_id',md5('m11-package-e:%s-session')::uuid)::text,true); SET LOCAL ROLE authenticated;\n" "$1" "$1"
}
checkin="SELECT public.reception_check_in_appointment(md5('m11-package-e:appointment')::uuid,1);"
publish="SELECT public.publish_doctor_consultation_version(id,updated_at) FROM public.consultation_versions WHERE consultation_id=(SELECT id FROM public.consultations WHERE appointment_id=md5('m11-package-e:appointment')::uuid);"
run_race() {
    op="$1"
    who="$2"
    sql="$3"
    expected="$4"
    second_actor="${5:-$who}"
    second_sql="${6:-$sql}"
    { printf 'BEGIN;\n'; actor "$who"; printf '%s\nSELECT pg_sleep(4); COMMIT;\n' "$sql"; } | PGAPPNAME=m11f_race_first run > "/tmp/m11f_${op}_first.log" 2>&1 &
    first=$!
    for n in 1 2 3 4 5 6 7 8 9 10; do
        if [ "$(run -c "select count(*) from pg_stat_activity where application_name='m11f_race_first' and wait_event='PgSleep';")" = 1 ]; then break; fi
        sleep 0.2
    done
    if [ "$expected" = 40001 ]; then
        second_sql="DO \$race\$ BEGIN $second_sql RAISE EXCEPTION 'Expected rejected concurrent request'; EXCEPTION WHEN serialization_failure THEN RAISE NOTICE 'Expected rejection (40001)'; END \$race\$;"
    fi
    { printf 'BEGIN;\n'; actor "$second_actor"; printf '%s\nCOMMIT;\n' "$second_sql"; } | PGAPPNAME=m11f_race_second run > "/tmp/m11f_${op}_second.log" 2>&1 &
    second=$!
    waiting=0
    for n in 1 2 3 4 5 6 7 8 9 10; do
        waiting="$(run -c "select count(*) from pg_stat_activity where application_name='m11f_race_second' and wait_event_type='Lock';")"
        [ "$waiting" = 1 ] && break
        sleep 0.2
    done
    first_status=0; wait "$first" || first_status=$?
    second_status=0; wait "$second" || second_status=$?
    if [ "$first_status" != 0 ] || [ "$second_status" != 0 ]; then
        cat "/tmp/m11f_${op}_first.log" "/tmp/m11f_${op}_second.log"
        exit 1
    fi
    [ "$waiting" = 1 ]
    if [ "$expected" = 40001 ]; then
        grep -q 'Expected rejection (40001)' "/tmp/m11f_${op}_second.log"
    else
        [ "$(grep -xc 2 "/tmp/m11f_${op}_first.log")" = 1 ]
        [ "$(grep -xc 2 "/tmp/m11f_${op}_second.log")" = 1 ]
    fi
    printf 'PASS %s: second independent transaction observed waiting on a PostgreSQL lock\n' "$op"
}
if [ "${1:-}" = mixed ]; then
    run <<'SQL'
INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT md5('m113g-race-slot')::uuid,doctor_id,clinic_id,schedule_id,starts,starts+interval '10 minutes','booked'
FROM public.appointment_slots
CROSS JOIN LATERAL (SELECT greatest(now()+interval '5 minutes',end_at) AS starts) next_slot
WHERE id=md5('m11-package-e:slot')::uuid;
INSERT INTO public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
    appointment_start,appointment_end,status,created_by)
SELECT md5('m113g-race-mixed')::uuid,md5('m11-package-e:patient-profile')::uuid,doctor_id,clinic_id,
    md5('m11-package-e:offering')::uuid,id,start_at,end_at,'pending',md5('m11-package-e:patient')::uuid
FROM public.appointment_slots WHERE id=md5('m113g-race-slot')::uuid;
UPDATE public.appointments SET status='confirmed',confirmed_at=now() WHERE id=md5('m113g-race-mixed')::uuid;
SQL
    check="public.reception_check_in_appointment(md5('m113g-race-mixed')::uuid"
    move="PERFORM public.reception_reschedule_appointment(md5('m113g-race-mixed')::uuid,1,md5('m11-package-e:slot')::uuid,'Synthetic concurrent move');"
    cancel="SELECT public.reception_cancel_appointment(md5('m113g-race-mixed')::uuid,2,'Synthetic concurrent cancellation');"
    run_race checkin_move reception "SELECT $check,1);" 40001 reception "$move"
    run_race cancel_checkin reception "$cancel" 40001 reception "PERFORM $check,2);"
    run <<'SQL'
DO $mixed$
DECLARE a public.appointments;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=md5('m113g-race-mixed')::uuid;
    IF a.status <> 'cancelled' OR a.version <> 3 OR a.occurrence_number <> 1
        OR (SELECT count(*) FROM public.appointment_history WHERE appointment_id=a.id AND action='appointment_checked_in') <> 1
        OR (SELECT count(*) FROM public.appointment_history WHERE appointment_id=a.id AND action='appointment_cancelled') <> 1
        OR EXISTS (SELECT 1 FROM public.appointment_history WHERE appointment_id=a.id AND action='appointment_rescheduled')
    THEN RAISE EXCEPTION 'Appointment history disagrees with concurrent winners'; END IF;
END
$mixed$;
SQL
    printf 'PASS check-in/reschedule and cancellation/check-in races kept one canonical history\n'
    exit 0
fi
if [ "${1:-}" = booking ]; then
    run <<'SQL'
INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT md5('m11f-concurrent-slot')::uuid,a.doctor_id,a.clinic_id,c.schedule_id,c.start_at,c.end_at,'available'
FROM public.appointments a
CROSS JOIN LATERAL doctor_internal.slot_candidates(a.doctor_id,now(),(a.appointment_start AT TIME ZONE 'Asia/Colombo')::date) c
WHERE a.patient_id=md5('m11-package-e:patient-profile')::uuid AND a.consultation_type_id=md5('m11-package-e:type-active')::uuid
    AND c.start_at > a.appointment_start AND NOT EXISTS (
        SELECT 1 FROM public.appointment_slots x WHERE x.doctor_id=a.doctor_id AND x.start_at=c.start_at)
ORDER BY c.start_at LIMIT 1;
SQL
    first_book="SELECT public.book_doctor_appointment_with_type(md5('m11f-book-first')::uuid,md5('m11f-concurrent-slot')::uuid,md5('m11-package-e:offering')::uuid,NULL,md5('m11-package-e:type-active')::uuid);"
    second_book="PERFORM public.book_doctor_appointment_with_type(md5('m11f-book-second')::uuid,md5('m11f-concurrent-slot')::uuid,md5('m11-package-e:offering')::uuid,NULL,md5('m11-package-e:type-active')::uuid);"
    run_race booking patient "$first_book" 40001 other-patient "$second_book"
    run <<'SQL'
DO $assert$
BEGIN
    IF (SELECT count(*) FROM public.appointments WHERE slot_id=md5('m11f-concurrent-slot')::uuid) <> 1
       OR NOT EXISTS (SELECT 1 FROM public.appointments WHERE id=md5('m11f-book-first')::uuid
         AND consultation_type_id=md5('m11-package-e:type-active')::uuid)
       OR EXISTS (SELECT 1 FROM public.appointments WHERE id=md5('m11f-book-second')::uuid)
    THEN RAISE EXCEPTION 'Expected exactly one typed booking'; END IF;
END
$assert$;
SQL
    printf 'PASS concurrent typed booking: one appointment, loser rejected with SQLSTATE 40001\n'
    exit 0
fi
run_race checkin reception "$checkin" 40001 reception \
    "PERFORM public.reception_check_in_appointment(md5('m11-package-e:appointment')::uuid,1);"
run <<'SQL'
DO $check$
DECLARE a public.appointments;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=md5('m11-package-e:appointment')::uuid;
    IF a.status <> 'confirmed' OR a.version <> 2 OR a.checked_in_at IS NULL
        OR a.checked_in_by <> md5('m11-package-e:reception')::uuid
        OR a.clinic_id <> md5('m11-package-e:clinic')::uuid
        OR (SELECT count(*) FROM public.appointment_history h WHERE h.appointment_id=a.id
            AND h.action='appointment_checked_in' AND h.changed_by=a.checked_in_by AND h.created_at >= a.checked_in_at) <> 1
    THEN RAISE EXCEPTION 'Concurrent check-in assertions failed'; END IF;
END
$check$;
SQL
{ printf 'BEGIN;\n'; actor doctor; cat <<'SQL'
SELECT public.start_doctor_consultation(md5('m11-package-e:appointment')::uuid,2);
SELECT public.save_doctor_consultation_draft(v.id,v.updated_at,'Synthetic symptoms','Synthetic diagnosis',
    'Synthetic private note','Synthetic summary',NULL,NULL,'[]')
FROM public.consultation_versions v JOIN public.consultations c ON c.id=v.consultation_id
WHERE c.appointment_id=md5('m11-package-e:appointment')::uuid;
COMMIT;
SQL
} | run > /tmp/m11f_race_setup.log
run_race publication doctor "$publish" 40001
run <<'SQL'
DO $check$
DECLARE a public.appointments; c public.consultations; v uuid;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=md5('m11-package-e:appointment')::uuid;
    SELECT * INTO STRICT c FROM public.consultations WHERE appointment_id=a.id;
    SELECT id INTO STRICT v FROM public.consultation_versions WHERE consultation_id=c.id AND version_number=1 AND status='published';
    IF a.status <> 'completed' OR c.status <> 'completed' OR a.version <> 4
        OR (SELECT count(*) FROM public.consultation_versions WHERE consultation_id=c.id) <> 1
        OR (SELECT count(*) FROM public.appointment_history WHERE appointment_id=a.id AND action='appointment_completed') <> 1
        OR (SELECT count(*) FROM public.notifications WHERE reference_id=c.id AND type='consultation_published') <> 1
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id=c.id AND reference_type='consultation'
            AND recipient_id=md5('m11-package-e:patient')::uuid AND event_key='consultation_version:'||v AND NOT is_read)
    THEN RAISE EXCEPTION 'Concurrent publication assertions failed'; END IF;
END
$check$;
SQL
printf 'PASS canonical appointment, actor, timestamp, history, completion, version and unread notice assertions\n'
exit 0
