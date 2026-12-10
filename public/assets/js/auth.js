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

function postAuthForm(form) {
    return fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        body: new FormData(form),
        credentials: 'same-origin',
        redirect: 'error'
    });
}

if (passwordToggle && loginForm) {
    bindPasswordToggle(passwordToggle, document.getElementById('password'), 'password');
    const submit = document.getElementById('login-submit');
    let submitting = false;
    let redirecting = false;
    const showError = (text) => ClinicAlerts.notify({
        icon: 'error',
        titleText: 'Login Failed!',
        text,
        timer: 3500
    });
    const unavailable = 'Sign-in is temporarily unavailable. Try again later.';

    loginForm.addEventListener('submit', async (event) => {
        if (!window.ClinicAlerts?.notify || !window.fetch) {
            setButtonLoading(submit);
            return;
        }
        event.preventDefault();
        if (submitting || redirecting) return;

        submitting = true;
        setButtonLoading(submit);
        try {
            const response = await postAuthForm(loginForm);
            if (!response.headers.get('Content-Type')?.includes('application/json')) {
                showError(response.status === 403
                    ? 'This request expired. Open the sign-in page and try again.'
                    : unavailable);
                return;
            }

            const result = await response.json();
            if (result.result === 'error') {
                loginForm.elements.csrf.value = result.csrf;
                if (resendForm) {
                    resendForm.elements.csrf.value = result.csrf;
                    resendForm.elements.email.value = result.email;
                    resendForm.hidden = !result.showResendVerification;
                }
                showError(result.message);
                return;
            }

            if (result.result === 'success') {
                const notification = await ClinicAlerts.notify({
                    icon: 'success',
                    titleText: 'Login Successful!',
                    text: result.fullName ? `Welcome, ${result.fullName}!` : 'Welcome!',
                    timer: 2000
                });
                if (notification.dismiss !== 'timer') return;
            } else if (result.result !== 'recovery') {
                showError(unavailable);
                return;
            }
            redirecting = true;
            window.location.replace(result.destination);
        } catch {
            redirecting = false;
            showError(unavailable);
        } finally {
            submitting = false;
            if (!redirecting) setButtonLoading(submit, false);
        }
    });
    document.getElementById('resend-verification-form')?.addEventListener('submit', (event) => {
        if (submitting || redirecting) event.preventDefault();
    });
    window.addEventListener('pageshow', () => {
        if (!submitting && !redirecting) setButtonLoading(submit, false);
    });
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

    resendForm.addEventListener('submit', (event) => {
        if (!event.defaultPrevented && resendBtn) {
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
    const logoutForm = document.querySelector('.password-setup__logout form');
    const logoutButton = logoutForm?.querySelector('button[type="submit"]');
    const byteLimit = Number(passwordSetup.dataset.maxBytes);
    const encoder = new TextEncoder();
    const rules = Object.fromEntries([...passwordSetup.querySelectorAll('[data-password-rule]')]
        .map(rule => [rule.dataset.passwordRule, rule.querySelector('span')]));
    let pending = false;
    let completed = false;
    const unavailable = 'Password setup is temporarily unavailable. Try again later.';
    const showError = (text) => ClinicAlerts.notify({
        icon: 'error',
        titleText: 'Unable to update password',
        text,
        timer: 3500
    });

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
    passwordSetup.addEventListener('submit', async (event) => {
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
        if (!window.ClinicAlerts?.notify || !window.fetch) return;

        event.preventDefault();
        setButtonLoading(logoutButton);
        try {
            const response = await postAuthForm(passwordSetup);
            if (!response.headers.get('Content-Type')?.includes('application/json')) {
                showError(response.status === 401 || response.status === 403
                    ? 'This session or request expired. Sign in again to continue.'
                    : unavailable);
                return;
            }
            const result = await response.json();
            if (!response.ok) {
                if (result.csrf) {
                    passwordSetup.elements.csrf.value = result.csrf;
                    if (logoutForm) logoutForm.elements.csrf.value = result.csrf;
                }
                showError(result.message || unavailable);
                return;
            }
            if (!result.destination) {
                showError(unavailable);
                return;
            }

            completed = true;
            passwordSetup.reset();
            updatePasswordGuidance();
            submitText.textContent = 'Password updated';
            const notification = await ClinicAlerts.notify({
                icon: 'success',
                titleText: 'Password Updated Successfully!',
                text: 'Please log in again using your new password.',
                timer: 2000
            });
            if (notification.dismiss === 'timer') window.location.replace(result.destination);
        } catch {
            if (!completed) showError(unavailable);
        } finally {
            if (!completed) {
                pending = false;
                submitText.textContent = defaultText;
                setButtonLoading(submit, false);
                setButtonLoading(logoutButton, false);
            }
        }
    });
    document.addEventListener('submit', (event) => {
        if (pending && event.target === logoutForm) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        pending = false;
        submitText.textContent = defaultText;
        setButtonLoading(submit, false);
        setButtonLoading(logoutButton, false);
        updatePasswordGuidance();
    });
    updatePasswordGuidance();
}

