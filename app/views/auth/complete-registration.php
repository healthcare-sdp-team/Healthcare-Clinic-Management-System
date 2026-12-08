<?php

/** @var array<string, string> $values */
/** @var string $error */

$pageTitle = 'Complete Patient Registration';

$brandHeadline = [
    'Complete your',
    'patient profile.'
];

$brandDescription = 'Finish setting up your patient profile to access your healthcare dashboard.';

$showBrandPoints = true;
$isRegistrationPage = true;

$error = $error ?? '';
$values = array_merge([
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'phone' => '',
    'address' => '',
    'preferred_clinic_id' => '',
    'preferred_service_id' => '',
    'appointment_reminders_enabled' => '1',
    'reminder_lead_hours' => (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS,
], is_array($values ?? null) ? $values : []);

ob_start();
?>

<section class="clinic-login__card registration-card" aria-labelledby="complete-reg-heading">

    <header class="clinic-login__intro">
        <p class="clinic-login__eyebrow">Patient Registration Recovery</p>
        <h1 id="complete-reg-heading">Complete your profile</h1>
        <p>Your email is verified. Enter your profile details to finish setting up your account.</p>
    </header>

    <?php if ($error !== ''): ?>
        <p class="clinic-login__error" role="alert">
            <?= authEscape($error) ?>
        </p>
    <?php endif; ?>

    <form action="/auth/complete-registration.php" method="post" class="auth-form clinic-login__form registration-form" id="complete-registration-form">
        <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">

        <div class="clinic-login__field">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" name="full_name" placeholder="Enter your full name" autocomplete="name" maxlength="100" value="<?= authEscape($values['full_name']) ?>" required>
        </div>

        <div class="registration-row">
            <div class="clinic-login__field">
                <label for="date_of_birth">Date of Birth</label>
                <input type="date" id="date_of_birth" name="date_of_birth" max="<?= date('Y-m-d') ?>" value="<?= authEscape($values['date_of_birth']) ?>" required>
            </div>

            <div class="clinic-login__field">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="">Select gender</option>
                    <?php foreach (['Male', 'Female', 'Other'] as $gender): ?>
                        <option value="<?= authEscape($gender) ?>" <?= $values['gender'] === $gender ? 'selected' : '' ?>>
                            <?= authEscape($gender) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="clinic-login__field">
            <label for="phone">Phone Number</label>
            <input type="tel" id="phone" name="phone" autocomplete="tel" placeholder="0771234567" maxlength="16" pattern="\+?[0-9]{9,15}" value="<?= authEscape($values['phone']) ?>" required>
        </div>

        <div class="clinic-login__field">
            <label for="address">Address (Optional)</label>
            <textarea id="address" name="address" autocomplete="street-address" maxlength="500" rows="2" placeholder="Enter your address"><?= authEscape($values['address']) ?></textarea>
        </div>

        <?php require __DIR__ . '/registration-preferences-fields.php'; ?>

        <?= renderButton([
            'text' => 'Complete Registration',
            'id' => 'complete-reg-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
            'className' => 'clinic-login__submit',
            'hover' => false,
        ]) ?>
    </form>

    <p class="registration-login-link">
        <a class="clinic-login__link" href="/auth/complete-registration.php?cancel=1">Cancel and return to Sign In</a>
    </p>

</section>

<?php
$authContent = ob_get_clean();
require __DIR__ . '/split-layout.php';
