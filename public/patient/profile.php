<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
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

$profile = null;
$loadError = $previewState === 'error';
$email = null;
$accountStatus = null;

if ($previewState === null) {
    $email = $account['email'] ?? null;
    $accountStatus = $account['status'] === 'active' ? 'Active' : null;
    try {
        $profile = (new PatientService($account))->getProfile(includePersonalDetails: true);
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

$navigation = (require __DIR__ . '/../../app/config/navigation.php')['patient'];
array_push($navigation[0]['children'],
    ['id' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'url' => '/patient/notifications.php'],
    ['id' => 'consultations', 'label' => 'Consultations', 'icon' => 'clipboard-list', 'url' => '/patient/consultations.php'],
    ['id' => 'profile', 'label' => 'My Profile', 'icon' => 'user-round', 'url' => $profileUrl]
);

ob_start();
?>
<div class="patient-dashboard">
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
                <p>Self-service profile changes are unavailable. Contact the clinic to request a correction.</p>
            </div>
            <?php if ($previewState === 'validation'): ?>
                <div class="reschedule-feedback reschedule-feedback--error" role="alert">
                    <strong>Sample validation error</strong>
                    <p>We could not validate the requested changes. Review the information with the clinic.</p>
                </div>
            <?php endif; ?>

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
<?= renderDashboardLayout([
    'role' => 'patient',
    'navigation' => $navigation,
    'activePage' => 'profile',
    'pageTitle' => 'My Profile',
    'pageDescription' => 'Review your patient and account information.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'My Profile'],
    ],
    'user' => ['name' => $patientName, 'roleLabel' => 'Patient', 'initials' => $initials],
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'showSidebarUser' => true,
    'content' => $content,
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
