const passwordToggle = document.getElementById('password-toggle');
const loginForm = document.getElementById('login-form');

function bindPasswordToggle(button, input, label) {
    button.setAttribute('aria-controls', input.id);
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        const action = (show ? 'Hide ' : 'Show ') + label;
        button.setAttribute('aria-label', action);
        button.setAttribute('aria-pressed', String(show));
        const text = button.querySelector('.ui-btn__text');
        if (text) text.textContent = action;
    });
}

if (passwordToggle && loginForm) {
    bindPasswordToggle(passwordToggle, document.getElementById('password'), 'password');
    const submit = document.getElementById('login-submit');
    loginForm.addEventListener('submit', () => setButtonLoading(submit));
    window.addEventListener('pageshow', () => setButtonLoading(submit, false));
}

const resendForm = document.getElementById('resend-verification-form');
if (resendForm) {
    const resendBtn = document.getElementById('resend-verification-btn');
    const cooldownText = document.getElementById('resend-cooldown-text');
    let remaining = Number(resendForm.dataset.cooldown || '0');

    const updateCountdown = () => {
        if (!resendBtn || !cooldownText) return;
        if (remaining > 0) {
            resendBtn.disabled = true;
            cooldownText.textContent = `You can request another email in ${remaining}s.`;
        } else {
            resendBtn.disabled = false;
            cooldownText.textContent = '';
        }
    };

    if (remaining > 0) {
        updateCountdown();
        const timer = window.setInterval(() => {
            remaining -= 1;
            updateCountdown();
            if (remaining <= 0) {
                window.clearInterval(timer);
            }
        }, 1000);
    }

    resendForm.addEventListener('submit', () => {
        if (resendBtn) {
            setButtonLoading(resendBtn);
        }
    });
}

const passwordSetup = document.getElementById('password-setup');
if (passwordSetup) {
    document.getElementById('password-setup-error')?.focus();
    const { current_password: current, new_password: next, confirm_password: confirmation } = passwordSetup.elements;
    const meter = document.getElementById('password-strength');
    const strengthLabel = document.getElementById('password-strength-label');
    const validation = document.getElementById('password-setup-validation');
    const submit = document.getElementById('password-setup-submit');
    const submitText = submit.querySelector('.ui-btn__text');
    const defaultText = submitText.textContent.trim();
    const byteLimit = Number(passwordSetup.dataset.maxBytes);
    const encoder = new TextEncoder();
    const rules = Object.fromEntries([...passwordSetup.querySelectorAll('[data-password-rule]')]
        .map(rule => [rule.dataset.passwordRule, rule.querySelector('span')]));
    let pending = false;

    for (const button of passwordSetup.querySelectorAll('[data-password-toggle]')) {
        bindPasswordToggle(button, document.getElementById(button.dataset.passwordToggle), button.dataset.passwordLabel);
        button.hidden = false;
    }

    meter.parentElement.hidden = false;
    Object.values(rules).forEach(icon => {
        icon.removeAttribute('aria-hidden');
        icon.setAttribute('role', 'img');
    });

    function updatePasswordGuidance() {
        const value = next.value;
        const length = Array.from(value).length >= 12;
        const different = current.value !== '' && value !== '' && value !== current.value;
        const matches = value !== '' && confirmation.value === value;
        const overLimit = encoder.encode(value).length > byteLimit;
        const newError = value && (overLimit ? 'Use no more than 72 UTF-8 bytes.'
            : !length ? 'Use at least 12 characters.'
            : current.value && !different ? 'Choose a password that differs from your current password.' : '');
        const confirmError = confirmation.value && !matches ? 'Your new passwords do not match.' : '';
        next.setCustomValidity(newError);
        confirmation.setCustomValidity(confirmError);
        next.setAttribute('aria-invalid', String(Boolean(newError)));
        confirmation.setAttribute('aria-invalid', String(Boolean(confirmError)));
        const error = newError || confirmError;
        if (validation.textContent !== error) validation.textContent = error;
        validation.hidden = !error;

        for (const [rule, satisfied] of Object.entries({ length, different, matches })) {
            rules[rule].textContent = satisfied ? '\u2713' : '\u25CB';
            rules[rule].setAttribute('aria-label', satisfied ? 'Met' : 'Not met');
            rules[rule].closest('li').classList.toggle('is-met', satisfied);
        }

        const groups = [/\p{Lu}/u, /\p{Ll}/u, /\p{N}/u, /[^\p{L}\p{N}\s]/u];
        const score = !value ? 0 : !length ? 1 : Math.min(4, 2 + Number(groups.filter(group => group.test(value)).length >= 3)
            + Number(Array.from(value).length >= 16));
        meter.value = score;
        strengthLabel.textContent = ['Not entered', 'Weak', 'Fair', 'Good', 'Strong'][score];
    }

    passwordSetup.addEventListener('input', updatePasswordGuidance);
    passwordSetup.addEventListener('submit', event => {
        if (pending) {
            event.preventDefault();
            return;
        }
        updatePasswordGuidance();
        if (!passwordSetup.reportValidity()) {
            event.preventDefault();
            return;
        }
        pending = true;
        submitText.textContent = 'Updating password...';
        setButtonLoading(submit);
    });
    window.addEventListener('pageshow', () => {
        pending = false;
        submitText.textContent = defaultText;
        setButtonLoading(submit, false);
        updatePasswordGuidance();
    });
    updatePasswordGuidance();
}

