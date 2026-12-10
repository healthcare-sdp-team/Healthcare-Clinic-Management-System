'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const handlers = new Map();
const window = { addEventListener: (type, handler) => handlers.set(type, handler) };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/assets/js/patient-dirty-forms.js'), 'utf8'), { window });
const tracker = window.createPatientDirtyForms();

const subject = { name: 'subject', tagName: 'INPUT', type: 'text', value: '', isConnected: true };
const clinic = { name: 'clinic', tagName: 'SELECT', type: 'select-one', value: '', isConnected: true };
const message = { name: 'message', tagName: 'TEXTAREA', value: '', isConnected: true };
const reminder = { name: 'reminder', tagName: 'INPUT', type: 'checkbox', checked: true, isConnected: true };
const form = { dataset: {}, elements: [subject, clinic, message, reminder] };
const page = { querySelectorAll: () => [form] };

tracker.mount(page);
clinic.value = 'auto-loaded';
assert.equal(tracker.isDirty(), false);
tracker.prepare(clinic);
clinic.value = 'chosen';
tracker.changed(clinic);
assert.equal(tracker.isDirty(), true);
clinic.value = 'auto-loaded';
tracker.changed(clinic);
assert.equal(tracker.isDirty(), false);

subject.value = 'draft';
tracker.changed(subject);
message.value = 'details';
tracker.changed(message);
reminder.checked = false;
tracker.changed(reminder);
subject.value = '';
tracker.changed(subject);
message.value = '';
tracker.changed(message);
assert.equal(tracker.isDirty(), true);
reminder.checked = true;
tracker.changed(reminder);
assert.equal(tracker.isDirty(), false);

message.value = 'invalid draft returned by the server';
form.dataset.patientInitialValues = '{"message":""}';
tracker.mount(page);
assert.equal(tracker.isDirty(), true);
let unloadPrevented = false;
handlers.get('beforeunload')({ preventDefault: () => { unloadPrevented = true; } });
assert.equal(unloadPrevented, true);
tracker.setSubmitting(true);
assert.equal(tracker.isDirty(), false);
tracker.mount(null);
assert.equal(tracker.isDirty(), false);

console.log('Patient dirty-form snapshots, restored values, validation drafts and unload protection passed.');
