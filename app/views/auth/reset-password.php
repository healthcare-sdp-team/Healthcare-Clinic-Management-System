<?php

declare(strict_types=1);

$error = $error ?? '';
$pageTitle = 'Reset Password';

$brandHeadline = [
    'Reset your',
    'account password.',
];

$brandDescription = 'Choose a strong new password to regain secure access to your Healthcare Clinic account.';
$showBrandPoints = true;

ob_start();
?>

<link rel="stylesheet" href="/assets/css/auth-recovery.css">
<link rel="stylesheet" href="/assets/css/patient-feedback.css">

<section class="clinic-login__card clinic-recovery__card" aria-labelledby="reset-title">

    <div class="clinic-recovery__icon-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round">
            <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
    </div>

    <header class="clinic-recovery__intro">
        <p class="clinic-login__eyebrow">Account Recovery</p>
        <h1 id="reset-title">Reset Your Password</h1>
        <p class="clinic-recovery__subtitle">
            Create a new password for your Healthcare Clinic account. Your reset link can only be used once.
        </p>
    </header>

    <form action="/auth/reset-password.php"
          method="post"
          class="auth-form clinic-login__form clinic-recovery__form"
          id="reset-password-form"
          novalidate>

        <?php if ($error !== ''): ?>
            <p class="clinic-login__error" id="reset-error" role="alert" tabindex="-1">
                <?= authEscape($error) ?>
            </p>
        <?php endif; ?>

        <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">

        <div class="clinic-login__field">
            <label for="new-password">New Password</label>
            <div class="clinic-login__input clinic-login__input--password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                <input id="new-password"
                       name="password"
                       type="password"
                       autocomplete="new-password"
                       minlength="12"
                       maxlength="72"
                       placeholder="At least 12 characters"
                       required>
                <button type="button"
                        class="clinic-recovery__toggle-btn"
                        data-toggle-password="new-password"
                        aria-label="Show new password"
                        aria-pressed="false">
                    Show
                </button>
            </div>
            <p id="new-password-error" class="clinic-recovery__field-error" hidden></p>
        </div>

        <div class="clinic-login__field">
            <label for="confirm-new-password">Confirm New Password</label>
            <div class="clinic-login__input clinic-login__input--password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                <input id="confirm-new-password"
                       name="confirm_password"
                       type="password"
                       autocomplete="new-password"
                       minlength="12"
                       maxlength="72"
                       placeholder="Repeat new password"
                       required>
                <button type="button"
                        class="clinic-recovery__toggle-btn"
                        data-toggle-password="confirm-new-password"
                        aria-label="Show confirm password"
                        aria-pressed="false">
                    Show
                </button>
            </div>
            <p id="confirm-password-error" class="clinic-recovery__field-error" hidden></p>
        </div>

        <div class="clinic-recovery__requirements" aria-live="polite">
            <div class="clinic-recovery__req-header">
                <span>Password requirements</span>
                <span id="reset-strength" class="clinic-recovery__strength-badge"></span>
            </div>
            <ul class="clinic-recovery__req-list">
                <li class="clinic-recovery__req-item" id="req-len">
                    <span class="clinic-recovery__req-dot" aria-hidden="true"></span>
                    <span>Minimum 12 characters</span>
                </li>
                <li class="clinic-recovery__req-item" id="req-bytes">
                    <span class="clinic-recovery__req-dot" aria-hidden="true"></span>
                    <span>Maximum 72 UTF-8 bytes</span>
                </li>
                <li class="clinic-recovery__req-item" id="req-match">
                    <span class="clinic-recovery__req-dot" aria-hidden="true"></span>
                    <span>Both passwords match</span>
                </li>
            </ul>
        </div>

        <?= renderButton([
            'text' => 'Reset Password',
            'id' => 'reset-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
            'className' => 'clinic-recovery__submit',
        ]) ?>

    </form>

    <a class="clinic-recovery__back" href="/auth/login.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="19" y1="12" x2="5" y2="12"/>
            <polyline points="12 19 5 12 12 5"/>
        </svg>
        <span>Back to Sign In</span>
    </a>

