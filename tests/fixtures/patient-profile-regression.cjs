'use strict';
const http = require('node:http');
const { spawn } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const source = path.resolve(__dirname, '../..');
const runtime = fs.mkdtempSync(path.join(os.tmpdir(), 'patient-profile-mock-'));
const root = path.join(runtime, 'source');
for (const folder of ['app', 'public']) {
    fs.cpSync(path.join(source, folder), path.join(root, folder), {
        recursive: true,
        filter: file => !/^\.env(?:\.|$)/.test(path.basename(file)),
    });
}
fs.mkdirSync(path.join(root, 'tests', 'fixtures'), { recursive: true });
fs.copyFileSync(path.join(__dirname, 'patient-profile-router.php'),
    path.join(root, 'tests', 'fixtures', 'patient-profile-router.php'));
const syntheticEmail = 'patient@example.test';
const syntheticPassword = crypto.randomBytes(24).toString('hex');
const secondEmail = 'other-patient@example.test';
const secondId = '01000000-0000-0000-0000-000000000002';
const accountId = '01000000-0000-0000-0000-000000000001';
const identity = Object.freeze({
    id: '02000000-0000-0000-0000-000000000001',
    account_id: accountId, patient_code: 'SAMPLE-PAT-001', full_name: 'Alex Example', nic_number: 'SAMPLE-ONLY',
});
const defaultFields = Object.freeze({
    date_of_birth: '1994-04-18', gender: 'Other', contact_number: '+94710000000', address: '10 Example Lane',
});
const token = 'eyJhbGciOiJIUzI1NiJ9.' + Buffer.from(JSON.stringify({ role: 'authenticated' })).toString('base64url') + '.local';
let fields = { ...defaultFields };
let mode = '';
let writes = 0;
let notificationReads = 0;
let notificationRead = false;
let bulkCalls = 0;
const appointmentActions = [];
const reg13Only = process.argv.includes('--reg-13');
const finalReview = reg13Only || process.argv.includes('--final-review');
const doctorCode = 'DOC901';
const clinicService = '06000000-0000-0000-0000-000000000001';
const bookingSlot = '07000000-0000-0000-0000-000000000001';
const consultation = '08000000-0000-0000-0000-000000000001';
const unpublishedConsultation = '08000000-0000-0000-0000-000000000002';
const foreignConsultation = '08000000-0000-0000-0000-000000000003';
const bookingCalls = [];
let summaryCalls = 0;
let doctorCalls = 0;
let bookingFailure = false;
let submittedSupport = null;
const supportId = '09000000-0000-0000-0000-000000000001';
const doctor = {
    doctor_code: doctorCode, full_name: 'Dr. Fixture <Clinic>', designation: 'Consultant',
    specialisations: ['Cardiology'], assignments: [{ clinic: 'Synthetic Clinic', service: 'Fixture Service' }],
};
const appointmentId = '04000000-0000-0000-0000-000000000001';
const rescheduleId = '05000000-0000-0000-0000-000000000001';
const fixtureTime = Date.now();
const dateIn = days => new Date(fixtureTime + days * 86400000).toISOString();
const notificationId = '03000000-0000-0000-0000-000000000001';
let server;
const children = [];

