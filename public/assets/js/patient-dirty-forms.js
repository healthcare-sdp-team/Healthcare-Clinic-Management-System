(() => {
    'use strict';

    window.createPatientDirtyForms = () => {
        const fields = new Map();
        let submitting = false;

        const valueOf = (field) => {
            if (field.type === 'checkbox' || field.type === 'radio') return field.checked;
            if (field.multiple && field.selectedOptions) {
                return JSON.stringify(Array.from(field.selectedOptions, (option) => option.value));
            }
            return field.value;
        };

        const mount = (container) => {
            fields.clear();
            submitting = false;
            for (const form of container?.querySelectorAll('form[method="post" i]') ?? []) {
                const initial = JSON.parse(form.dataset.patientInitialValues || '{}');
                for (const field of form.elements) {
                    if (!field.name || field.readOnly || !['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName)
                        || ['hidden', 'submit', 'button', 'image', 'reset'].includes(field.type)) continue;

                    const saved = Object.hasOwn(initial, field.name);
                    const baseline = saved ? initial[field.name] : valueOf(field);
                    fields.set(field, { baseline, edited: saved });
                }
            }
        };

        const prepare = (field) => {
            const state = fields.get(field);
            if (state && !state.edited) state.baseline = valueOf(field);
        };

        const changed = (field) => {
            const state = fields.get(field);
            if (!state) return;
            state.edited = true;
            if (field.type === 'radio') {
                for (const [other, otherState] of fields) {
                    if (other.type === 'radio' && other.name === field.name && other.form === field.form) {
                        otherState.edited = true;
                    }
                }
            }
        };

        const isDirty = () => !submitting && Array.from(fields).some(([field, state]) =>
            state.edited && field.isConnected && valueOf(field) !== state.baseline);

        window.addEventListener('beforeunload', (event) => {
            if (!isDirty()) return;
            event.preventDefault();
            event.returnValue = '';
        });

        return { mount, prepare, changed, isDirty, setSubmitting: (value) => { submitting = value; } };
    };
})();
