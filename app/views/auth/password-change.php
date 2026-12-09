<?php

$pageTitle = 'Set your new password';
$brandHeadline = ['Your Security.', 'Our Priority.'];
$brandDescription = 'Protect your account and keep healthcare information safe from the very first login.';
$showBrandPoints = false;
$fields = [
    'current_password' => ['Current temporary password', 'current-password'],
    'new_password'     => ['New password', 'new-password'],
    'confirm_password' => ['Confirm new password', 'new-password'],
];
ob_start();
?>
<section class="clinic-login__card" aria-labelledby="password-setup-heading">
    <header class="clinic-login__intro">
        <span class="clinic-login__mark clinic-login__mark--soft" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                <rect x="5" y="10" width="14" height="11" rx="2"/>
                <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/>
            </svg>
        </span>
        <p class="clinic-login__eyebrow">First Login Security Setup</p>
        <h1 id="password-setup-heading">Set your new password</h1>
        <p>For your security, please change your temporary password before accessing your account.</p>
    </header>

    <form class="auth-form clinic-login__form password-setup" method="post"
          action="/auth/password-required.php" id="password-setup"
          data-alert-inline-loading
          data-max-bytes="<?= AuthService::NEW_PASSWORD_MAX_BYTES ?>">
        <?php if ($error !== ''): ?>
            <p id="password-setup-error" class="clinic-login__error" role="alert" tabindex="-1"
               data-alert-feedback="error" data-alert-title="Unable to update password"
               data-alert-duration="3500"><?= authEscape($error) ?></p>
        <?php endif; ?>
        <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">

        <?php foreach ($fields as $name => [$label, $autocomplete]): ?>
            <div class="clinic-login__field">
                <label for="<?= $name ?>"><?= $label ?></label>
                <div class="clinic-login__input clinic-login__input--password">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="4" y="10" width="16" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                    </svg>
                    <input type="password" id="<?= $name ?>" name="<?= $name ?>" required
                           autocomplete="<?= $autocomplete ?>"
                           <?= $name === 'new_password' ? 'aria-describedby="password-guidance password-requirements password-setup-validation"' : '' ?>
                           <?= $name === 'confirm_password' ? 'aria-describedby="password-setup-validation"' : '' ?>>
                    <button type="button" class="clinic-login__toggle" data-password-toggle="<?= $name ?>" hidden
                            aria-controls="<?= $name ?>" aria-label="Show <?= strtolower($label) ?>"
                            aria-pressed="false" data-password-label="<?= strtolower($label) ?>">
                        <svg class="clinic-login__toggle-icon clinic-login__toggle-icon--show"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                        <svg class="clinic-login__toggle-icon clinic-login__toggle-icon--hide"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 3l18 18"/>
                            <path d="M10.6 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.7 17.7 0 0 1-3.2 4"/>
                            <path d="M6.6 6.6A17.7 17.7 0 0 0 2 12s3.5 7 10 7a10.4 10.4 0 0 0 4.3-.9"/>
                            <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
                        </svg>
                    </button>
                </div>

                <?php if ($name === 'new_password'): ?>
                    <div class="password-setup__guidance">
                        <p id="password-guidance">Use at least 12 characters and at most 72 UTF-8 bytes. A mix of uppercase and lowercase letters, numbers and symbols can make your password stronger.</p>

                        <div class="password-setup__strength" hidden>
                            <label for="password-strength">Password strength <span id="password-strength-label">Not entered</span></label>
                            <meter id="password-strength" min="0" max="4" value="0"></meter>
                        </div>

                        <ul id="password-requirements">
                            <li data-password-rule="length"><span aria-hidden="true">○</span> At least 12 characters</li>
                            <li data-password-rule="different"><span aria-hidden="true">○</span> Different from your current password</li>
                            <li data-password-rule="matches"><span aria-hidden="true">○</span> Password confirmation matches</li>
                        </ul>

                        <p id="password-setup-validation" class="auth-error" role="status" hidden></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?= renderButton([
            'text'      => 'Update Password & Continue',
            'id'        => 'password-setup-submit',
            'type'      => 'submit',
            'variant'   => 'primary',
            'size'      => 'large',
            'fullWidth' => true,
            'className' => 'clinic-login__submit',
            'hover'     => false,
        ]) ?>
    </form>

    <div class="password-setup__logout"><?php authLogoutForm(); ?></div>
</section>
<?php
require __DIR__ . '/../alert-assets.php';
$authContent = ob_get_clean();
require __DIR__ . '/split-layout.php';