function json(response, data, status = 200, headers = {}) {
    response.writeHead(status, { 'Content-Type': 'application/json', ...headers });
    response.end(JSON.stringify(data));
}
async function readJson(request) {
    let body = '';
    for await (const chunk of request) {
        body += chunk;
        if (body.length > 20000) throw Error('Mock request exceeds fixture limit');
    }
    return JSON.parse(body);
}
async function api(request, response) {
    const url = new URL(request.url, 'http://127.0.0.1');
    if (request.headers.apikey !== 'sb_publishable_profile_mock') return json(response, {}, 401);
    if (url.pathname === '/auth/v1/token' && request.method === 'POST') {
        const creds = await readJson(request);
        return [syntheticEmail, secondEmail].includes(creds.email) && creds.password === syntheticPassword
            ? json(response, { access_token: creds.email === secondEmail ? token + '-other' : token, refresh_token: 'local-refresh', expires_in: 3600 })
            : json(response, {}, 401);
    }
    const other = request.headers.authorization === 'Bearer ' + token + '-other';
    if (!other && request.headers.authorization !== 'Bearer ' + token) return json(response, {}, 401);
    const currentId = other ? secondId : accountId;
    switch (url.pathname) {
        case '/auth/v1/user':
            return json(response, { id: currentId, email: other ? secondEmail : syntheticEmail });
        case '/auth/v1/logout':
            response.writeHead(204);
            return response.end();
        case '/rest/v1/user_accounts':
            return json(response, [{ id: currentId, role: 'patient', status: 'active', must_change_password: false }]);
        case '/rest/v1/rpc/get_authenticated_account_access':
            return json(response, [{ id: currentId, role: 'patient', status: 'active', must_change_password: false, has_access: true }]);
        case '/rest/v1/rpc/has_application_access':
            return json(response, true);
        case '/rest/v1/notifications':
            return json(response, [{
                id: notificationId, recipient_id: accountId, is_read: notificationRead,
                type: 'appointment_reminder', title: 'Mock notification', message: 'Fixture only', created_at: '2026-01-01T00:00:00Z',
            }], 200, { 'Content-Range': notificationRead ? '*/0' : '0-0/1' });
        case '/rest/v1/rpc/mark_doctor_module_notification_read':
            if ((await readJson(request)).notification !== notificationId) return json(response, {}, 400);
            notificationReads++;
            notificationRead = true;
            return json(response, null);
        case '/rest/v1/rpc/mark_patient_notifications_read':
            bulkCalls++;
            return json(response, 1);
        case '/rest/v1/support_submissions':
            return json(response, submittedSupport && !other ? [submittedSupport] : [], 200,
                { 'Content-Range': submittedSupport && !other ? '0-0/1' : '*/0' });
        case '/rest/v1/rpc/count_patient_support_requests':
            return json(response, submittedSupport && !other ? 1 : 0);
        case '/rest/v1/rpc/get_patient_support_requests':
            return json(response, submittedSupport && !other ? [submittedSupport] : []);
        case '/rest/v1/rpc/submit_support_request': {
            const fields = await readJson(request);
            if (other || fields.p_type !== 'system' || fields.p_category !== 'inquiry') return json(response, {}, 400);
            submittedSupport = {
                id: supportId, reference: 'SUP901', type: 'system', request_type: 'inquiry',
                subject: fields.p_subject, description: fields.p_message, status: 'open', clinic_id: null,
                appointment_id: null, created_at: dateIn(0), updated_at: dateIn(0),
            };
            return json(response, { id: supportId, reference: 'SUP901', duplicate: false });
        }
        case '/rest/v1/rpc/create_patient_support_request': {
            const fields = await readJson(request);
            if (other || fields.p_request_type !== 'inquiry') return json(response, {}, 400);
            submittedSupport = {
                id: supportId, reference: 'SUP901', request_type: 'inquiry', subject: fields.p_subject,
                description: fields.p_description, status: 'submitted', created_at: dateIn(0), updated_at: dateIn(0),
            };
            return json(response, { id: supportId, reference: 'SUP901' });
        }
        case '/rest/v1/support_messages':
        case '/rest/v1/rpc/list_patient_support_status_history':
            return json(response, []);
        case '/rest/v1/rpc/get_patient_appointments_bundle':
            if (!finalReview) return json(response, { code: 'PGRST202' }, 404);
            return json(response, {
                profile: { ...identity, account_id: currentId }, unread_count: notificationRead ? 0 : 1,
                appointments: other ? [] : [{
                    id: appointmentId, patient_id: identity.id, appointment_code: 'APT001',
                    doctor_name: 'Dr. Fixture <Clinic>', clinic_name: 'Synthetic Clinic',
                    service_name: 'Fixture Service', appointment_start: dateIn(2),
                    appointment_end: dateIn(2.025), status: 'confirmed',
                }],
                has_more_appointments: false,
            });
        case '/rest/v1/rpc/list_scheduling_patient_appointments':
            return json(response, url.searchParams.has('appointment_code') ? [{
                reschedule_id: rescheduleId, proposed_start: dateIn(4), expires_at: dateIn(1),
            }] : []);
        case '/rest/v1/appointments':
            return json(response, (url.searchParams.get('appointment_code') === 'eq.APT001' || url.searchParams.get('id') === 'eq.' + appointmentId) ? [{
                id: appointmentId, patient_id: identity.id, appointment_code: 'APT001',
                appointment_start: dateIn(2), appointment_end: dateIn(2.025),
                created_at: dateIn(-1), status: 'confirmed', version: 1, booking_reason: 'Fixture',
            }] : []);
        case '/rest/v1/rpc/resolve_patient_appointment_doctor_codes':
            return json(response, finalReview ? [{ appointment_id: appointmentId, doctor_code: doctorCode }] : []);
        case '/rest/v1/rpc/cancel_patient_appointment': {
            const input = await readJson(request);
            if (input.appointment !== appointmentId || input.expected_version !== 1 || input.reason !== 'Fixture cancellation') {
                return json(response, {}, 400);
            }
            appointmentActions.push('cancel');
            return json(response, null);
        }
        case '/rest/v1/rpc/respond_to_doctor_appointment_reschedule': {
            const input = await readJson(request);
            if (input.request !== rescheduleId || typeof input.accept !== 'boolean') return json(response, {}, 400);
            appointmentActions.push(input.accept ? 'accept' : 'decline');
            return json(response, input.accept ? 'accepted' : 'rejected');
        }
        case '/rest/v1/rpc/list_patient_consultations': {
            const filter = url.searchParams.get('consultation_id');
            const offset = Number(url.searchParams.get('offset') ?? '0');
            const owned = finalReview && !other && (filter === null || filter === 'eq.' + consultation);
            const rows = owned && offset === 0
                ? [{ consultation_id: consultation, consultation_code: 'CON901', appointment_id: appointmentId,
                    completed_at: dateIn(-3), published_at: dateIn(-2) }]
                : [];
            return json(response, rows, 200, { 'Content-Range': owned ? '0-0/1' : '*/0' });
        }
        case '/rest/v1/rpc/get_patient_consultation_summary': {
            const input = await readJson(request);
            summaryCalls++;
            if (other || input.consultation !== consultation) return json(response, null);
            return json(response, {
                consultation_code: 'CON901', version: 3, published_at: dateIn(-2),
                patient_summary: 'Synthetic summary <clinical>', medical_advice: 'Fixture advice',
                follow_up_date: '2099-12-31',
                prescriptions: [{ medicine_name: 'Fixture medicine', dosage: 'Fixture dose',
                    frequency: 'Fixture frequency', duration: 'Fixture duration', instructions: 'Fixture instructions' }],
            });
        }
        case '/rest/v1/rpc/list_public_doctors':
            doctorCalls++;
            return json(response, finalReview ? [doctor] : []);
        case '/rest/v1/rpc/list_patient_services_and_availability':
            return json(response, { services: [], clinics: [], offerings: [] });
        case '/rest/v1/rpc/list_eligible_clinic_services':
            return json(response, [
                { clinic_service_id: clinicService, clinic_name: 'Synthetic Clinic', service_name: 'Fixture Service' },
                { clinic_service_id: '06000000-0000-0000-0000-000000000002',
                    clinic_name: 'Unassigned Clinic', service_name: 'Unassigned Fixture Service' },
                { clinic_service_id: '06000000-0000-0000-0000-000000000003',
                    clinic_name: 'Synthetic Clinic', service_name: 'Unassigned Fixture Service' },
            ]);
        case '/rest/v1/rpc/list_doctor_booking_slots':
            return json(response, [{ slot_id: bookingSlot, doctor_code: doctorCode, start_at: dateIn(2), end_at: dateIn(2.025) }]);
        case '/rest/v1/rpc/book_doctor_appointment':
            bookingCalls.push(await readJson(request));
            return bookingFailure
                ? json(response, { code: 'XX000', message: 'private backend fixture marker' }, 500)
                : json(response, appointmentId);
        case '/rest/v1/patient_profiles':
            return json(response, mode === 'unlinked_view' ? [] : [{ ...identity, account_id: currentId, ...fields }]);
        case '/rest/v1/rpc/update_patient_profile': {
            if (request.method !== 'POST') return json(response, {}, 405);
            const { p_patch: patch, p_expected: expected } = await readJson(request);
            writes++;
            const object = value => value && typeof value === 'object' && !Array.isArray(value);
            if (!object(patch) || !object(expected) || Object.keys(expected).length !== 4
                || Object.keys(fields).some(key => !Object.hasOwn(expected, key))
                || Object.keys(patch).some(key => !Object.hasOwn(fields, key))) {
                return json(response, { code: '22023' }, 400);
            }
            if (mode === 'unauthorized') return json(response, { code: '42501' }, 403);
            if (mode === 'backend_unavailable') return json(response, { code: 'PGRST202' }, 404);
            if (mode === 'malformed') return json(response, { status: 42 });
            if (mode === 'profile_unavailable') return json(response, { status: mode });
            if (Object.keys(fields).some(key => fields[key] !== expected[key])) {
                return json(response, { status: 'stale' });
            }
            const changed = Object.entries(patch).some(([key, value]) => fields[key] !== value);
            fields = { ...fields, ...patch };
            if (mode === 'uncertain') return response.destroy();
            return json(response, { status: changed ? 'updated' : 'unchanged' });
        }
        default:
            if (url.pathname.startsWith('/rest/v1/rpc/get_patient_') && url.pathname.endsWith('_bundle')) {
                return json(response, { code: 'PGRST202', message: 'Mock fixture does not supply this bundle RPC.' }, 404);
            }
            return json(response, { message: 'Mock fixture does not supply this route.' }, 404);
    }
}
function openMock() {
    server = http.createServer((request, response) => api(request, response).catch(() => json(response, {}, 400)));
    return new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', () => resolve('http://127.0.0.1:' + server.address().port));
    });
}
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
async function startPhp(port, origin, flag, configuredOrigin = origin) {
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(origin) || fs.existsSync(path.join(root, '.env'))) {
        throw Error('Unsafe prototype configuration');
    }
    const sessionDir = path.join(runtime, 'sessions-' + port);
    fs.mkdirSync(sessionDir);
    const cleanEnv = {};
    for (const key of ['SystemRoot', 'WINDIR', 'PATH', 'TEMP', 'TMP']) {
        if (process.env[key] !== undefined) cleanEnv[key] = process.env[key];
    }
    const child = spawn(process.env.PATIENT_TEST_PHP || 'php', [
        '-d', 'session.save_path=' + sessionDir, '-d', 'display_errors=0', '-S', '127.0.0.1:' + port,
        '-t', path.join(root, 'public'), path.join(root, 'tests', 'fixtures', 'patient-profile-router.php'),
    ], {
        cwd: root, windowsHide: true, stdio: 'ignore',
        env: { ...cleanEnv, SUPABASE_URL: configuredOrigin, SUPABASE_PUBLISHABLE_KEY: 'sb_publishable_profile_mock',
            CLINIC_LOGIN_LIMIT_DIR: path.join(runtime, 'login-' + port), CLINIC_PATIENT_PROFILE_MOCK_ORIGIN: origin,
            ...(flag !== '' ? { CLINIC_PATIENT_PROFILE_EDIT_ENABLED: flag } : {}),
            CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED: finalReview && flag === '1' ? '1' : '0',
            CLINIC_PATIENT_UI_PREVIEW: '1' },
    });
    children.push(child);
    for (let attempt = 0; attempt < 30; attempt++) {
        if (child.exitCode !== null) throw Error('PHP could not bind to loopback port ' + port);
        try {
            const response = await fetch('http://127.0.0.1:' + port + '/auth/login.php', {signal: AbortSignal.timeout(800)});
            if (child.exitCode === null) return response.status;
        } catch {}
        await delay(100);
    }
    throw Error('PHP server was unavailable on port ' + port);
}
function browser(port) {
    let cookie = '';
    return async (url, form) => {
        const response = await fetch('http://127.0.0.1:' + port + url, {
            method: form === undefined ? 'GET' : 'POST', redirect: 'manual',
            headers: cookie ? { Cookie: cookie } : {}, body: form === undefined ? undefined : new URLSearchParams(form),
            signal: AbortSignal.timeout(10000),
        });
        for (const value of response.headers.getSetCookie()) {
            if (value.startsWith('clinic_session=')) cookie = value.split(';')[0];
        }
        return { status: response.status, location: response.headers.get('location'), cache: response.headers.get('cache-control'), html: await response.text() };
    };
}
const field = (html, name) => html.match(new RegExp('name="' + name + '"\\s+value="([^"]+)"'))?.[1];
const assert = (condition, message = 'assertion failed') => { if (!condition) throw Error(message); };
const profile = '/patient/profile.php';
async function login(port, email = syntheticEmail) {
    const request = browser(port);
    const page = await request('/auth/login.php');
    const result = await request('/auth/login.php', {
        csrf: field(page.html, 'csrf'), email, password: syntheticPassword,
    });
    assert(result.status === 303 && result.location === '/patient/index.php', 'mock sign-in ' + result.status);
    return request;
}
async function edit(request) {
    const page = await request(profile + '?edit=1');
    const csrf = field(page.html, 'csrf'), edit_token = field(page.html, 'edit_token');
    assert(page.status === 200 && csrf && edit_token && page.cache?.includes('no-store'), 'edit form unavailable');
    return { csrf, edit_token };
}
async function runTests(origin) {
    assert(await startPhp(18162, origin, '1') === 200, 'mock PHP unavailable');
    assert(await startPhp(18163, origin, '0') === 200, 'flag-off PHP unavailable');
    assert(await startPhp(18164, origin, '1', 'https://example.invalid') === 503,
        'router must reject non-mock config before auth');
    console.log('Isolation probe passed: mismatched URL rejected before application dispatch');
    const request = await login(18162);
    const off = await login(18163);
    const counts = [];
    async function test(id, fn) {
        fields = { ...defaultFields };
        mode = '';
        writes = 0;
        try { await fn(); counts.push(true); console.log(id + ' Passed'); }
        catch (error) { counts.push(false); console.log(id + ' Failed: ' + error.message); }
    }
    async function submit(patch) {
        return request(profile, { ...await edit(request), ...patch });
    }
    async function feedback(result, message) {
        assert(result.status === 303 && result.location === profile, 'expected 303');
        const view = await request(profile);
        assert(view.html.includes(message), 'feedback absent: ' + message);
        return view;
    }
    async function invalid(patch, fieldName) {
        const response = await submit(patch);
        assert(response.status === 422 && response.html.includes('profile-' + fieldName + '-error') && writes === 0);
        return response;
    }
    await test('PROF-01', async () => {
        const result = await submit({ date_of_birth: '1990-02-28', gender: 'Female', contact_number: '0771234567', address: ' New Road ' });
        assert(result.status === 303 && fields.date_of_birth === '1990-02-28' && fields.gender === 'Female'
            && fields.contact_number === '0771234567' && fields.address === 'New Road' && writes === 1);
    });
    await test('PROF-02', async () => { await feedback(await submit({ gender: 'Other' }), 'No profile changes'); assert(fields.gender === 'Other' && writes === 1); });
    await test('PROF-03', async () => { await submit({ address: 'Changed' }); assert(fields.address === 'Changed' && fields.contact_number === defaultFields.contact_number); });
    await test('PROF-04', async () => { await submit({ address: '', contact_number: ' ' }); assert(fields.address === null && fields.contact_number === null && fields.gender === 'Other'); });
    await test('PROF-05', async () => {
        for (const key of ['unknown', 'full_name', 'nic_number', 'patient_code', 'id', 'account_id', 'email', 'password', 'role', 'status', 'diagnosis', 'target_patient_id']) {
            const result = await submit({ [key]: 'unexpected', address: 'No' });
            assert(result.status === 422 && result.html.includes('unsupported field') && fields.address === defaultFields.address);
        }
        assert(writes === 0);
    });
    await test('PROF-06', async () => { await invalid({ date_of_birth: '2024-02-30' }, 'date_of_birth'); });
    await test('PROF-07', async () => { assert((await invalid({ date_of_birth: '2999-01-01' }, 'date_of_birth')).html.includes('cannot be in the future')); });
    await test('PROF-08', async () => { await invalid({ gender: 'invalid' }, 'gender'); });
    await test('PROF-09', async () => { await invalid({ contact_number: '+94 77123' }, 'contact_number'); });
    await test('PROF-10', async () => { await invalid({ address: 'x'.repeat(501) }, 'address'); });
    await test('PROF-11', async () => {
        const text = 'අ'.repeat(500);
        assert((await submit({ address: text })).status === 303 && fields.address === text);
    });
    await test('PROF-12', async () => {
        const second = await login(18162);
        const firstForm = await edit(request);
        await second(profile, { ...await edit(second), address: 'Concurrent mock save' });
        await feedback(await request(profile, { ...firstForm, address: 'Stale update' }), 'changed while you were editing');
        assert(fields.address === 'Concurrent mock save');
    });
    await test('PROF-13', async () => {
        mode = 'unlinked_view';
        const page = await request(profile + '?edit=1');
        assert(page.html.includes('No linked patient profile') && !field(page.html, 'edit_token'));
        mode = 'profile_unavailable';
        await feedback(await submit({ address: 'No' }), 'linked profile is unavailable');
        assert(fields.address === defaultFields.address);
    });
    await test('PROF-14', async () => {
        mode = 'unauthorized';
        await feedback(await submit({ address: 'No' }), 'not authorized');
        const guest = browser(18162);
        assert((await guest(profile + '?edit=1')).location === '/auth/login.php?patient=1' && fields.address === defaultFields.address);
    });
    await test('PROF-15', async () => { assert((await submit({ csrf: 'invalid', address: 'No' })).status === 403 && writes === 0); });
    await test('PROF-16', async () => {
        const page = await off(profile + '?edit=1');
        assert(!field(page.html, 'edit_token') && page.html.includes('Self-service profile changes are unavailable'));
        assert((await off(profile, { address: 'No' })).status === 403 && writes === 0);
    });
    await test('PROF-17', async () => {
        const page = await request(profile + '?ui_preview=edit&edit=1');
        assert(!page.html.includes('Development preview') && field(page.html, 'edit_token') && writes === 0);
        assert((await request(profile + '?ui_preview=edit', { address: 'No' })).status === 400);
        assert((await request(profile, { ui_preview: 'edit', address: 'No' })).status === 400 && writes === 0);
    });
    await test('PROF-18', async () => {
        const form = await edit(request);
        const view = await request(profile);
        assert(view.html.includes('10 Example Lane') && !field(view.html, 'edit_token') && writes === 0);
        await feedback(await request(profile, { ...form, address: 'Canceled' }), 'already submitted or has expired');
        assert(writes === 0);
    });
    await test('PROF-19', async () => {
        const view = await feedback(await submit({ address: 'New display value' }), 'Profile saved.');
        assert(view.html.includes('New display value') && !field(view.html, 'edit_token'));
    });
    await test('PROF-20', async () => {
        const view = await invalid({ contact_number: 'bad number', address: '<retain this>' }, 'contact_number');
        assert(view.html.includes('bad number') && view.html.includes('&lt;retain this&gt;')
            && !view.html.includes('<retain this>') && field(view.html, 'edit_token'));
        await invalid({ 'address[]': 'array input' }, 'address');
    });
    await test('PROF-21', async () => {
        const form = { ...await edit(request), address: 'Exactly one write' };
        await feedback(await request(profile, form), 'Profile saved.');
        await feedback(await request(profile, form), 'already submitted or has expired');
        assert(writes === 1);
    });
    await test('PROF-22', async () => {
        mode = 'backend_unavailable';
        await feedback(await submit({ address: 'No' }), 'No change was saved');
        assert(fields.address === defaultFields.address && writes === 1);
    });
    await test('PROF-23', async () => { mode = 'malformed'; await feedback(await submit({ address: 'No' }), 'unexpected response'); assert(writes === 1); });
    await test('PROF-24', async () => {
        mode = 'uncertain';
        const result = await feedback(await submit({ address: 'Committed before response loss' }), 'result could not be confirmed');
        assert(writes === 1 && result.html.includes('Committed before response loss'));
    });
    await test('PROF-25', async () => {
        const result = await feedback(await submit({ gender: 'Male', address: 'New' }), 'Profile saved.');
        assert(result.html.includes('Alex Example') && result.html.includes('SAMPLE-PAT-001')
            && result.html.includes(syntheticEmail) && identity.account_id === accountId);
    });
    await test('PROF-26', async () => {
        const donor = await edit(request);
        const other = await login(18162, secondEmail);
        const otherForm = await edit(other);
        const response = await other(profile, { ...otherForm, edit_token: donor.edit_token, address: 'Rejected' });
        assert(response.status === 303 && writes === 0);
    });
    console.log('Mock-backed HTTP suite: ' + counts.filter(Boolean).length + '/' + counts.length);
    if (counts.length !== 26 || !counts.every(Boolean)) process.exitCode = 1;
    const routes = [
        ['Dashboard', 'index.php', 'Dashboard'],
        ['Find Doctors', 'doctors.php', 'Find Doctors'],
        ['Doctor Profile missing code', 'doctor-profile.php', 'Doctor', 404],
        ['Appointment Booking missing doctor', 'book-appointment.php', 'Book Appointment', 404],
        ['Appointment History', 'appointments.php', 'Appointments'],
        ['Appointment Details requires a reference with a legacy preview URL', 'appointment-details.php?ui_preview=pending', 'Appointment reference required', 400],
        ['Consultation History', 'consultations.php', 'Consultation'],
        ['Consultation Details missing ID', 'consultation-details.php', 'Consultation', 400],
        ['My Profile', 'profile.php', 'Alex Example'],
    ];
    let smokePassed = 0;
    async function smoke(name, run) {
        try {
            await run();
            smokePassed++;
            console.log(name + ' Passed');
        } catch (error) {
            process.exitCode = 1;
            console.log(name + ' Failed: ' + error.message);
        }
    }
    for (const [name, route, marker, status = 200] of routes) {
        await smoke(name, async () => {
            const page = await off('/patient/' + route);
            assert(page.status === status && page.html.includes(marker), 'unexpected HTTP ' + page.status);
        });
    }
    await smoke('Cancellation preview POST blocked', async () => {
        const url = '/patient/appointment-details.php?reference=APT001&ui_preview=pending';
        assert((await off(url, { action: 'cancel_appointment' })).status === 400);
    });
    await smoke('Reschedule preview POSTs blocked', async () => {
        const url = '/patient/appointment-details.php?reference=APT001&ui_preview=pending';
        for (const action of ['accept_reschedule', 'decline_reschedule']) {
            assert((await off(url, { action })).status === 400);
        }
    });
    const details = '/patient/appointment-details.php?reference=APT001';
    await smoke('Appointment cancellation dispatch', async () => {
        const page = await off(details);
        const token = field(page.html, 'cancellation_token');
        assert(page.status === 200 && token, 'cancellation form unavailable');
        const result = await off(details, {
            csrf: field(page.html, 'csrf'), action: 'cancel_appointment', cancellation_token: token, reason: 'Fixture cancellation',
        });
        assert(result.status === 303 && appointmentActions.includes('cancel'));
    });
    await smoke('Reschedule accept and decline dispatch', async () => {
        for (const decision of ['accept', 'decline']) {
            const page = await off(details);
            const token = field(page.html, 'reschedule_token');
            assert(page.status === 200 && token, 'reschedule form unavailable');
            const result = await off(details, {
                csrf: field(page.html, 'csrf'), action: decision + '_reschedule', reschedule_token: token,
            });
            assert(result.status === 303 && appointmentActions.includes(decision));
        }
    });
    const inbox = '/patient/notifications.php';
    await smoke('Bulk flag-off UI and POST', async () => {
        const page = await off(inbox);
        assert(page.status === 200 && page.html.includes('Mock notification') && !field(page.html, 'bulk_token'));
        const post = await off(inbox, { csrf: field(page.html, 'csrf'), action: 'mark_all_read' });
        assert(post.status === 303 && bulkCalls === 0 && !notificationRead);
    });
    await smoke('Individual notification marking', async () => {
        const page = await off(inbox);
        const post = await off(inbox, { csrf: field(page.html, 'csrf'), action: 'mark_read', notification_id: notificationId });
        assert(post.status === 303 && notificationReads === 1 && notificationRead);
    });
    await smoke('Sidebar, topbar and logout', async () => {
        const page = await off(profile);
        assert(page.html.includes('dashboard-sidebar') && page.html.includes('dashboard-topbar'));
        const logout = await off('/auth/logout.php', { csrf: field(page.html, 'csrf') });
        assert(logout.location === '/auth/login.php?patient=1' && (await off(profile)).location === '/auth/login.php?patient=1');
    });
    console.log('Existing Patient HTTP smoke: ' + smokePassed + '/' + (routes.length + 7));
}


