<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('patient');
$profileUrl = '/patient/profile.php';
$previewStates = [
    'complete' => 'Complete profile',
    'incomplete' => 'Incomplete profile',
    'edit' => 'Edit profile',
    'validation' => 'Validation errors',
    'success' => 'Simulated update success',
    'unlinked' => 'Profile not linked',
    'error' => 'Load error',
];
$previewInput = $_GET['ui_preview'] ?? null;
$previewState = PHP_SAPI === 'cli-server'
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && getenv('CLINIC_PATIENT_UI_PREVIEW') === '1'
    && is_string($previewInput)
    && isset($previewStates[$previewInput])
        ? $previewInput
        : null;


$editEnabled = PatientService::profileEditingEnabled();
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$editing = false;
$editValues = [];
$editErrors = [];
$editExpected = [];
$editToken = null;
$editMessage = null;

if ($isPost) {
    if (array_key_exists('ui_preview', $_GET) || array_key_exists('ui_preview', $_POST)) {
        http_response_code(400);
        exit('Profile previews cannot be saved.');
    }
    if (!$editEnabled) {
        http_response_code(403);
        exit('Profile editing is unavailable.');
    }

    AuthService::verifyCsrf();
    $form = $_SESSION['patient_profile_edit'] ?? null;
    $token = $_POST['edit_token'] ?? null;
    if (($form['account'] ?? null) !== $account['id']
        || !is_string($token) || !hash_equals($form['token'], $token)) {
        $_SESSION['patient_profile_feedback'] = 'replayed';
        header('Location: ' . $profileUrl, true, 303);
        exit;
    }
    unset($_SESSION['patient_profile_edit']);

    $patch = array_diff_key($_POST, ['csrf' => true, 'edit_token' => true]);
    $result = (new PatientService($account))->updateProfile($patch, $form['expected']);
    if ($result['status'] === 'validation' && isset($result['errors'])) {
        $editing = true;
        $editExpected = $form['expected'];
        $editErrors = $result['errors'];
        $editValues = $form['fields'];
        foreach (PatientService::PROFILE_EDIT_FIELDS as $field) {
            if (array_key_exists($field, $patch) && is_string($patch[$field])
                && mb_check_encoding($patch[$field], 'UTF-8')) {
                $editValues[$field] = $patch[$field];
            }
        }
        http_response_code(422);
    } else {
        $_SESSION['patient_profile_feedback'] = $result['status'];
        header('Location: ' . $profileUrl, true, 303);
        exit;
    }
}

if (!$isPost && $previewState === null && $editEnabled) {
    $feedback = $_SESSION['patient_profile_feedback'] ?? null;
    unset($_SESSION['patient_profile_feedback']);
    $editMessage = match ($feedback) {
        'updated' => 'Profile saved.',
        'unchanged' => 'No profile changes to save.',
        'validation' => 'The profile service rejected the requested changes.',
        'unauthorized' => 'This profile change was not authorized.',
        'profile_unavailable' => 'The linked profile is unavailable.',
        'stale' => 'This profile changed while you were editing. Open Edit Profile again to review its latest values.',
        'backend_unavailable' => 'The profile service is unavailable. No change was saved.',
        'uncertain' => 'The result could not be confirmed. Review the displayed profile before trying again.',
        'malformed' => 'The profile service returned an unexpected response. Review the displayed profile before trying again.',
        'replayed' => 'This form was already submitted or has expired. Open Edit Profile again.',
        default => null,
    };
    if ($editMessage !== null) {
        $flashType = match ($feedback) {
            'updated' => 'success',
            'unchanged' => 'info',
            'stale', 'uncertain', 'replayed' => 'warning',
            default => 'error',
        };
        $flashTitle = match ($feedback) {
            'updated' => 'Profile Saved',
            'unchanged' => 'No Changes Detected',
            'stale' => 'Profile Changed',
            'uncertain' => 'Verification Needed',
            default => 'Profile Update Failed',
        };
        PatientFlash::push($account['id'], $flashType, $flashTitle, $editMessage);
    }
}


$profile = null;
$loadError = $previewState === 'error';
$email = null;
$accountStatus = null;

if ($previewState === null) {
    $email = $account['email'] ?? null;
    $accountStatus = $account['status'] === 'active' ? 'Active' : null;
    try {
        $patientService = new PatientService($account);
        $patientService->prefetch(['profile_personal', 'unread_count']);
        $profile = $patientService->getProfile(includePersonalDetails: true);
    } catch (RuntimeException $error) {
        error_log('[patient_profile] Unable to load patient profile.');
        $loadError = true;
        http_response_code(503);
    }
} elseif (!$loadError && $previewState !== 'unlinked') {
    $profile = ['full_name' => 'Alex Example', 'patient_code' => 'SAMPLE-PAT-001'];
    $accountStatus = 'Active';
    if ($previewState !== 'incomplete') {
        $email = 'alex@example.test';
        $profile += [
            'date_of_birth' => '1994-04-18',
            'gender' => 'Other',
            'contact_number' => '+94 00 000 0000',
            'address' => '10 Example Lane, Sample Town',
        ];
    }
}


