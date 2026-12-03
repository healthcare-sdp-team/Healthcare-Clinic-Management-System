<?php

/** @var string $error */
/** @var string $errorTitle */
/** @var string $success */
/** @var string $step */
/** @var string $flowType */

$flowType = $flowType ?? '';
$isRecovery = $flowType === 'recovery';

$pageTitle = $isRecovery ? 'Password Recovery' : 'Email Verification';

$brandHeadline = $isRecovery
    ? ['Reset your', 'account password.']
    : ['Verify your', 'email address.'];

$brandDescription = $isRecovery
    ? 'Confirm your password reset request to choose a new password.'
    : 'Confirm your email address to activate your patient registration.';

$showBrandPoints = true;
$isRegistrationPage = true;

$error = $error ?? '';
$errorTitle = $errorTitle ?? '';
$success = $success ?? '';
$step = $step ?? 'error';

ob_start();
?>

<?php if ($isRecovery): ?>
<link rel="stylesheet" href="/assets/css/auth-recovery.css">
<?php endif; ?>

<section class="clinic-login__card <?= $isRecovery ? 'clinic-recovery__card' : 'registration-card' ?>" aria-labelledby="callback-heading">

    <?php if ($isRecovery): ?>
        <div class="clinic-recovery__icon-badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
        </div>
    <?php endif; ?>

    <header class="<?= $isRecovery ? 'clinic-recovery__intro' : 'clinic-login__intro' ?>">
        <p class="clinic-login__eyebrow"><?= $isRecovery ? 'Account Recovery' : 'Patient Registration' ?></p>
        <h1 id="callback-heading"><?= $isRecovery ? 'Password Recovery' : 'Email Verification' ?></h1>
        <p class="<?= $isRecovery ? 'clinic-recovery__subtitle' : '' ?>"><?= $isRecovery ? 'Confirm your password reset request below.' : 'Complete your email confirmation below.' ?></p>
    </header>

    <?php if ($error !== ''): ?>

        <div class="clinic-login__error" role="alert">
            <?php if ($errorTitle !== ''): ?>
                <strong><?= authEscape($errorTitle) ?></strong><br>
            <?php endif; ?>
            <?= authEscape($error) ?>
        </div>

        <p class="registration-login-link">
            <?php if ($isRecovery): ?>
                <a class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md" href="/auth/forgot-password.php">Request New Link</a>
                <a class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md" href="/auth/login.php" style="margin-left:.5rem;">Back to Login</a>
            <?php else: ?>
                <a class="clinic-login__link" href="/auth/login.php">Sign In</a>
                &middot;
                <a class="clinic-login__link" href="/auth/register.php">Back to Registration</a>
            <?php endif; ?>
        </p>

    <?php elseif ($step === 'confirm'): ?>

        <form action="/auth/callback.php" method="post" class="auth-form clinic-login__form registration-form" id="confirm-verification-form">
            <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">
            <p class="registration-hint">
                <?= $isRecovery
                    ? 'Click the button below to verify your reset link and set a new password.'
                    : 'Click the button below to confirm your email address. After confirmation, you will sign in with your password.' ?>
            </p>
            <?= renderButton([
                'text' => $isRecovery ? 'Confirm Password Reset' : 'Confirm Email Verification',
                'id' => 'confirm-verification-submit',
                'type' => 'submit',
                'variant' => 'primary',
                'size' => 'large',
                'fullWidth' => true,
                'className' => 'clinic-login__submit',
                'hover' => false,
            ]) ?>
        </form>

    <?php elseif ($step === 'success'): ?>

        <p class="registration-success" role="status">
            <?= authEscape($success) ?>
        </p>

        <p class="registration-login-link">
            <a class="clinic-login__link" href="/auth/login.php">Continue to Sign In</a>
        </p>

    <?php endif; ?>

</section>

<?php
$authContent = ob_get_clean();
require __DIR__ . '/split-layout.php';