async function runFinalReview(origin) {
    assert(await startPhp(18162, origin, '1') === 200);
    assert(await startPhp(18163, origin, '') === 200);
    const request = await login(18163);
    const enabled = await login(18162);
    const other = await login(18163, secondEmail);
    const booking = '/patient/book-appointment.php?code=' + doctorCode;
    const doctorUrl = '/patient/doctor-profile.php?code=' + doctorCode;
    const consultationUrl = '/patient/consultation-details.php?id=';
    const inbox = '/patient/notifications.php';
    const results = [];
    const check = async (id, fn) => {
        try {
            await fn();
            results.push('Pass');
            console.log(id + ' ' + results.at(-1));
        } catch (error) {
            results.push('Fail');
            console.log(id + ' Fail: ' + error.message);
            process.exitCode = 1;
        }
    };

    async function checkReg13() {
        const assertions = [
            ['REG-13A', async () => {
                const page = await request(doctorUrl);
                assert(page.status === 200 && page.html.includes('Assigned Clinics')
                    && page.html.includes('Synthetic Clinic') && !page.html.includes('Unassigned Clinic'));
            }],
            ['REG-13B', async () => {
                const page = await request(booking + '&clinic_service=' + clinicService);
                assert(page.status === 200 && page.html.includes('Dr. Fixture')
                    && page.html.includes('name="clinic_service"')
                    && page.html.includes('value="' + clinicService + '"')
                    && page.html.includes('Synthetic Clinic') && page.html.includes('Fixture Service')
                    && !page.html.includes('Unassigned Fixture Service'));
            }],
        ];
        let passed = true;
        for (const [id, run] of assertions) {
            try {
                await run();
                console.log(id + ' Pass');
            } catch (error) {
                passed = false;
                console.log(id + ' Fail: ' + error.message);
            }
        }
        assert(passed, 'both REG-13 assertions must pass');
    }
    if (reg13Only) {
        await check('REG-13', checkReg13);
        return;
    }

    const bookingDate = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Colombo', year: 'numeric', month: '2-digit', day: '2-digit',
    }).format(new Date(dateIn(2)));
    const selection = {
        code: doctorCode, clinic_service: clinicService, previous_clinic_service: clinicService,
        appointment_date: bookingDate, previous_appointment_date: bookingDate, slot_id: bookingSlot,
        reason: 'Synthetic visit',
    };
    let confirmation;
    let submitted;
    async function review() {
        const page = await request(booking);
        const csrf = field(page.html, 'csrf');
        const preview = await request(booking, { ...selection, csrf, action: 'preview' });
        const request_id = field(preview.html, 'request_id');
        assert(preview.status === 200 && request_id, 'booking preview unavailable');
        return { ...selection, csrf, request_id, action: 'confirm' };
    }

    await check('REG-01', async () => {
        const page = await request(booking);
        assert(page.status === 200 && page.html.includes('Dr. Fixture') && page.html.includes('Synthetic Clinic'));
    });
    await check('REG-02', async () => {
        const page = await request(booking + '&clinic_service=' + clinicService + '&appointment_date=' + bookingDate);
        assert(page.status === 200 && page.html.includes(bookingSlot) && page.html.includes('name="slot_id"'));
    });
    await check('REG-03', async () => {
        submitted = await review();
        confirmation = await request(booking, submitted);
        assert(bookingCalls.length === 1 && confirmation.status === 303);
    });
    await check('REG-04', async () => {
        assert(submitted && /^[0-9a-f-]{36}$/.test(submitted.request_id));
        assert(require('node:util').isDeepStrictEqual(bookingCalls[0], {
            request_id: submitted.request_id, slot: bookingSlot, clinic_service: clinicService, reason: 'Synthetic visit',
        }));
    });
    await check('REG-05', async () => {
        const page = await request(booking);
        assert(page.html.includes('Appointment Created Successfully') && page.html.includes('APT001'));
    });
    await check('REG-06', async () => {
        assert(confirmation?.status === 303 && confirmation.location === booking);
        assert(!(await request(booking)).html.includes('Appointment Created Successfully'));
    });
    await check('REG-07', async () => {
        const csrf = field((await request(booking)).html, 'csrf');
        const result = await request(booking, { ...selection, csrf, action: 'preview', slot_id: appointmentId });
        assert(result.html.includes('Please select an available time slot') && bookingCalls.length === 1);
    });
    await check('REG-08', async () => {
        const result = await request(booking, submitted);
        assert(result.html.includes('Please preview your appointment again') && bookingCalls.length === 1);
    });
    await check('REG-09', async () => {
        const csrf = field((await request(booking)).html, 'csrf');
        assert((await request(booking, { ...selection, csrf: 'bad', action: 'preview' })).status === 403);
        const response = await request(booking, { ...selection, csrf, action: 'preview', reason: 'x'.repeat(501) });
        assert(response.html.includes('Reason must not exceed 500 bytes') && bookingCalls.length === 1);
    });
    await check('REG-10', async () => {
        const form = await review();
        bookingFailure = true;
        try {
            const response = await request(booking, form);
            assert(response.html.includes('Unable to complete the request') && !response.html.includes('private backend fixture marker')
                && bookingCalls.length === 2);
        } finally {
            bookingFailure = false;
        }
    });

    await check('REG-11', async () => {
        const before = doctorCalls;
        const page = await request(doctorUrl);
        assert(page.status === 200 && doctorCalls > before && page.html.includes('Dr. Fixture'));
    });
    await check('REG-12', async () => {
        const page = await request(doctorUrl);
        assert(page.html.includes('Dr. Fixture') && page.html.includes('Cardiology'));
    });
    await check('REG-13', checkReg13);
    await check('REG-14', async () => {
        assert((await request(doctorUrl)).html.includes('href="' + booking + '"'));
    });
    await check('REG-15', async () => {
        const page = await request('/patient/appointment-details.php?reference=APT001');
        assert(page.status === 200 && page.html.includes('href="' + doctorUrl + '"'));
    });
    await check('REG-16', async () => {
        const page = await request('/patient/doctor-profile.php?code=DOC902');
        assert(page.status === 404 && !page.html.includes('href="/patient/book-appointment.php?code=DOC902"'));
    });
    await check('REG-17', async () => {
        const before = doctorCalls;
        const page = await request('/patient/doctor-profile.php?code=' + 'x'.repeat(101));
        assert(page.status === 404 && doctorCalls === before);
    });
    await check('REG-18', async () => {
        const page = await request(doctorUrl);
        assert(page.html.includes('Dr. Fixture &lt;Clinic&gt;') && !page.html.includes('Dr. Fixture <Clinic>'));
    });

    await check('REG-19', async () => {
        const history = await request('/patient/consultations.php');
        assert(history.status === 200 && history.html.includes('APT001')
            && history.html.includes('Dr. Fixture &lt;Clinic&gt;')
            && history.html.includes('Synthetic Clinic') && history.html.includes('Fixture Service'));
        const otherHistory = await other('/patient/consultations.php');
        assert(otherHistory.status === 200 && !otherHistory.html.includes('APT001'));
        const page = await request(consultationUrl + consultation);
        assert(page.status === 200 && page.html.includes('CON901'));
    });
    await check('REG-20', async () => assert((await request(consultationUrl + consultation)).html.includes('Synthetic summary')));
    await check('REG-21', async () => {
        const page = await request(consultationUrl + consultation);
        assert(page.html.includes('Fixture advice') && page.html.includes('31 Dec 2099'));
    });
    await check('REG-22', async () => {
        const page = await request(consultationUrl + consultation);
        for (const text of ['medicine', 'dose', 'frequency', 'duration', 'instructions']) {
            assert(page.html.includes('Fixture ' + text), 'missing ' + text);
        }
    });
    await check('REG-23', async () => assert((await request(consultationUrl + consultation)).html.includes('Published version 3')));
    await check('REG-24', async () => {
        const before = summaryCalls;
        assert((await request(consultationUrl + unpublishedConsultation)).status === 404 && summaryCalls === before);
    });
    await check('REG-25', async () => {
        const before = summaryCalls;
        assert((await other(consultationUrl + consultation)).status === 404
            && (await request(consultationUrl + foreignConsultation)).status === 404 && summaryCalls === before);
    });
    await check('REG-26', async () => assert((await request(consultationUrl + 'invalid')).status === 400));
    await check('REG-27', async () => {
        const page = await request(consultationUrl + consultation);
        assert(page.html.includes('&lt;clinical&gt;') && !page.html.includes('<clinical>'));
    });
    await check('REG-28', async () => {
        const cache = (await request(consultationUrl + consultation)).cache;
        assert(cache?.includes('private') && cache.includes('no-store'));
    });
    await check('REG-29', async () => {
        assert(!field((await request(profile + '?edit=1')).html, 'edit_token'));
        assert((await request(profile, { address: 'Disabled' })).status === 403 && writes === 0);
    });
    await check('REG-30', async () => {
        const page = await request(inbox);
        assert(page.html.includes('Mock notification') && !field(page.html, 'bulk_token'));
        assert((await request(inbox, { csrf: field(page.html, 'csrf'), action: 'mark_all_read' })).status === 303 && !bulkCalls);
    });
    await check('REG-31', async () => {
        const page = await request(inbox);
        const result = await request(inbox, { csrf: field(page.html, 'csrf'), action: 'mark_read', notification_id: notificationId });
        assert(result.status === 303 && notificationReads === 1 && notificationRead);
    });
    await check('REG-32', async () => {
        const php = process.env.PATIENT_TEST_PHP || 'php';
        const script = 'require "app/services/patient-service.php";'
            + 'foreach (["updateProfile", "markAllNotificationsAsRead", "markNotificationAsRead"] as $method) '
            + '{ if (!method_exists(PatientService::class, $method)) exit(1); }';
        const reflection = require('node:child_process').spawnSync(php, ['-r', script], { cwd: root });
        assert(reflection.status === 0);
        const form = await edit(enabled);
        assert((await enabled(profile, { ...form, address: 'Integrated fixture' })).status === 303 && writes === 1);
        notificationRead = false;
        const page = await enabled(inbox);
        const bulkToken = field(page.html, 'bulk_token');
        assert(page.status === 200 && bulkToken);
        const result = await enabled(inbox, { csrf: field(page.html, 'csrf'), action: 'mark_all_read', bulk_token: bulkToken });
        assert(result.status === 303 && bulkCalls === 1);
    });
    await check('REG-33', async () => {
        const page = await request(profile);
        assert(page.html.includes('dashboard-sidebar') && page.html.includes('dashboard-topbar'));
    });
    await check('REG-34', async () => {
        const fresh = await login(18163);
        const logout = await fresh('/auth/logout.php', { csrf: field((await fresh(profile)).html, 'csrf') });
        assert(logout.location === '/auth/login.php?patient=1' && (await fresh(profile)).location === '/auth/login.php?patient=1');
    });
    await check('REG-35', async () => assert(await startPhp(18164, origin, '', 'https://example.invalid') === 503));
    console.log(JSON.stringify(Object.groupBy(results, result => result), (_, value) => Array.isArray(value) ? value.length : value));
}

