
<?php

/** @var array<string, string> $values */
/** @var string $error */
/** @var string $success */

$pageTitle = 'Patient Registration';

$brandHeadline = [
    'Better care,',
    'healthier lives.'
];

$brandDescription = 'Create your patient account and access healthcare services in one place.';

$showBrandPoints = true;
$isRegistrationPage = true;

// Initialize messages if they are not provided.
$error = $error ?? '';
$success = $success ?? '';

// Initialize registration form values.
$values = $values ?? [];

$values = array_merge([
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'preferred_clinic_id' => '',
    'preferred_service_id' => '',
    'appointment_reminders_enabled' => '1',
    'reminder_lead_hours' => (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS,
], is_array($values) ? $values : []);

ob_start();

?>

<section class="clinic-login__card registration-card"
         aria-labelledby="register-heading">

    <header class="clinic-login__intro">

        <p class="clinic-login__eyebrow">
            Patient Registration
        </p>

        <h1 id="register-heading">
            Create your account
        </h1>

        <p>Enter your details to get started.</p>

    </header>

    <form action="/auth/register.php"
          method="post"
          class="auth-form clinic-login__form registration-form"
          id="register-form">

        <?php if ($error !== ''): ?>

            <p class="clinic-login__error" role="alert">
                <?= authEscape($error) ?>
            </p>

        <?php endif; ?>

        <?php if ($success !== ''): ?>

            <p class="registration-success" role="status">
                <?= authEscape($success) ?>
            </p>

        <?php endif; ?>

        <input type="hidden"
               name="csrf"
               value="<?= authEscape(AuthService::csrf()) ?>">

        <!-- Full Name -->

        <div class="clinic-login__field">

            <label for="full_name">Full Name</label>

            <input type="text"
                   id="full_name"
                   name="full_name"
                   placeholder="Enter your full name"
                   autocomplete="name"
                   maxlength="100"
                   value="<?= authEscape($values['full_name']) ?>"
                   required>

        </div>

        <!-- Date of Birth and Gender -->

        <div class="registration-row">

            <div class="clinic-login__field">

                <label for="date_of_birth">
                    Date of Birth
                </label>

                <input type="date"
                       id="date_of_birth"
                       name="date_of_birth"
                       max="<?= date('Y-m-d') ?>"
                       value="<?= authEscape($values['date_of_birth']) ?>"
                       required>

            </div>

            <div class="clinic-login__field">

                <label for="gender">Gender</label>

                <select id="gender"
                        name="gender"
                        required>

                    <option value="">Select gender</option>

                    <?php foreach (['Male', 'Female', 'Other'] as $gender): ?>

                        <option value="<?= authEscape($gender) ?>"
                            <?= $values['gender'] === $gender ? 'selected' : '' ?>>

                            <?= authEscape($gender) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

        </div>

        <!-- Phone Number -->

        <div class="clinic-login__field">

            <label for="phone">Phone Number</label>

            <input type="tel"
                   id="phone"
                   name="phone"
                   autocomplete="tel"
                   placeholder="0771234567"
                   maxlength="16"
                   pattern="\+?[0-9]{9,15}"
                   value="<?= authEscape($values['phone']) ?>"
                   required>

        </div>

        <!-- Email Address -->

        <div class="clinic-login__field">

            <label for="email">Email Address</label>

            <input type="email"
                   id="email"
                   name="email"
                   autocomplete="email"
                   maxlength="254"
                   placeholder="you@example.com"
                   value="<?= authEscape($values['email']) ?>"
                   required>

        </div>

        <!-- Address -->

        <div class="clinic-login__field">

            <label for="address">
                Address (Optional)
            </label>

            <textarea id="address"
                      name="address"
                      autocomplete="street-address"
                      maxlength="500"
                      rows="2"
                      placeholder="Enter your address"><?= authEscape($values['address']) ?></textarea>

        </div>

        <?php require __DIR__ . '/registration-preferences-fields.php'; ?>

        <!-- Password -->

        <div class="clinic-login__field">

            <label for="register-password">Password</label>

            <div class="registration-password">

                <input type="password"
                       id="register-password"
                       name="password"
                       autocomplete="new-password"
                       placeholder="Create a password"
                       minlength="12"
                       required>

                <button type="button"
                        class="registration-toggle"
                        data-toggle-password="register-password"
                        aria-controls="register-password"
                        aria-pressed="false">
                    Show
                </button>

            </div>

            <div class="registration-strength">

                <meter id="register-strength"
                       min="0"
                       max="4"
                       value="0">
                </meter>

                <small id="register-strength-label">
                    Not entered
                </small>

            </div>

            <small class="registration-hint">
                Use at least 12 characters and no more than 72 UTF-8 bytes.
            </small>

        </div>

        <!-- Confirm Password -->

        <div class="clinic-login__field">

            <label for="confirm-password">
                Confirm Password
            </label>

            <div class="registration-password">

                <input type="password"
                       id="confirm-password"
                       name="confirm_password"
                       autocomplete="new-password"
                       placeholder="Confirm your password"
                       required>

                <button type="button"
                        class="registration-toggle"
                        data-toggle-password="confirm-password"
                        aria-controls="confirm-password"
                        aria-pressed="false">
                    Show
                </button>

            </div>

            <small id="password-match-message"
                   aria-live="polite">
            </small>

        </div>

        <?= renderButton([
            'text' => 'Create Account',
            'id' => 'register-submit',
            'type' => 'submit',
            'variant' => 'primary',
            'size' => 'large',
            'fullWidth' => true,
            'className' => 'clinic-login__submit',
            'hover' => false
        ]) ?>

    </form>

    <p class="registration-login-link">

        Already have an account?

        <a class="clinic-login__link"
           href="<?= authEscape(AuthService::PATIENT_LOGIN) ?>">
            Sign In
        </a>

    </p>

    <p class="clinic-login__security">
        Your registration details are used only to create and manage your patient account.
    </p>

</section>

<?php

$authContent = ob_get_clean();

require __DIR__ . '/split-layout.php';
