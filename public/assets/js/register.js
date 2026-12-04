const registerForm = document.getElementById('register-form');

if (registerForm) {

    const password = document.getElementById('register-password');
    const confirmation = document.getElementById('confirm-password');

    const strengthMeter = document.getElementById('register-strength');
    const strengthLabel = document.getElementById('register-strength-label');

    const matchMessage = document.getElementById('password-match-message');

    const encoder = new TextEncoder();

    // Show and hide passwords

    document.querySelectorAll('[data-toggle-password]').forEach(button => {

        button.addEventListener('click', () => {

            const input = document.getElementById(
                button.dataset.togglePassword
            );

            const show = input.type === 'password';

            input.type = show ? 'text' : 'password';

            button.textContent = show ? 'Hide' : 'Show';

            button.setAttribute('aria-pressed', String(show));

        });

    });

    // Password strength and validation

    function validatePassword() {

        const value = password.value;

        const length = Array.from(value).length;
        const byteLength = encoder.encode(value).length;

        let error = '';

        if (value && length < 12) {
            error = 'Use at least 12 characters.';
        } else if (byteLength > 72) {
            error = 'Use no more than 72 UTF-8 bytes.';
        }

        password.setCustomValidity(error);

        const groups = [
            /\p{Lu}/u,
            /\p{Ll}/u,
            /\p{N}/u,
            /[^\p{L}\p{N}\s]/u
        ];

        const matchedGroups = groups.filter(
            group => group.test(value)
        ).length;

        let score = 0;

        if (value) {

            score = length < 12
                ? 1
                : Math.min(
                    4,
                    2 +
                    Number(matchedGroups >= 3) +
                    Number(length >= 16)
                );

        }

        strengthMeter.value = score;

        strengthLabel.textContent = [
            'Not entered',
            'Weak',
            'Fair',
            'Good',
            'Strong'
        ][score];

        validateConfirmation();

    }

    // Confirm password validation

    function validateConfirmation() {

        const matches =
            password.value !== '' &&
            password.value === confirmation.value;

        confirmation.setCustomValidity(
            confirmation.value && !matches
                ? 'Passwords do not match.'
                : ''
        );

        if (confirmation.value === '') {

            matchMessage.textContent = '';
            matchMessage.className = '';

        } else if (matches) {

            matchMessage.textContent = 'Passwords match.';
            matchMessage.className = 'registration-match';

        } else {

            matchMessage.textContent = 'Passwords do not match.';
            matchMessage.className = 'registration-mismatch';

        }

    }

    password.addEventListener('input', validatePassword);

    confirmation.addEventListener('input', validateConfirmation);

    const registerSubmit = document.getElementById('register-submit');

    function setRegisterSubmitting(loading) {
        if (!registerSubmit) {
            return;
        }
        if (loading) {
            if (!registerSubmit.dataset.label) {
                registerSubmit.dataset.label = registerSubmit.textContent;
            }
            registerSubmit.disabled = true;
            registerSubmit.textContent = 'Submitting...';
            return;
        }
        registerSubmit.disabled = false;
        if (registerSubmit.dataset.label) {
            registerSubmit.textContent = registerSubmit.dataset.label;
        }
    }

    window.addEventListener('pageshow', () => {
        setRegisterSubmitting(false);
    });

    registerForm.addEventListener('submit', event => {

        validatePassword();

        if (!registerForm.reportValidity()) {
            event.preventDefault();
            return;
        }

        setRegisterSubmitting(true);

    });

    validatePassword();

}

function syncRegistrationReminderLeadState() {
    const toggle = document.querySelector('[data-reminder-toggle]');
    const lead = document.querySelector('[data-reminder-lead]');
    const group = document.querySelector('[data-reminder-lead-group]');
    if (!toggle || !lead) {
        return;
    }
    const enabled = toggle.checked;
    lead.disabled = !enabled;
    lead.setAttribute('aria-disabled', enabled ? 'false' : 'true');
    if (group) {
        group.classList.toggle('is-disabled', !enabled);
    }
}

document.addEventListener('change', (event) => {
    if (event.target && event.target.matches('[data-reminder-toggle]')) {
        syncRegistrationReminderLeadState();
    }
});

syncRegistrationReminderLeadState();