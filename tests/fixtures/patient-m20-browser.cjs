'use strict';

const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { setTimeout: delay } = require('node:timers/promises');

const [readyFile, evidence] = process.argv.slice(2);
const manual = ['--manual', '--manual-support'].includes(evidence);
const supportFixture = process.env.M22_SUPPORT_CHECKS === '1';
const { port, state: stateFile } = JSON.parse(fs.readFileSync(readyFile));
const originalState = fs.readFileSync(stateFile, 'utf8');
const state = JSON.parse(originalState);
const reminderFixture = state.dashboard_bundle.notifications.some(item => item.type === 'appointment_reminder');
const origin = 'http://127.0.0.1:' + port;
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'm20-chromium-'));
const chrome = spawn(process.env.PATIENT_TEST_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe', [
    ...(manual ? [] : ['--headless=new']), '--no-first-run', '--no-proxy-server', '--disable-background-networking',
    '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank',
], { detached: manual, stdio: 'ignore', windowsHide: !manual });
if (manual) chrome.unref();
const results = [];
let socket;

async function waitFor(read, description) {
    for (let attempt = 0; attempt < 50; attempt++) {
        const value = await read();
        if (value) return value;
        await delay(100);
    }
    throw Error(description);
}

async function run() {
    const debuggerPort = await waitFor(() => {
        try { return fs.readFileSync(path.join(profile, 'DevToolsActivePort'), 'utf8').split(/\s/)[0]; }
        catch { return null; }
    }, 'Chromium debugger unavailable');
    const [tab] = await (await fetch('http://127.0.0.1:' + debuggerPort + '/json/list')).json();
    socket = new WebSocket(tab.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true });
        socket.addEventListener('error', reject, { once: true });
    });
    const pending = new Map();
    const redirects = [];
    let sequence = 0;
    socket.addEventListener('message', ({ data }) => {
        const reply = JSON.parse(data);
        const callback = pending.get(reply.id);
        if (callback) {
            pending.delete(reply.id);
            clearTimeout(callback.timer);
            if (reply.error) callback.reject(Error(reply.error.message));
            else callback.resolve(reply.result);
        }
        if (reply.method === 'Network.requestWillBeSent' && reply.params.redirectResponse) {
            const previous = reply.params.redirectResponse;
            redirects.push({
                from: new URL(previous.url).pathname,
                to: new URL(reply.params.request.url).pathname,
                status: previous.status,
            });
        }
    });
    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const id = ++sequence;
            const timer = setTimeout(() => {
                pending.delete(id);
                reject(Error(method + ' timed out'));
            }, 5000);
            pending.set(id, { timer, resolve, reject });
            socket.send(JSON.stringify({ id, method, params }));
        });
    }
    const evaluate = async expression => {
        const reply = await send('Runtime.evaluate', { expression, returnByValue: true });
        assert(!reply.exceptionDetails, 'Browser script failed: ' + expression);
        return reply.result.value;
    };
    const until = expression => waitFor(() => evaluate(expression), 'Expected ' + expression);
    const select = selector => 'document.querySelector(' + JSON.stringify(selector) + ')';
    const present = selector => '!!' + select(selector);
    const body = text => 'document.body?.innerText.includes(' + JSON.stringify(text) + ')';
    const goto = async (url, expression) => {
        await send('Page.navigate', { url: origin + url });
        await until(expression);
    };
    const click = selector => evaluate(select(selector) + '.click()');
    const value = (selector, next, event = 'change') => evaluate(
        '(()=>{const element=' + select(selector) + ';element.value=' + JSON.stringify(next)
        + ';element.dispatchEvent(new Event(' + JSON.stringify(event) + ',{bubbles:true}));})()'
    );
    const check = async (name, callback) => {
        try {
            await callback();
            results.push({ name, passed: true });
            console.log('PASS ' + name);
        } catch (error) {
            results.push({ name, passed: false, error: error.message });
            console.error('FAIL ' + name + ': ' + error.message);
        }
    };
    const setState = patch => fs.writeFileSync(stateFile, JSON.stringify({ ...state, ...patch }));
    const list = '/patient/appointments.php';
    const details = '/patient/appointment-details.php?reference=APT015';
    const form = '/patient/reschedule-appointment.php?reference=APT015';
    const openForm = () => goto(form, present('#reschedule-submit-form'));
    const count = number => until(select('#appointment-result-count') + '?.textContent.trim()===' + JSON.stringify(String(number)));
    const titleIs = title => select('.dashboard-topbar-heading strong') + '?.textContent.trim()===' + JSON.stringify(title);
    const submit = async (reason, slot = state.booking_slots[0]) => {
        await value('#reschedule_date', slot.start_at.slice(0, 10));
        await value('#reschedule_slot_id', slot.slot_id);
        await value('#reschedule_reason', reason);
        await click('#reschedule-submit-form button[type=submit]');
        const confirm = '[data-patient-dialog-confirm], .patient-dialog__confirm';
        if (await evaluate(present(confirm))) await click(confirm);
    };
    const cards = () => evaluate("[...document.querySelectorAll('.ui-stat-card__value')].map(node=>node.textContent.trim())");
    async function capture(name) {
        const screenshot = await send('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(evidence, name + '.png'), Buffer.from(screenshot.data, 'base64'));
    }
    async function responsive(name, selector) {
        for (const [width, height] of [[1440, 900], [768, 1024], [375, 812]]) {
            await check(name + ' viewport ' + width + 'x' + height, async () => {
                await send('Emulation.setDeviceMetricsOverride', { width, height, mobile: width < 500, deviceScaleFactor: 1 });
                await until('innerWidth===' + width);
                await delay(750);
                await until('document.documentElement.scrollWidth<=innerWidth+1 && ' + present(selector));
                if (width < 1024) {
                    await until(select('.dashboard-sidebar') + '.getBoundingClientRect().right<=1');
                }
                await capture(name + '-' + width);
            });
        }
    }

    await send('Network.enable');
    await send('Network.setBlockedURLs', { urls: ['https://*'] });
    if (supportFixture && !manual) {
        await check('Support redirects unauthenticated visitors to login', async () => {
            await goto('/patient/support.php', "location.pathname==='/auth/login.php' && " + present('[name=email]'));
        });
    }
    await check('Login opens the synthetic Patient Dashboard', async () => {
        await goto('/auth/login.php', present('[name=email]'));
        await value('[name=email]', 'patient@example.test');
        await value('[name=password]', 'm20-fixture-password');
        await evaluate(select('[name=email]') + '.form.requestSubmit()');
        await until("location.pathname==='/patient/index.php' && " + titleIs('Patient Dashboard'));
    });
    if (manual) {
        if (evidence === '--manual-support') {
            await click('.dashboard-sidebar a[href="/patient/support.php"]');
            await until("location.pathname==='/patient/support.php' && " + titleIs('Support Centre'));
        } else if (reminderFixture) {
            await click('.dashboard-notification-link');
            await until("location.pathname==='/patient/notifications.php' && " + body('Appointment reminder'));
        }
        await send('Page.bringToFront');
        return;
    }
    await check('Dashboard shows the fixture profile, counts, appointments, alerts and services', async () => {
        await until(body('Welcome back, Test Patient!') + ' && !' + body('Patient Profile Notice'));
        assert.deepEqual(await evaluate("[...document.querySelectorAll('.patient-home .ui-stat-card__value')].map(node=>node.textContent.trim())"), ['1', '1', '1']);
        await until(select('[aria-label="Upcoming Appointments"]') + '?.innerText.includes("APT015")');
        await until(select('[aria-label="Recent Appointments"]') + '?.innerText.includes("APT014")');
        await until(body(reminderFixture ? 'Appointment reminder' : 'Synthetic appointment confirmed') + ' && ' + body('Cardiology Follow-up'));
        await until(select('.dashboard-notification-link') + '?.getAttribute("aria-label").includes("1 unread")');
        assert.equal(await evaluate(body('Unable to load healthcare services')), false);
    });
    await check('Dashboard navigation replaces the previous Find Doctors header', async () => {
        const documentMarker = await evaluate("window.m20DocumentMarker = 'same-document'");
        await click('.patient-home a[href="/patient/doctors.php"]');
        await until("location.pathname==='/patient/doctors.php' && " + titleIs('Find Doctors'));
        await click('.dashboard-sidebar a[href="/patient/index.php"]');
        await until("location.pathname==='/patient/index.php' && " + titleIs('Patient Dashboard'));
        assert.equal(await evaluate('window.m20DocumentMarker'), documentMarker);
    });
    await responsive('dashboard', '.patient-home');
    await check('Acceptance list agrees with the Dashboard counts and records', async () => {
        await click('.dashboard-sidebar a[href="' + list + '"]');
        await until("location.pathname==='" + list + "' && " + present('#appointment-search'));
        await count(2);
        assert.deepEqual(await cards(), ['2', '1', '1', '0']);
        await until(present('.appointment-card[data-ref="APT014"]') + ' && ' + present('.appointment-card[data-ref="APT015"]'));
        await capture('after-acceptance-counts');
    });
    await check('Separate pagination fixture opens 105 appointments', async () => {
        setState({ use_stress_pages: true });
        await goto(list, present('#appointment-search'));
        await count(105);
    });
    await check('Search returns APT015', async () => {
        await value('#appointment-search', 'APT015', 'input');
        await count(1);
        await until(select('.appointment-card[data-ref="APT015"]') + '?.getClientRects().length>0');
        await value('#appointment-search', '', 'input');
        await count(105);
    });
    await check('Status and reversed date range retain five matching records', async () => {
        await value('#appointment-status', 'pending');
        await count(5);
        await value('#appointment-date-from', '2026-12-12');
        await value('#appointment-date-to', '2026-12-10');
        await count(5);
        await value('#appointment-date-from', '');
        await value('#appointment-date-to', '');
        await value('#appointment-status', 'all');
    });
    for (const filter of ['doctor', 'clinic', 'service']) {
        await check(filter + ' filter restricts results and updates the URL', async () => {
            const selector = '#appointment-' + filter;
            const option = await evaluate(select(selector) + '.options[1].value');
            await value(selector, option);
            try {
                await count(100);
                await until('new URLSearchParams(location.search).get(' + JSON.stringify(filter) + ')===' + JSON.stringify(option));
            } finally {
                await value(selector, '');
            }
            await count(105);
        });
    }
    await check('Ascending sort and pagination', async () => {
        await value('#appointment-sort', 'date_asc');
        const times = await evaluate("[...document.querySelectorAll('.appointment-card')].map(card=>Number(card.dataset.startTs))");
        assert(times.every((time, i) => i === 0 || time >= times[i - 1]));
        await click('[data-page-nav=next]');
        await until(body('Page 2 of 11'));
    });
    await responsive('appointments', '#appointment-search');
    setState({});
    await goto(list, present('#appointment-search'));
    await count(2);
    await check('APT015 details link to the eligible reschedule form', async () => {
        await value('#appointment-search', 'APT015', 'input');
        await click('.appointment-card[data-ref="APT015"] a[href*="appointment-details.php"]');
        await until('location.pathname==="/patient/appointment-details.php" && ' + present('a[href*="reschedule-appointment.php"]'));
        await click('a[href*="reschedule-appointment.php"]');
        await until(present('#reschedule-submit-form'));
    });
    await check('Cancelled appointment has no reschedule form', async () => {
        setState({ appointments: [{ ...state.appointments[0], status: 'cancelled' }] });
        await goto(form, body('Only upcoming pending or confirmed'));
        assert.equal(await evaluate(present('#reschedule-submit-form')), false);
        setState({});
    });
    await check('Date and slot selection updates the proposed time', async () => {
        await openForm();
        const slot = state.booking_slots[1];
        const date = slot.start_at.slice(0, 10);
        await value('#reschedule_date', date);
        await until(select('#reschedule_hidden_date') + '.value===' + JSON.stringify(date));
        await value('#reschedule_slot_id', slot.slot_id);
        await until('!' + select('#reschedule-proposed-text') + '.textContent.includes("Select a date")');
    });
    await responsive('reschedule', '#reschedule-submit-form');
    await check('Server rejects a reason longer than 500 characters', async () => {
        await openForm();
        await until(select('#reschedule_reason') + '.maxLength===500');
        await submit('x'.repeat(501));
        await until(body('Invalid reason'));
    });
    for (const [code, message] of [['23P01', 'Schedule conflict'], ['40001', 'Appointment or slot changed'], ['PGRST202', 'Feature unavailable']]) {
        await check(code + ' displays ' + message, async () => {
            setState({ overrides: { '/rest/v1/rpc/reschedule_patient_appointment': { status: code === 'PGRST202' ? 404 : 409, body: { code, message: 'Fixture' } } } });
            await openForm();
            await submit('Fixture reason');
            await until(body(message));
        });
    }
    await check('Successful mocked submission redirects with confirmation', async () => {
        setState({});
        await openForm();
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, mobile: false, deviceScaleFactor: 1 });
        await until('innerWidth===1440');
        await submit('Fixture reason', state.booking_slots[1]);
        await until('location.pathname==="/patient/appointment-details.php" && ' + body('Appointment Rescheduled'));
        assert(redirects.some(redirect => redirect.from === '/patient/reschedule-appointment.php'
            && redirect.to === '/patient/appointment-details.php' && redirect.status === 303));
        await capture('after-reschedule-success');
    });
    await check('Selected slot persists on details, list, Dashboard and after refresh', async () => {
        const slot = state.booking_slots[1];
        const saved = JSON.parse(fs.readFileSync(stateFile)).appointments.find(row => row.appointment_code === 'APT015');
        assert.equal(saved.slot_id, slot.slot_id);
        assert.equal(saved.appointment_start, slot.start_at);
        assert.equal(saved.appointment_end, slot.end_at);
        assert.equal(saved.version, state.appointments[0].version + 1);
        const timezone = 'Asia/Colombo';
        const date = new Intl.DateTimeFormat('en-GB', { timeZone: timezone, day: '2-digit', month: 'short', year: 'numeric' });
        const time = new Intl.DateTimeFormat('en-US', { timeZone: timezone, hour: 'numeric', minute: '2-digit' });
        const expected = [date.format(new Date(slot.start_at)), time.format(new Date(slot.start_at)), time.format(new Date(slot.end_at))];
        const containsTime = container => expected.map(text => container + '?.innerText.includes(' + JSON.stringify(text) + ')').join(' && ');
        await until(containsTime(select('.dashboard-main')));
        await send('Page.reload', { ignoreCache: true });
        await until(containsTime(select('.dashboard-main')) + ' && !' + body('Appointment Rescheduled'));
        await capture('after-details-refresh');
        await goto(list, 'location.pathname==="/patient/appointments.php" && ' + containsTime(select('.appointment-card[data-ref="APT015"]')));
        assert.deepEqual(await cards(), ['2', '1', '1', '0']);
        await capture('after-appointments-persisted');
        await goto('/patient/index.php', 'location.pathname==="/patient/index.php" && ' + containsTime(select('[aria-label="Upcoming Appointments"]')));
        assert.deepEqual(await cards(), ['1', '1', '1']);
        await capture('after-dashboard-persisted');
    });
    if (reminderFixture) {
        await check('Patient inbox displays one unread reminder linked to the owned appointment', async () => {
            await click('.dashboard-notification-link');
            await until("location.pathname==='/patient/notifications.php' && " + body('Appointment reminder'));
            assert.equal(await evaluate("document.querySelectorAll('.patient-notification').length"), 1);
            await until(present('.patient-notification--unread a[href="/patient/appointment-details.php?ref=APT015"]'));
        });
        await responsive('reminder-inbox', '.patient-notification');
        await check('Reminder opens current details after rescheduling', async () => {
            await click('.patient-notification a[href="/patient/appointment-details.php?ref=APT015"]');
            const slot = state.booking_slots[1];
            const day = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Colombo', day: '2-digit', month: 'short', year: 'numeric',
            }).format(new Date(slot.start_at));
            await until("location.pathname==='/patient/appointment-details.php' && " + body('APT015') + ' && ' + body(day));
        });
    }
    if (supportFixture) {
        const support = '/patient/support.php';
        const supportLink = '.dashboard-sidebar a[href="' + support + '"]';
        const supportCount = n => until(select('#support-count') + '?.textContent.startsWith(' + JSON.stringify(n + ' matching') + ')');
        await check('Support rejects authenticated POST requests', async () => {
            const reply = await send('Runtime.evaluate', {
                expression: "fetch('/patient/support.php',{method:'POST'}).then(response=>response.status)",
                awaitPromise: true,
                returnByValue: true,
            });
            assert.equal(reply.result.value, 405);
        });
        await check('Support sidebar navigation updates heading and active link', async () => {
            await goto('/patient/index.php', titleIs('Patient Dashboard'));
            await click(supportLink);
            await until("location.pathname==='/patient/support.php' && " + titleIs('Support Centre'));
            await until(present(supportLink + '[aria-current="page"]'));
            await until(select('.dashboard-main h1') + '?.textContent.trim()==="Support Centre"');
            await supportCount(18);
        });
        await check('Support search is case insensitive and combines with category', async () => {
            await value('#support-category', 'consultations');
            await supportCount(3);
            await value('#support-search', 'PrEsCrIpTiOnS', 'input');
            await supportCount(1);
            await value('#support-category', 'account');
            await supportCount(0);
            await until(body('No matching FAQs'));
            await click('#support-clear');
            await supportCount(18);
            await until("document.activeElement.id==='support-search' && !document.querySelector('#support-category').value && !document.querySelector('#support-search').value");
            await value('#support-search', '<script>', 'input');
            await supportCount(0);
            await click('#support-clear');
        });
        await check('Native FAQ toggles with keyboard and mouse', async () => {
            const summary = '.patient-support__faq summary';
            await evaluate(select('#support-clear') + '.focus()');
            await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
            await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
            await until('document.activeElement===' + select(summary));
            await send('Input.dispatchKeyEvent', { type: 'keyDown', key: ' ', code: 'Space', text: ' ', windowsVirtualKeyCode: 32 });
            await send('Input.dispatchKeyEvent', { type: 'keyUp', key: ' ', code: 'Space', windowsVirtualKeyCode: 32 });
            await until(select('.patient-support__faq') + '.open');
            await click(summary);
            await until('!' + select('.patient-support__faq') + '.open');
        });
        await responsive('support-centre', '#support-search');
        await check('Support FAQ links to My Appointments', async () => {
            await value('#support-search', 'existing appointment', 'input');
            await supportCount(1);
            await click('.patient-support__topic:not([hidden]) details:not([hidden]) summary');
            await click('.patient-support__topic:not([hidden]) details[open]:not([hidden]) a');
            await until("location.pathname==='/patient/appointments.php' && " + present('#appointment-search'));
        });
        const destinations = {
            '/patient/profile.php': '#patient-profile-name',
            '/patient/appointments.php': '#appointment-search',
            '/patient/doctors.php': '.dashboard-main h2',
            '/patient/services.php': '.dashboard-main h2',
            '/patient/notifications.php': '#notification-inbox-title',
            '/patient/consultations.php': '#consultation-history-title',
        };
        await goto(support, present('#support-search'));
        const faqLinks = await evaluate(`[...document.querySelectorAll('.patient-support__faq a')]
            .map(link => link.getAttribute('href'))`);
        const tapOrClick = async (selector, touch) => {
            const point = await evaluate(`(() => {
                const target = ${select(selector)};
                target.scrollIntoView({block: 'center'});
                const rect = target.getBoundingClientRect();
                const x = rect.left + rect.width / 2;
                const y = rect.top + rect.height / 2;
                return {x, y, hits: target.contains(document.elementFromPoint(x, y))};
            })()`);
            assert(point.hits, 'FAQ interaction target is obscured');
            if (touch) {
                await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: point.x, y: point.y }] });
                await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
            } else {
                const mouse = { x: point.x, y: point.y, button: 'left', clickCount: 1 };
                await send('Input.dispatchMouseEvent', { ...mouse, type: 'mousePressed' });
                await send('Input.dispatchMouseEvent', { ...mouse, type: 'mouseReleased' });
            }
        };
        for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
            await check('All 15 FAQ links open authenticated destinations at ' + width + 'x' + height, async () => {
                assert.equal(faqLinks.length, 15);
                await send('Emulation.setDeviceMetricsOverride', { width, height, mobile: width < 500, deviceScaleFactor: 1 });
                await send('Emulation.setTouchEmulationEnabled', { enabled: width < 1024, maxTouchPoints: 1 });
                await until('innerWidth===' + width);
                for (const [index, destination] of faqLinks.entries()) {
                    await goto(support, 'location.pathname==="/patient/support.php" && ' + present('#support-search'));
                    const question = await evaluate(`(() => {
                        const details = document.querySelectorAll('.patient-support__faq a')[${index}].closest('details');
                        details.dataset.faqTarget = 'active';
                        return details.querySelector('summary').textContent.trim();
                    })()`);
                    if (question === 'Where do I see prescriptions from a consultation?') {
                        await value('#support-category', 'consultations');
                        await value('#support-search', 'PrEsCrIpTiOnS', 'input');
                        await supportCount(1);
                    }
                    await tapOrClick('[data-faq-target] summary', width < 1024);
                    await until(present('[data-faq-target][open] a'));
                    assert(destinations[destination], 'Unexpected FAQ destination ' + destination);
                    await tapOrClick('[data-faq-target] a', width < 1024);
                    await until('location.pathname===' + JSON.stringify(destination) + ' && ' + present(destinations[destination]));
                    if (destination === '/patient/consultations.php') {
                        await until(body('No consultations yet') + ' && !' + body('Unable to load consultations'));
                        if (width === 390 && question.includes('prescriptions')) await capture('consultations-from-faq-390');
                    }
                }
            });
        }
        await send('Emulation.setTouchEmulationEnabled', { enabled: false });
        await check('Support questions and native disclosure remain available without JavaScript', async () => {
            await send('Emulation.setScriptExecutionDisabled', { value: true });
            try {
                await goto(support, "location.pathname==='/patient/support.php' && document.querySelectorAll('.patient-support__faq').length===18");
                await until(select('#support-filters') + '.hidden && !' + select('.patient-support__faq') + '.hidden');
            } finally {
                await send('Emulation.setScriptExecutionDisabled', { value: false });
            }
        });
    }
}

if (!manual) fs.mkdirSync(evidence, { recursive: true });
run().catch(error => {
    results.push({ name: 'Chromium harness', passed: false, error: error.message });
    console.error(error.message);
}).finally(async () => {
    if (!manual) {
        fs.writeFileSync(stateFile, originalState);
        fs.writeFileSync(path.join(evidence, 'results.json'), JSON.stringify(results, null, 2) + '\n');
    }
    socket?.close();
    if (!manual) {
        chrome.kill();
        await delay(500);
        fs.rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
    }
    process.exitCode = results.some(result => !result.passed) ? 1 : 0;
});
