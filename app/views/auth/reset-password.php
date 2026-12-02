<?php

declare(strict_types=1);

$error = $error ?? '';
$pageTitle = 'Reset Password';

ob_start();
?>

<section class="clinic-login" aria-labelledby="reset-title">

    <header class="clinic-login__header">
        <p class="clinic-login__eyebrow">Account Recovery</p>
        <h2 id="reset-title">Choose a new password</h2>
        <p class="clinic-login__subtitle">
            Use at least 12 characters and no more than 72 UTF-8 bytes.
        </p>
    </header>

    <form action="/auth/reset-password.php"
          method="post"
          class="clinic-login__form"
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
                        class="clinic-login__toggle"
                        data-toggle-password="new-password"
                        aria-label="Show new password"
                        aria-pressed="false">
                    Show
                </button>
            </div>
            <p id="reset-strength" class="clinic-login__resend-status" style="text-align:left;margin-top:.35rem;" aria-live="polite"></p>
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
                        class="clinic-login__toggle"
                        data-toggle-password="confirm-new-password"
                        aria-label="Show confirm password"
                        aria-pressed="false">
                    Show
                </button>
            </div>
        </div>

        <?= renderButton([
            'text' => 'Reset Password',
            'id' => 'reset-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
        ]) ?>

    </form>

    <p style="text-align: center; margin-top: 1.25rem;">
        <a class="clinic-login__link" href="/auth/login.php">Back to Sign In</a>
    </p>

</section>

<script>
(() => {
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.textContent = show ? 'Hide' : 'Show';
        });
    });

    const pw = document.getElementById('new-password');
    const confirmPw = document.getElementById('confirm-new-password');
    const strength = document.getElementById('reset-strength');
    const form = document.getElementById('reset-password-form');
    const submit = document.getElementById('reset-submit');

    function updateStrength() {
        if (!pw || !strength) return;
        const val = pw.value || '';
        const bytes = new TextEncoder().encode(val).length;
        if (!val) {
            strength.textContent = '';
        } else if (val.length < 12) {
            strength.textContent = `Too short (${val.length}/12 characters minimum)`;
        } else if (bytes > 72) {
            strength.textContent = `Exceeds 72-byte limit (${bytes} bytes)`;
        } else {
            const classes = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^A-Za-z0-9]/].filter((r) => r.test(val)).length;
            strength.textContent = classes >= 3 ? 'Strength: Strong' : 'Strength: Fair (mix case, numbers, or symbols)';
        }
        if (confirmPw) {
            confirmPw.setCustomValidity(confirmPw.value && confirmPw.value !== val ? 'Passwords do not match.' : '');
        }
    }

    pw?.addEventListener('input', updateStrength);
    confirmPw?.addEventListener('input', updateStrength);
    form?.addEventListener('submit', (event) => {
        updateStrength();
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }
        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Resetting...';
        }
    });
})();
</script>

<?php
$authContent = ob_get_clean();
$authScripts = [];
require __DIR__ . '/split-layout.php';
