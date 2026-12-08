// Run against the named isolated fixture only. The fixture must already contain E, F and G.
const { spawn } = require('node:child_process');
const { randomUUID } = require('node:crypto');
const { createInterface } = require('node:readline');
const { setTimeout: delay } = require('node:timers/promises');

const runId = randomUUID();
const actor = "md5('m11-package-e:reception')::uuid";
const sessions = [];

function connect() {
    const process = spawn('docker', [
        'exec', '-i', 'supabase_db_clinic-patient-012-iso', 'psql',
        '-U', 'postgres', '-d', 'm113g_race', '-XqAt', '-v', 'ON_ERROR_STOP=1',
    ]);
    sessions.push(process);
    const lines = createInterface({ input: process.stdout })[Symbol.asyncIterator]();
    process.stderr.pipe(global.process.stderr);
    return async (sql) => {
        const marker = randomUUID();
        process.stdin.write(sql + '\n\\echo ' + marker + '\n');
        const results = [];
        for (;;) {
            const line = await lines.next();
            if (line.done) throw new Error('Disposable psql session closed before completing SQL');
            if (line.value === marker) return results;
            results.push(line.value);
        }
    };
}

function id(index, type) {
    return `md5('${runId}:${index}:${type}')::uuid`;
}

const authenticate = `
BEGIN;
SET LOCAL statement_timeout = '20s';
SELECT set_config('request.jwt.claims', jsonb_build_object(
    'sub',${actor},'role','authenticated','session_id',md5('m11-package-e:reception-session')
)::text,true);
SET LOCAL ROLE authenticated;`;

async function fixture(admin, index) {
    await admin(`
BEGIN;
INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT ${id(index, 'old')}, s.doctor_id,s.clinic_id,s.schedule_id,t,t+interval '1 minute','booked'
FROM public.appointments a JOIN public.appointment_slots s ON s.id=a.slot_id
CROSS JOIN LATERAL (
    SELECT t FROM generate_series(now()+interval '3 minutes',now()+interval '28 minutes',interval '15 seconds') t
    WHERE NOT EXISTS (SELECT 1 FROM public.appointment_slots occupied WHERE occupied.doctor_id=s.doctor_id
        AND tstzrange(occupied.start_at,occupied.end_at,'[)') && tstzrange(t,t+interval '1 minute','[)'))
    ORDER BY t LIMIT 1
) clock
WHERE a.id=md5('m11-package-e:appointment')::uuid;
INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT ${id(index, 'new')},a.doctor_id,a.clinic_id,c.schedule_id,c.start_at,c.end_at,'available'
FROM public.appointments a
CROSS JOIN generate_series(0,14) AS d
CROSS JOIN LATERAL doctor_internal.slot_candidates(a.doctor_id,now(),(now() AT TIME ZONE 'Asia/Colombo')::date+d) c
WHERE a.id=md5('m11-package-e:appointment')::uuid AND c.clinic_id=a.clinic_id
  AND c.start_at>now()+interval '1 hour'
  AND NOT EXISTS (SELECT 1 FROM public.appointment_slots s WHERE s.doctor_id=a.doctor_id AND s.start_at=c.start_at)
ORDER BY c.start_at LIMIT 1;
INSERT INTO public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
    appointment_start,appointment_end,status,created_by)
SELECT ${id(index, 'appointment')},a.patient_id,s.doctor_id,s.clinic_id,a.clinic_service_id,
    s.id,s.start_at,s.end_at,'pending',a.created_by
FROM public.appointments a CROSS JOIN public.appointment_slots s
WHERE a.id=md5('m11-package-e:appointment')::uuid AND s.id=${id(index, 'old')};
UPDATE public.appointments SET status='confirmed',confirmed_at=now() WHERE id=${id(index, 'appointment')};
COMMIT;`);
}

