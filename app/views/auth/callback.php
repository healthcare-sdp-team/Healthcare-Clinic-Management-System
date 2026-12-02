<?php

/** @var string $error */
/** @var string $success */
/** @var string $step */

$pageTitle = 'Email Verification';

$brandHeadline = [
    'Verify your',
    'email address.'
];

$brandDescription = 'Confirm your email address to activate your patient registration.';

$showBrandPoints = true;
$isRegistrationPage = true;

$error = $error ?? '';
$success = $success ?? '';
$step = $step ?? 'error';

ob_start();
?>

<section class="clinic-login__card registration-card" aria-labelledby="callback-heading">

    <header class="clinic-login__intro">
        <p class="clinic-login__eyebrow">Patient Registration</p>
        <h1 id="callback-heading">Email Verification</h1>
        <p>Complete your email confirmation below.</p>
    </header>

    <?php if ($error !== ''): ?>

        <div class="clinic-login__error" role="alert">
            <?= authEscape($error) ?>
        </div>

        <p class="registration-login-link">
            <a class="clinic-login__link" href="/auth/login.php">Sign In</a>
            &middot;
            <a class="clinic-login__link" href="/auth/register.php">Back to Registration</a>
        </p>

    <?php elseif ($step === 'confirm'): ?>

        <form action="/auth/callback.php" method="post" class="auth-form clinic-login__form registration-form" id="confirm-verification-form">
            <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">
            <p class="registration-hint">Click the button below to confirm your email address. After confirmation, you will sign in with your password.</p>
            <?= renderButton([
                'text' => 'Confirm Email Verification',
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
