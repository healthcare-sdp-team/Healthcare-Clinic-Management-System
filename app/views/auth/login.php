<?php

// Default values for the login form.
$error = $error ?? '';
$notice = $notice ?? '';
$email = $email ?? '';
$showResendVerification = $showResendVerification ?? false;
$resendCooldownSeconds = $resendCooldownSeconds ?? 0;

$passwordResetMessage = 'Your password has been updated successfully. You can now sign in using your new password.';

$patientEntry = $patientEntry ?? false;
$loginAction = $loginAction ?? '/auth/login.php';

$pageTitle = 'Sign In';

$brandHeadline = [
    'Better care,',
    'smarter management.'
];

$brandDescription = 'Connecting patients, doctors, and clinics through one seamless digital healthcare experience.';

$showBrandPoints = true;

ob_start();

?>

<section class="clinic-login__card"
         aria-labelledby="sign-in-heading">

    <header class="clinic-login__intro">

        <p class="clinic-login__eyebrow">
            Welcome back
        </p>

        <h1 id="sign-in-heading">
            Sign in to your account
        </h1>

        <p>Enter your credentials to continue.</p>

    </header>

    <form action="<?= authEscape($loginAction) ?>"
          method="post"
          class="auth-form clinic-login__form"
          id="login-form"
          data-alert-inline-loading
          novalidate>

        <!-- Password Reset Success Notification -->

        <?php if (!empty($passwordResetSuccess)): ?>

            <p class="clinic-login__notice"
               role="status"
               data-alert-feedback="success"
               data-alert-title="Password reset successful"
               data-alert-duration="3500">

                <?= authEscape($passwordResetMessage) ?>

            </p>

        <?php endif; ?>

        <!-- Information Notification -->

        <?php if ($notice !== '' && (empty($passwordResetSuccess) || $notice !== $passwordResetMessage)): ?>

            <p class="clinic-login__notice"
               data-alert-feedback="info"
               data-alert-title="Sign-in information"
               data-alert-duration="3500"
               role="status"
               aria-live="polite">

                <?= authEscape($notice) ?>

            </p>

        <?php endif; ?>

        <!-- Login Error Notification -->

        <?php if ($error !== ''): ?>

            <p class="clinic-login__error"
               data-alert-feedback="error"
               data-alert-title="Login Failed!"
               data-alert-duration="3500"
               role="alert"
               aria-live="polite">

                <?= authEscape($error) ?>

            </p>

        <?php endif; ?>

        <!-- CSRF Protection -->

        <input type="hidden"
               name="csrf"
               value="<?= authEscape(AuthService::csrf()) ?>">

        <!-- Email Address -->

        <div class="clinic-login__field">

            <label for="email">
                Email address
            </label>

            <div class="clinic-login__input">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.6"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <rect x="3" y="5"
                          width="18" height="14"
                          rx="2"/>

                    <path d="m3 7 9 6 9-6"/>

                </svg>

                <input id="email"
                       name="email"
                       type="email"
                       autocomplete="username"
                       inputmode="email"
                       maxlength="254"
                       placeholder="you@example.com"
                       required
                       value="<?= authEscape($email) ?>">

            </div>

        </div>

        <!-- Password -->

        <div class="clinic-login__field">

            <div class="clinic-login__label-row">

                <label for="password">
                    Password
                </label>

                <?php if (!$patientEntry): ?>

                    <a class="clinic-login__link"
                       href="/auth/forgot-password.php">

                        Forgot password?

                    </a>

                <?php endif; ?>

            </div>

            <div class="clinic-login__input clinic-login__input--password">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.6"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <rect x="4" y="10"
                          width="16" height="11"
                          rx="2"/>

                    <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>

                </svg>

                <input id="password"
                       name="password"
                       type="password"
                       autocomplete="current-password"
                       maxlength="1024"
                       placeholder="Your password"
                       required
                       aria-describedby="password-toggle">

                <button type="button"
                        id="password-toggle"
                        class="clinic-login__toggle"
                        aria-label="Show password"
                        aria-pressed="false"
                        aria-controls="password">

                    <svg class="clinic-login__toggle-icon clinic-login__toggle-icon--show"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.6"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>

                        <circle cx="12" cy="12" r="3"/>

                    </svg>

                    <svg class="clinic-login__toggle-icon clinic-login__toggle-icon--hide"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.6"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="M3 3l18 18"/>

                        <path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.7 17.7 0 0 1-3.2 4"/>

                        <path d="M6.6 6.6A17.7 17.7 0 0 0 2 12s3.5 7 10 7a10.4 10.4 0 0 0 4.3-.9"/>

                        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>

                    </svg>

                </button>

            </div>

        </div>

        <!-- Sign In Button -->

        <?= renderButton([
            'text' => 'Sign In',
            'id' => 'login-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
            'className' => 'clinic-login__submit',
            'hover' => false,
        ]) ?>

    </form>

    <!-- Resend Verification Email Form -->

    <?php if (!$patientEntry): ?>

        <form action="/auth/login.php"
              method="post"
              class="clinic-login__resend"
              id="resend-verification-form"
              data-alert-inline-loading
              <?= $showResendVerification ? '' : 'hidden' ?>
              data-cooldown="<?= (int) $resendCooldownSeconds ?>">

            <input type="hidden"
                   name="csrf"
                   value="<?= authEscape(AuthService::csrf()) ?>">

            <input type="hidden"
                   name="action"
                   value="resend_verification">

            <input type="hidden"
                   name="email"
                   value="<?= authEscape($email) ?>">

            <?= renderButton([
                'text' => 'Resend Verification Email',
                'id' => 'resend-verification-btn',
                'type' => 'submit',
                'variant' => 'outline',
                'size' => 'medium',
                'fullWidth' => true,
                'disabled' => $resendCooldownSeconds > 0,
            ]) ?>

            <p id="resend-cooldown-text"
               class="clinic-login__resend-status"
               aria-live="polite">

                <?php if ($resendCooldownSeconds > 0): ?>

                    You can request another email in <?= (int) $resendCooldownSeconds ?>s.

                <?php endif; ?>

            </p>

        </form>

    <?php endif; ?>

    <!-- Patient Registration Link -->

    <p style="text-align: center; margin-top: 1.25rem;">

        Don't have an account?

        <a class="clinic-login__link"
           href="/auth/register.php">

            Register as a Patient

        </a>

    </p>

    <!-- Security Information -->

    <p class="clinic-login__security">

        <svg viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.7"
             stroke-linecap="round"
             stroke-linejoin="round"
             aria-hidden="true">

            <path d="M12 22s7-3 7-10V5l-7-3-7 3v7c0 7 7 10 7 10Z"/>

            <path d="m9 12 2 2 4-4"/>

        </svg>

        Secure sign-in for authorized users.

    </p>

</section>

<?php

// Load shared SweetAlert2 assets for all login roles.
require __DIR__ . '/../alert-assets.php';

$authContent = ob_get_clean();

require __DIR__ . '/split-layout.php';