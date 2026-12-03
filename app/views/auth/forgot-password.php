<?php

declare(strict_types=1);

$error = $error ?? '';
$notice = $notice ?? '';
$email = $email ?? '';
$cooldownSeconds = $cooldownSeconds ?? 0;

$pageTitle = 'Forgot Password';

$brandHeadline = [
    'Recover your',
    'account access.',
];

$brandDescription = 'Request a secure single-use password reset link for your Healthcare Clinic account.';
$showBrandPoints = true;

ob_start();
?>

<link rel="stylesheet" href="/assets/css/auth-recovery.css">

<section class="clinic-login__card clinic-recovery__card" aria-labelledby="forgot-title">

    <div class="clinic-recovery__icon-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round">
            <rect width="20" height="16" x="2" y="4" rx="2"/>
            <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
        </svg>
    </div>

    <header class="clinic-recovery__intro">
        <p class="clinic-login__eyebrow">Account Recovery</p>
        <h1 id="forgot-title">Reset Your Password</h1>
        <p class="clinic-recovery__subtitle">
            Enter your registered email address and we will send you a secure password reset link.
        </p>
    </header>

    <form action="/auth/forgot-password.php"
          method="post"
          class="auth-form clinic-login__form clinic-recovery__form"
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
                       <?= $error !== '' ? 'aria-invalid="true"' : '' ?>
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
            'className' => 'clinic-recovery__submit',
            'disabled' => $cooldownSeconds > 0,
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

<script>
(() => {
    const form = document.getElementById('forgot-password-form');
    const submit = document.getElementById('forgot-submit');
    if (!form || !submit) return;
    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.innerHTML = '<span class="clinic-recovery__spinner" aria-hidden="true"></span>Sending...';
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