async function runBrowserSmoke() {
    fields = { ...defaultFields };
    mode = '';
    writes = 0;
    const chrome = spawn(process.env.PATIENT_TEST_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
        '--headless=new', '--disable-gpu', '--no-proxy-server', '--remote-debugging-address=127.0.0.1', '--remote-debugging-port=18165',
        '--user-data-dir=' + path.join(runtime, 'chromium'), '--disable-background-networking', '--no-first-run', 'about:blank',
    ], { stdio: 'ignore', windowsHide: true });
    children.push(chrome);
    let socket;
    try {
        let tab;
        for (let attempt = 0; attempt < 40; attempt++) {
            try { tab = await (await fetch('http://127.0.0.1:18165/json/new?about:blank', { method: 'PUT', signal: AbortSignal.timeout(750) })).json(); }
            catch {}
            if (tab) break;
            await delay(150);
        }
        assert(tab, 'Chromium not available');
        socket = new WebSocket(tab.webSocketDebuggerUrl);
        await new Promise((resolve, reject) => {
            const timer = setTimeout(() => reject(Error('Chromium debugger connection timed out')), 5000);
            socket.addEventListener('open', () => { clearTimeout(timer); resolve(); }, { once: true });
            socket.addEventListener('error', () => { clearTimeout(timer); reject(Error('Chromium debugger connection failed')); }, { once: true });
        });
        let sequence = 0;
        const pending = new Map();
        const browserDialogs = [];
        socket.addEventListener('message', ({ data }) => {
            const reply = JSON.parse(data);
            if (reply.method === 'Page.javascriptDialogOpening') browserDialogs.push(reply.params);
            const cb = pending.get(reply.id);
            if (cb) {
                pending.delete(reply.id);
                reply.error ? cb.reject(Error('Chromium protocol error')) : cb.resolve(reply.result);
            }
        });
        const send = (method, params = {}) => new Promise((resolve, reject) => {
            const id = ++sequence;
            const timer = setTimeout(() => { pending.delete(id); reject(Error(method + ' timed out')); }, 5000);
            pending.set(id, { resolve: value => { clearTimeout(timer); resolve(value); },
                reject: error => { clearTimeout(timer); reject(error); } });
            socket.send(JSON.stringify({ id, method, params }));
        });
        const evalJs = async expression => (await send('Runtime.evaluate', { expression, returnByValue: true })).result.value;
        async function until(expression) {
            for (let i = 0; i < 40; i++) {
                if (await evalJs(expression)) return;
                await delay(150);
            }
            throw Error('Browser assertion did not become true');
        }
        await send('Network.setBlockedURLs', { urls: ['https://*', 'http://localhost/*'] });
        await send('Page.enable');
        const origin = 'http://127.0.0.1:18162';
        await send('Page.navigate', { url: origin + '/auth/login.php' });
        await until("!!document.querySelector('input[name=email]')");
        await evalJs("document.querySelector('input[name=email]').value=" + JSON.stringify(syntheticEmail)
            + ";document.querySelector('input[name=password]').value=" + JSON.stringify(syntheticPassword)
            + ";document.querySelector('input[name=email]').form.requestSubmit()");
        await until("location.pathname==='/patient/index.php'");
        if (process.argv.includes('--shared-foundation')) {
            await until("document.readyState==='complete'&&!!document.querySelector('.ui-card')");
            for (const width of [1920, 1440, 1024, 768, 390, 360]) {
                await send('Emulation.setDeviceMetricsOverride', {
                    width, height: 900, mobile: width <= 390, deviceScaleFactor: 1,
                });
                await until('innerWidth===' + width);
                const measured = await evalJs("document.documentElement.scrollWidth");
                assert(measured <= width + 1, 'Dashboard overflow at ' + width);
                console.log('Foundation dashboard viewport ' + width + ', document width ' + measured);
            }
            await send('Emulation.clearDeviceMetricsOverride');
            const theme = path.join(root, 'public', 'assets', 'css', 'theme.css');
            const original = fs.readFileSync(theme, 'utf8');
            const colors = "getComputedStyle(document.querySelector('.dashboard-nav-link[aria-current=page]')).backgroundColor";
            const radius = "getComputedStyle(document.querySelector('.ui-stat-card')).borderTopLeftRadius";
            await send('Network.enable');
            await send('Network.setCacheDisabled', { cacheDisabled: true });
            for (const [declaration, replacement, property, before, changed] of [
                ['--primary: #2563EB;', '--primary: #7C3AED;', colors, 'rgb(37, 99, 235)', 'rgb(124, 58, 237)'],
                ['--radius-lg: 16px;', '--radius-lg: 27px;', radius, '16px', '27px'],
            ]) {
                assert(await evalJs(property) === before, 'Unexpected baseline for ' + declaration);
                assert(original.split(declaration).length === 2, 'Expected one declaration for ' + declaration);
                try {
                    fs.writeFileSync(theme, original.replace(declaration, replacement));
                    await send('Page.reload', { ignoreCache: true });
                    await until(property + '===' + JSON.stringify(changed));
                } finally {
                    fs.writeFileSync(theme, original);
                }
                await send('Page.reload', { ignoreCache: true });
                await until(property + '===' + JSON.stringify(before));
                console.log('Foundation computed style ' + before + ' -> ' + changed + ' -> ' + before);
            }
            assert(fs.readFileSync(theme, 'utf8') === original, 'Fixture theme was not restored');
        }
        const submitSupport = '/patient/submit-support-request.php';
        const supportHistory = '/patient/my-support-requests.php';
        const supportLink = '[href="' + supportHistory + '"]';
        const openSupport = async () => {
            await send('Page.navigate', { url: origin + submitSupport });
            await until("!!window.PatientFeedback && !!document.querySelector('#subject')");
        };
        const clickSupportHistory = () => evalJs('document.querySelector(' + JSON.stringify(supportLink) + ').click()');
        await openSupport();
        await clickSupportHistory();
        await until('location.pathname===' + JSON.stringify(supportHistory));
        assert(!await evalJs("!!document.querySelector('.patient-modal')"));
        await openSupport();
        await evalJs("document.querySelector('#subject').focus()");
        await send('Input.insertText', { text: 'Draft support text' });
        await clickSupportHistory();
        await until("document.querySelector('#patient-modal-title')?.textContent==='Unsaved Changes'");
        assert(await evalJs("document.activeElement.textContent==='Stay on Page'"));
        for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, mobile: width <= 390, deviceScaleFactor: 1 });
            await until('innerWidth===' + width);
            assert(await evalJs("(()=>{const r=document.querySelector('.patient-modal').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth;})()"));
        }
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', modifiers: 8, windowsVirtualKeyCode: 9 });
        await until("document.activeElement.textContent==='Discard Changes'");
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await until("!document.querySelector('.patient-modal')");
        assert(await evalJs("document.querySelector('#subject').value==='Draft support text'"));
        await clickSupportHistory();
        await evalJs("document.querySelector('.patient-modal__btn--secondary').click()");
        assert(await evalJs("document.querySelector('#subject').value==='Draft support text'"));
        assert(await evalJs("!dispatchEvent(new Event('beforeunload',{cancelable:true}))"));
        await evalJs("document.querySelector('#subject').scrollIntoView({block:'center'})");
        const point = await evalJs("(()=>{const r=document.querySelector('#subject').getBoundingClientRect();return {x:r.left+10,y:r.top+10};})()");
        await send('Input.dispatchMouseEvent', { type: 'mousePressed', ...point, button: 'left', clickCount: 1 });
        await send('Input.dispatchMouseEvent', { type: 'mouseReleased', ...point, button: 'left', clickCount: 1 });
        const reload = send('Page.reload');
        for (let i = 0; !browserDialogs.length && i < 20; i++) await delay(50);
        assert(browserDialogs[0]?.type === 'beforeunload', 'Dirty browser refresh was not protected');
        await send('Page.handleJavaScriptDialog', { accept: false });
        await reload;
        assert(await evalJs("document.querySelector('#subject').value==='Draft support text'"));
        await clickSupportHistory();
        await evalJs("document.querySelector('.patient-modal__btn--danger').click()");
        await until('location.pathname===' + JSON.stringify(supportHistory));
        await openSupport();
        await evalJs("document.querySelector('#subject').focus()");
        await send('Input.insertText', { text: 'temporary text' });
        await evalJs("document.querySelector('#subject').select()");
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Backspace', code: 'Backspace', windowsVirtualKeyCode: 8 });
        await until("document.querySelector('#subject').value===''");
        await clickSupportHistory();
        await until('location.pathname===' + JSON.stringify(supportHistory));
        console.log('Chromium untouched/restored forms, accessible discard modal and unload protection Passed');
        browserDialogs.length = 0;
        await openSupport();
        await evalJs("document.querySelector('#subject').focus()");
        await send('Input.insertText', { text: 'Browser support submission' });
        await evalJs("document.querySelector('#description').value='Local fixture';"
            + "document.querySelector('#request_type').value='inquiry';document.querySelector('#submit-btn').click()");
        await until("['/patient/support-request-details.php','/patient/my-support-requests.php'].includes(location.pathname)"
            + "&&document.body.innerText.includes('SUP901')");
        assert(browserDialogs.length === 0 && !await evalJs("!!document.querySelector('.patient-modal')"));
        console.log('Chromium successful support submission without discard prompt Passed');

        await send('Page.navigate', { url: origin + profile });
        await until("!!document.querySelector('a[href$=\"?edit=1\"]')");
        await evalJs("document.querySelector('a[href$=\"?edit=1\"]').click()");
        await until("!!document.querySelector('.patient-profile-edit-form')");
        for (const [width, height] of [[1440, 900], [1024, 768], [768, 1024], [390, 844], [320, 740]]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, mobile: width <= 390, deviceScaleFactor: 1 });
            await until("innerWidth===" + width);
            const usable = await evalJs("(()=>{const f=document.querySelector('.patient-profile-edit-form');"
                + "return document.documentElement.scrollWidth<=innerWidth+1 && !!f && [...f.querySelectorAll('label, input, select, textarea, button, a')]"
                + ".filter(e=>e.getClientRects().length).every(e=>{const r=e.getBoundingClientRect();return r.left>=-1&&r.right<=innerWidth+1;});})()");
            assert(usable, 'Profile form overflow at ' + width);
            console.log('Chromium viewport ' + width + 'x' + height + ' Passed');
        }
        await evalJs("document.querySelector('#profile-address').focus()");
        await send('Input.insertText', { text: 'Unsaved address change' });
        await evalJs("document.querySelector('.patient-profile-edit-form a').click()");
        await until("document.querySelector('#patient-modal-title')?.textContent==='Unsaved Changes'");
        await evalJs("document.querySelector('.patient-modal__btn--danger').click()");
        await until("location.search===''&&!document.querySelector('.patient-profile-edit-form')");
        assert(!await evalJs("document.body.innerText.includes('Unsaved address change')"));
        await evalJs(`document.querySelector('a[href$="?edit=1"]').click()`);
        await until("!!document.querySelector('.patient-profile-edit-form')");
        await evalJs("const a=document.querySelector('#profile-address');a.value='Browser mock save';a.form.requestSubmit()");
        await until("location.search===''&&document.body.innerText.includes('Profile saved.')&&document.body.innerText.includes('Browser mock save')");
        assert(writes === 1 && fields.address === 'Browser mock save', 'Browser save did not update the fixture');
        console.log('Chromium actual sign-in, edit and save Passed');
    } finally {
        socket?.close();
        chrome.kill();
    }
}

function cleanup() {
    for (const child of children) child.kill();
    server?.closeAllConnections();
    server?.close();
    setTimeout(() => {
        if (path.dirname(runtime) === path.resolve(os.tmpdir()) && path.basename(runtime).startsWith('patient-profile-mock-')) {
            fs.rmSync(runtime, { recursive: true, force: true, maxRetries: 5 });
        }
    }, 250);
}
process.on('SIGINT', cleanup);
process.on('SIGTERM', cleanup);
(async () => {
    const origin = await openMock();
    try {
        if (finalReview) await runFinalReview(origin);
        else await runTests(origin);
        if (process.argv.includes('--browser') && !process.exitCode) await runBrowserSmoke();
    } finally {
        cleanup();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