if (!$isPost && $editEnabled && $previewState === null && $profile !== null && ($_GET['edit'] ?? null) === '1') {
    try {
        $editExpected = PatientService::getProfileEditSnapshot($profile);
        $editValues = $editExpected;
        $editing = true;
    } catch (RuntimeException) {
        $editMessage = 'The profile editor could not be loaded.';
    }
}
if (!$isPost && !$editing && $previewState === null) {
    unset($_SESSION['patient_profile_edit']);
}
if ($editing && $profile !== null) {
    $editToken = bin2hex(random_bytes(32));
    $_SESSION['patient_profile_edit'] = [
        'account' => $account['id'],
        'token' => $editToken,
        'expected' => $editExpected,
        'fields' => $editValues,
    ];
}


$patientName = $profile['full_name'] ?? 'Patient';
$birthDate = $profile['date_of_birth'] ?? null;
$displayBirthDate = null;
if (is_string($birthDate) && $birthDate !== '') {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate, new DateTimeZone('Asia/Colombo'));
    if ($date !== false && $date->format('Y-m-d') === $birthDate) {
        $displayBirthDate = $date->format('d M Y');
    }
}
$nameParts = preg_split('/\s+/u', trim($patientName), 3, PREG_SPLIT_NO_EMPTY) ?: [];
$initials = mb_strtoupper(implode('', array_map(
    static fn(string $part): string => mb_substr($part, 0, 1),
    array_slice($nameParts, 0, 2)
)));

$profileSections = [
    'Personal Information' => [
        ['Full name', $profile['full_name'] ?? null],
        ['Date of birth', $displayBirthDate],
        ['Gender', $profile['gender'] ?? null],
    ],
    'Contact Information' => [
        ['Email address', $email],
        ['Contact number', $profile['contact_number'] ?? null],
        ['Residential address', $profile['address'] ?? null],
    ],
    'Account Information' => [
        ['Account role', 'Patient'],
        ['Account status', $accountStatus],
    ],
];


