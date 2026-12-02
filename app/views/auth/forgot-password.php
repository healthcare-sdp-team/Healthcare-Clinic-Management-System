<?php

declare(strict_types=1);

$error = $error ?? '';
$notice = $notice ?? '';
$email = $email ?? '';
$cooldownSeconds = $cooldownSeconds ?? 0;

$pageTitle = 'Forgot Password';

ob_start();
?>

<section class="clinic-login" aria-labelledby="forgot-title">

    <header class="clinic-login__header">
        <p class="clinic-login__eyebrow">Account Recovery</p>
        <h2 id="forgot-title">Reset your password</h2>
        <p class="clinic-login__subtitle">
            Enter your registered email address and we will send you a secure password reset link.
        </p>
    </header>

    <form action="/auth/forgot-password.php"
          method="post"
          class="clinic-login__form"
          id="forgot-password-form"
          novalidate>

        <?php if ($notice !== ''): ?>
            <p class="clinic-login__notice" role="status" aria-live="polite">
                <?= authEscape($notice) ?>
            </p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <p class="clinic-login__error" id="forgot-error" role="alert" tabindex="-1">
                <?= authEscape($error) ?>
            </p>
        <?php endif; ?>

        <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">

        <div class="clinic-login__field">
            <label for="forgot-email">Email address</label>
            <div class="clinic-login__input">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect width="20" height="16" x="2" y="4" rx="2"/>
                    <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                </svg>
                <input id="forgot-email"
                       name="email"
                       type="email"
                       value="<?= authEscape($email) ?>"
                       autocomplete="email"
                       inputmode="email"
                       maxlength="254"
                       placeholder="name@clinic.lk"
                       required>
            </div>
        </div>

        <?= renderButton([
            'text' => $cooldownSeconds > 0 ? "Please wait ({$cooldownSeconds}s)" : 'Send Reset Link',
            'id' => 'forgot-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
            'disabled' => $cooldownSeconds > 0,
        ]) ?>

    </form>

    <p style="text-align: center; margin-top: 1.25rem;">
        <a class="clinic-login__link" href="/auth/login.php">Back to Sign In</a>
    </p>

</section>

<script>
(() => {
    const form = document.getElementById('forgot-password-form');
    const submit = document.getElementById('forgot-submit');
    if (!form || !submit) return;
    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.textContent = 'Sending...';
    });
    window.addEventListener('pageshow', () => {
        if (!<?= $cooldownSeconds > 0 ? 'true' : 'false' ?>) {
            submit.disabled = false;
            submit.textContent = 'Send Reset Link';
        }
    });
})();
</script>

<?php
$authContent = ob_get_clean();
$authScripts = [];
require __DIR__ . '/split-layout.php';