async function race(admin, winner, loser, index, first, second) {
    const appointment = id(index, 'appointment');
    const operations = {
        checkin: `public.reception_check_in_appointment(${appointment},1)`,
        move: `public.reception_reschedule_appointment(${appointment},1,${id(index, 'new')},'Disposable race')`,
        cancel: `public.reception_cancel_appointment(${appointment},1,'Disposable race')`,
    };
    const [winnerPid] = await winner('SELECT pg_backend_pid();');
    const [loserPid] = await loser('SELECT pg_backend_pid();');
    await fixture(admin, index);
    await winner(`${authenticate} SELECT ${operations[first]};`);
    const losingWrite = loser(`${authenticate}
DO $race$ BEGIN
    PERFORM ${operations[second]};
    RAISE EXCEPTION 'Expected stale version rejection';
EXCEPTION WHEN serialization_failure THEN NULL;
END $race$;
COMMIT;`);
    try {
        const deadline = Date.now() + 10000;
        while (true) {
            const [blocked] = await admin(`SELECT ${winnerPid}=ANY(pg_blocking_pids(${loserPid}));`);
            if (blocked === 't') break;
            if (Date.now() > deadline) throw new Error('No lock dependency observed');
            await delay(50);
        }
        await winner('COMMIT;');
    } catch (error) {
        await winner('ROLLBACK;');
        await losingWrite.catch(() => {});
        throw error;
    }
    await losingWrite;

    const expectedStatus = first === 'cancel' ? 'cancelled' : 'confirmed';
    const expectedOccurrence = first === 'move' ? 2 : 1;
    const historyAction = {
        checkin: 'appointment_checked_in', move: 'appointment_rescheduled', cancel: 'appointment_cancelled',
    }[first];
    await admin(`
DO $verify$
DECLARE a public.appointments;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=${appointment};
    IF a.status <> '${expectedStatus}' OR a.version <> 2 OR a.occurrence_number <> ${expectedOccurrence}
       OR a.slot_id <> ${id(index, first === 'move' ? 'new' : 'old')}
       OR (SELECT count(*) FROM public.appointment_history
           WHERE appointment_id=a.id AND action IN ('appointment_checked_in','appointment_rescheduled','appointment_cancelled')) <> 1
       OR NOT EXISTS (SELECT 1 FROM public.appointment_history WHERE appointment_id=a.id AND
           action='${historyAction}' AND changed_by=${actor})
       OR NOT (${first === 'checkin' ? `a.checked_in_at IS NOT NULL AND a.checked_in_by IS NOT DISTINCT FROM ${actor}
           AND a.checked_in_occurrence IS NOT DISTINCT FROM a.occurrence_number
           AND EXISTS (SELECT 1 FROM public.appointment_history WHERE appointment_id=a.id
               AND action='appointment_checked_in' AND created_at=a.checked_in_at
               AND new_values->>'clinic_id'=a.clinic_id::text)` : 'a.checked_in_at IS NULL AND a.checked_in_occurrence IS NULL'})
    THEN RAISE EXCEPTION 'Unexpected final appointment or history state';
    END IF;
END $verify$;`);
    console.log(`PASS ${first} before ${second}: PostgreSQL lock observed, stale loser rejected, winner history verified`);
}

async function main() {
    const admin = connect();
    const winner = connect();
    const loser = connect();
    const [db, fixtureActor, body] = await admin(`SELECT current_database();
SELECT count(*) FROM auth.users WHERE id=${actor};
SELECT md5(prosrc) FROM pg_proc WHERE oid=to_regprocedure('public.reception_check_in_appointment(uuid,integer)');`);
    if (db !== 'm113g_race' || fixtureActor !== '1' || body !== '75285d7f492e231abd2f7ba19900db02') {
        throw new Error('Expected isolated synthetic Auth fixture with the exact approved check-in function');
    }
    await admin(`
BEGIN;
UPDATE public.user_accounts SET must_change_password=false
WHERE id=md5('m11-package-e:doctor')::uuid AND role='doctor';
UPDATE public.doctor_profiles SET is_public=true WHERE account_id=md5('m11-package-e:doctor')::uuid;
COMMIT;`);

    for (const [index, [first, second]] of [
        ['checkin', 'move'], ['move', 'checkin'], ['checkin', 'cancel'], ['cancel', 'checkin'], ['checkin', 'checkin'],
    ].entries()) {
        await race(admin, winner, loser, index, first, second);
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
}).finally(() => {
    for (const session of sessions) session.stdin.end();
});