ob_start();
?>
<div class="patient-dashboard">
    <?php if ($editMessage !== null): ?>
        <p class="reschedule-feedback" role="status"><?= dashboardEscape($editMessage) ?></p>
    <?php endif; ?>

    <?php if ($previewState !== null): ?>
        <section class="appointment-detail-action-panel" aria-labelledby="profile-preview-title">
            <div>
                <h2 id="profile-preview-title">Development preview</h2>
                <p>Fictional profile information for layout testing. No profile changes are saved.</p>
            </div>
            <nav class="appointment-detail-action-buttons" aria-label="Profile preview states">
                <?php foreach ($previewStates as $state => $label): ?>
                    <a href="<?= dashboardEscape($profileUrl . '?ui_preview=' . rawurlencode($state)) ?>"
                       class="ui-btn ui-btn--<?= $state === $previewState ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
                       <?= $state === $previewState ? 'aria-current="page"' : '' ?>><?= dashboardEscape($label) ?></a>
                <?php endforeach; ?>
                <a href="<?= dashboardEscape($profileUrl) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">Exit preview</a>
            </nav>
        </section>
    <?php endif; ?>

    <?php if ($profile === null): ?>
        <section class="appointment-empty" <?= $loadError ? 'role="alert"' : '' ?>>
            <i data-lucide="user-round" aria-hidden="true"></i>
            <h2><?= $loadError ? 'Profile could not be loaded' : 'No linked patient profile' ?></h2>
            <p><?= $loadError ? 'Please try again later.' : 'Contact the clinic to verify your patient registration.' ?></p>
            <?php if ($loadError): ?>
                <a href="<?= dashboardEscape($profileUrl . ($previewState === 'error' ? '?ui_preview=error' : '')) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <?= $previewState === 'error' ? 'Reload preview' : 'Try Again' ?>
                </a>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <?php if ($previewState === 'success'): ?>
            <section class="reschedule-feedback reschedule-feedback--success" role="status">
                <strong>Simulated update success</strong>
                <p>This message previews a successful outcome. No profile was updated.</p>
            </section>
        <?php endif; ?>

        <section class="appointment-detail-hero" aria-labelledby="patient-profile-name">
            <div class="appointment-detail-identity">
                <span class="appointment-doctor-icon" aria-hidden="true"><?= dashboardEscape($initials ?: 'P') ?></span>
                <div class="patient-profile-identity">
                    <p class="appointment-detail-label">Patient Profile</p>
                    <h2 id="patient-profile-name"><?= dashboardEscape($patientName) ?></h2>
                    <p class="appointment-detail-label">Patient reference <?= dashboardEscape($profile['patient_code']) ?></p>
                </div>
            </div>
            <?php if ($accountStatus !== null): ?>
                <span class="patient-status patient-status-confirmed"><?= dashboardEscape($accountStatus) ?></span>
            <?php endif; ?>
        </section>

        <div class="patient-bottom-grid">
            <?php foreach ($profileSections as $heading => $fields): ?>
                <section class="appointment-panel">
                    <div class="appointment-panel-header"><h2><?= dashboardEscape($heading) ?></h2></div>
                    <dl class="patient-profile-fields">
                        <?php foreach ($fields as [$label, $value]): ?>
                            <div>
                                <dt><?= dashboardEscape($label) ?></dt>
                                <dd><?= dashboardEscape(trim($value ?? '') ?: 'Not provided') ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </section>
            <?php endforeach; ?>
        </div>

        <section class="appointment-detail-action-panel" aria-labelledby="profile-edit-title">
            <div>
                <h2 id="profile-edit-title">Edit Profile</h2>
                <?php if (!$editEnabled || $previewState !== null): ?>
                    <p>Self-service profile changes are unavailable. Contact the clinic to request a correction.</p>
                <?php endif; ?>
            </div>
            <?php if ($previewState === 'validation'): ?>
                <div class="reschedule-feedback reschedule-feedback--error" role="alert">
                    <strong>Sample validation error</strong>
                    <p>We could not validate the requested changes. Review the information with the clinic.</p>
                </div>
            <?php endif; ?>

            <?php if ($editing && $editToken !== null): ?>
                <form class="patient-profile-edit-form" method="post" action="<?= dashboardEscape($profileUrl) ?>" novalidate>
                    <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                    <input type="hidden" name="edit_token" value="<?= dashboardEscape($editToken) ?>">
                    <?php if ($editErrors !== []): ?>
                        <p class="reschedule-feedback reschedule-feedback--error" role="alert">
                            <?= dashboardEscape($editErrors['_form'] ?? 'Review the highlighted fields. Your input has been kept.') ?>
                        </p>
                    <?php endif; ?>
                    <?php foreach ([
                        'date_of_birth' => 'Date of birth',
                        'gender' => 'Gender',
                        'contact_number' => 'Contact number',
                        'address' => 'Residential address',
                    ] as $field => $label): ?>
                        <div class="patient-profile-edit-field">
                            <label for="profile-<?= $field ?>"><?= dashboardEscape($label) ?></label>
                            <?php
                            $value = $editValues[$field] ?? '';
                            $accessibility = isset($editErrors[$field])
                                ? ' aria-invalid="true" aria-describedby="profile-' . $field . '-error"'
                                : '';
                            ?>
                            <?php if ($field === 'gender'): ?>
                                <select class="patient-profile-edit-control" id="profile-<?= $field ?>" name="<?= $field ?>"<?= $accessibility ?>>
                                    <option value="">Not provided</option>
                                    <?php if ($value !== '' && !in_array($value, PatientService::PROFILE_GENDERS, true)): ?>
                                        <option value="<?= dashboardEscape($value) ?>" selected>Invalid: <?= dashboardEscape($value) ?></option>
                                    <?php endif; ?>
                                    <?php foreach (PatientService::PROFILE_GENDERS as $gender): ?>
                                        <option value="<?= dashboardEscape($gender) ?>" <?= $value === $gender ? 'selected' : '' ?>>
                                            <?= dashboardEscape($gender) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif ($field === 'address'): ?>
                                <textarea class="patient-profile-edit-control" id="profile-<?= $field ?>" name="<?= $field ?>" rows="3"<?= $accessibility ?>><?= dashboardEscape($value) ?></textarea>
                            <?php else: ?>
                                <input class="patient-profile-edit-control" id="profile-<?= $field ?>" name="<?= $field ?>"
                                    type="<?= $field === 'contact_number' ? 'tel' : 'text' ?>"
                                    <?= $field === 'date_of_birth' ? 'placeholder="YYYY-MM-DD"' : '' ?>
                                    value="<?= dashboardEscape($value) ?>"<?= $accessibility ?>>
                            <?php endif; ?>
                            <?php if (isset($editErrors[$field])): ?>
                                <p id="profile-<?= $field ?>-error" class="reschedule-feedback--error"><?= dashboardEscape($editErrors[$field]) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="appointment-detail-action-buttons">
                        <?= renderButton(['text' => 'Save Changes', 'variant' => 'primary', 'type' => 'submit']) ?>
                        <a href="<?= dashboardEscape($profileUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Cancel</a>
                    </div>
                </form>
            <?php elseif ($editEnabled && $previewState === null): ?>
                <a href="<?= dashboardEscape($profileUrl . '?edit=1') ?>" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">Edit Profile</a>
            <?php else: ?>

                <div class="appointment-detail-action-buttons">
                    <?php if (in_array($previewState, ['edit', 'validation'], true)): ?>
                        <a href="<?= dashboardEscape($profileUrl . '?ui_preview=complete') ?>"
                           class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Cancel</a>
                    <?php elseif ($previewState !== null): ?>
                        <a href="<?= dashboardEscape($profileUrl . '?ui_preview=edit') ?>"
                           class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Preview Edit Profile</a>
                    <?php endif; ?>
                    <?= renderButton(['text' => 'Save Changes', 'variant' => 'primary', 'disabled' => true]) ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'profile',
    'pageTitle' => 'My Profile',
    'pageDescription' => 'Review your patient and account information.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'My Profile'],
    ],
    'content' => $content,
], $previewState === null ? $patientName : null, $patientService ?? null) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