</section>

<script defer src="/assets/js/patient-feedback.js"></script>
<script>
(() => {
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.textContent = show ? 'Hide' : 'Show';
        });
    });

    const pw = document.getElementById('new-password');
    const confirmPw = document.getElementById('confirm-new-password');
    const strength = document.getElementById('reset-strength');
    const reqLen = document.getElementById('req-len');
    const reqBytes = document.getElementById('req-bytes');
    const reqMatch = document.getElementById('req-match');
    const pwErr = document.getElementById('new-password-error');
    const confirmErr = document.getElementById('confirm-password-error');
    const form = document.getElementById('reset-password-form');
    const submit = document.getElementById('reset-submit');
    let submitting = false;

    function updateState(showInlineErrors = false) {
        const val = pw?.value || '';
        const confirmVal = confirmPw?.value || '';
        const bytes = new TextEncoder().encode(val).length;
        const lenOk = val.length >= 12;
        const bytesOk = val.length > 0 && bytes <= 72;
        const matchOk = val.length > 0 && confirmVal.length > 0 && val === confirmVal;

        if (reqLen) reqLen.dataset.met = val.length === 0 ? '' : String(lenOk);
        if (reqBytes) reqBytes.dataset.met = val.length === 0 ? '' : String(bytesOk);
        if (reqMatch) reqMatch.dataset.met = confirmVal.length === 0 ? '' : String(matchOk);

        if (strength) {
            if (!val) {
                strength.textContent = '';
                strength.removeAttribute('data-level');
            } else if (!lenOk || !bytesOk) {
                strength.textContent = !bytesOk ? 'Exceeds 72 bytes' : 'Too short';
                strength.dataset.level = 'weak';
            } else {
                const classes = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^A-Za-z0-9]/].filter((r) => r.test(val)).length;
                strength.textContent = classes >= 3 ? 'Strong' : 'Fair';
                strength.dataset.level = classes >= 3 ? 'strong' : 'fair';
            }
        }

        if (pwErr) {
            const invalidPw = showInlineErrors && (!lenOk || !bytesOk);
            pwErr.hidden = !invalidPw;
            pwErr.textContent = invalidPw ? 'Use at least 12 characters and no more than 72 UTF-8 bytes.' : '';
            if (pw) {
                pw.setAttribute('aria-invalid', invalidPw ? 'true' : 'false');
            }
        }

        if (confirmErr) {
            const mismatch = (confirmVal.length > 0 || showInlineErrors) && val !== confirmVal;
            confirmErr.hidden = !mismatch;
            confirmErr.textContent = mismatch ? 'Please make sure both passwords are identical.' : '';
            if (confirmPw) {
                confirmPw.setAttribute('aria-invalid', mismatch ? 'true' : 'false');
            }
        }

        return lenOk && bytesOk && val === confirmVal;
    }

    pw?.addEventListener('input', () => updateState(false));
    confirmPw?.addEventListener('input', () => updateState(false));

    form?.addEventListener('submit', (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }
        const ok = updateState(true);
        if (!ok) {
            event.preventDefault();
            const val = pw?.value || '';
            const confirmVal = confirmPw?.value || '';
            if (val.length >= 12 && new TextEncoder().encode(val).length <= 72 && val !== confirmVal) {
                window.PatientFeedback?.showModal({
                    type: 'error',
                    title: 'Passwords Do Not Match',
                    message: 'Please make sure both passwords are identical.',
                    confirmText: 'OK',
                });
                confirmPw?.focus();
            } else {
                pw?.focus();
            }
            return;
        }
        submitting = true;
        if (submit) {
            submit.disabled = true;
            submit.innerHTML = '<span class="clinic-recovery__spinner" aria-hidden="true"></span>Resetting Password...';
        }
    });

    window.addEventListener('pageshow', () => {
        submitting = false;
        if (submit) {
            submit.disabled = false;
            submit.textContent = 'Reset Password';
        }
    });
})();
</script>

<?php
$authContent = ob_get_clean();
$authScripts = [];
require __DIR__ . '/split-layout.php';
