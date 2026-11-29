<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

requireAccount('patient');

$historyUrl = '/patient/consultations.php';
$previewStates = [
    'history' => 'Consultation history',
    'published' => 'Summary available',
    'unavailable' => 'Summary unavailable',
    'mixed' => 'Mixed availability',
    'empty' => 'Empty history',
    'no-match' => 'No matches',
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

$filters = ['all' => 'All summaries', 'published' => 'Available', 'unavailable' => 'Unavailable'];
$searchInput = $_GET['search'] ?? ($previewState === 'no-match' ? 'NO-MATCH' : '');
$search = is_string($searchInput) ? trim($searchInput) : '';
$filterInput = $_GET['summary'] ?? 'all';
$filter = is_string($filterInput) && isset($filters[$filterInput]) ? $filterInput : 'all';
$previewUrl = $historyUrl . '?ui_preview=' . rawurlencode($previewState === 'no-match' ? 'history' : ($previewState ?? 'history'));

$consultations = [];
if ($previewState !== null && !in_array($previewState, ['empty', 'error'], true)) {
    $sampleDay = new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
    foreach ([
        ['SAMPLE-CON-003', '-3 days', true],
        ['SAMPLE-CON-002', '-12 days', false],
        ['SAMPLE-CON-001', '-30 days', true],
    ] as [$reference, $dayOffset, $summaryAvailable]) {
        if (($previewState === 'unavailable' && $summaryAvailable)
            || (in_array($previewState, ['history', 'published', 'no-match'], true) && !$summaryAvailable)) {
            continue;
        }

        $completedAt = $sampleDay->modify($dayOffset)->setTime(10, 30);
        $consultations[] = [
            'reference' => $reference,
            'completed_at' => $completedAt,
            'published_at' => $summaryAvailable ? $completedAt->modify('+1 hour') : null,
        ];
    }
    if ($previewState === 'published') {
        $consultations = array_slice($consultations, 0, 1);
    }
}

$publishedCount = count(array_filter($consultations, static fn(array $consultation): bool => $consultation['published_at'] !== null));
$visibleConsultations = array_filter($consultations, static function (array $consultation) use ($search, $filter): bool {
    $availability = $consultation['published_at'] !== null ? 'published' : 'unavailable';
    return ($filter === 'all' || $filter === $availability)
        && ($search === '' || stripos($consultation['reference'], $search) !== false);
});

$navigation = (require __DIR__ . '/../../app/config/navigation.php')['patient'];
$navigation[0]['children'][] = ['id' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'url' => '/patient/notifications.php'];
$navigation[0]['children'][] = ['id' => 'consultations', 'label' => 'Consultations', 'icon' => 'clipboard-list', 'url' => $historyUrl];

ob_start();
?>
<div class="patient-dashboard">
    <?php if ($previewState !== null): ?>
        <section class="appointment-detail-action-panel" aria-labelledby="consultation-preview-title">
            <div>
                <h2 id="consultation-preview-title">Development preview</h2>
                <p>Fictional consultation records for layout testing. The unavailable state previews a missing summary.</p>
            </div>
            <nav class="appointment-detail-action-buttons" aria-label="Consultation preview states">
                <?php foreach ($previewStates as $state => $label): ?>
                    <a href="<?= dashboardEscape($historyUrl . '?ui_preview=' . rawurlencode($state)) ?>"
                       class="ui-btn ui-btn--<?= $state === $previewState ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
                       <?= $state === $previewState ? 'aria-current="page"' : '' ?>><?= dashboardEscape($label) ?></a>
                <?php endforeach; ?>
                <a href="<?= dashboardEscape($historyUrl) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                    Exit preview
                </a>
            </nav>
        </section>
    <?php endif; ?>

    <?php if ($previewState !== null && $previewState !== 'error'): ?>
        <div class="patient-bottom-grid">
            <?= renderStatCard(['label' => 'Completed Consultations', 'value' => count($consultations), 'icon' => 'clipboard-list']) ?>
            <?= renderStatCard(['label' => 'Published Summaries', 'value' => $publishedCount, 'icon' => 'calendar-check']) ?>
        </div>
    <?php endif; ?>

    <section class="appointment-panel" aria-labelledby="consultation-history-title">
        <div class="appointment-panel-header">
            <h2 id="consultation-history-title">Consultation History</h2>
            <p>Review completed consultations and see when a summary was published.</p>
        </div>

        <?php if ($previewState === null): ?>
            <div class="appointment-empty">
                <i data-lucide="clipboard-list" aria-hidden="true"></i>
                <h3>Consultation history is not available yet</h3>
                <p>Live consultation records will appear here after integration.</p>
                <a href="/patient/appointments.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">My Appointments</a>
            </div>
        <?php elseif ($previewState === 'error'): ?>
            <div class="appointment-empty" role="alert">
                <i data-lucide="alert-circle" aria-hidden="true"></i>
                <h3>Consultation history unavailable</h3>
                <p>Unable to load consultations. Please try again later.</p>
                <a href="<?= dashboardEscape($previewUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Reload preview</a>
            </div>
        <?php elseif ($consultations === []): ?>
            <div class="appointment-empty">
                <i data-lucide="clipboard-list" aria-hidden="true"></i>
                <h3>No consultations yet</h3>
                <p>Completed consultations with published summaries will appear here.</p>
            </div>
        <?php else: ?>
            <form action="<?= dashboardEscape($historyUrl) ?>" method="get" class="appointment-filter-form">
                <input type="hidden" name="ui_preview" value="<?= dashboardEscape($previewState) ?>">
                <div class="appointment-filter-field">
                    <label for="consultation-search">Consultation reference</label>
                    <input type="search" name="search" id="consultation-search"
                           placeholder="Search by consultation reference" value="<?= dashboardEscape($search) ?>">
                </div>
                <div class="appointment-filter-field">
                    <label for="consultation-summary">Summary availability</label>
                    <select name="summary" id="consultation-summary">
                        <?php foreach ($filters as $value => $label): ?>
                            <option value="<?= dashboardEscape($value) ?>" <?= $value === $filter ? 'selected' : '' ?>>
                                <?= dashboardEscape($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="appointment-filter-actions">
                    <?= renderButton(['text' => 'Search', 'type' => 'submit', 'variant' => 'primary']) ?>
                    <a href="<?= dashboardEscape($previewUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Reset</a>
                </div>
            </form>

            <p class="appointment-result-count">Showing <?= count($visibleConsultations) ?> of <?= count($consultations) ?> consultations</p>
            <?php if ($visibleConsultations === []): ?>
                <div class="appointment-empty">
                    <i data-lucide="filter" aria-hidden="true"></i>
                    <h3>No matching consultations</h3>
                    <p>Try a different reference or clear the summary filter.</p>
                    <a href="<?= dashboardEscape($previewUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Clear Filters</a>
                </div>
            <?php else: ?>
                <div class="appointment-list">
                    <?php foreach ($visibleConsultations as $consultation): ?>
                        <article class="appointment-card">
                            <div class="appointment-card-header">
                                <div class="appointment-doctor">
                                    <div class="appointment-doctor-icon"><i data-lucide="clipboard-list" aria-hidden="true"></i></div>
                                    <div><h3><?= dashboardEscape($consultation['reference']) ?></h3></div>
                                </div>
                                <span class="appointment-status appointment-status--completed">Completed</span>
                            </div>
                            <div class="appointment-card-details">
                                <div class="appointment-detail">
                                    <i data-lucide="clock" aria-hidden="true"></i>
                                    <div>
                                        <span>Completed (Asia/Colombo)</span>
                                        <strong><time datetime="<?= dashboardEscape($consultation['completed_at']->format(DATE_ATOM)) ?>">
                                            <?= dashboardEscape($consultation['completed_at']->format('d M Y, g:i A')) ?>
                                        </time></strong>
                                    </div>
                                </div>
                                <div class="appointment-detail">
                                    <i data-lucide="file-check" aria-hidden="true"></i>
                                    <div>
                                        <span>Published summary</span>
                                        <?php if ($consultation['published_at'] === null): ?>
                                            <strong>Unavailable</strong>
                                        <?php else: ?>
                                            <strong>Available</strong>
                                            <span><time datetime="<?= dashboardEscape($consultation['published_at']->format(DATE_ATOM)) ?>">
                                                <?= dashboardEscape($consultation['published_at']->format('d M Y, g:i A')) ?>
                                            </time></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="appointment-card-actions">
                                <?php if ($consultation['published_at'] !== null): ?>
                                    <a href="/patient/consultation-details.php?<?= dashboardEscape(http_build_query([
                                        'ui_preview' => $consultation['reference'] === 'SAMPLE-CON-001' ? 'no-prescriptions' : 'prescriptions',
                                        'reference' => $consultation['reference'],
                                    ])) ?>" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                                        Preview Consultation Details
                                    </a>
                                <?php else: ?>
                                    <p class="appointment-doctor-link-note">No published summary is available for this sample.</p>
                                    <?= renderButton(['text' => 'View Consultation Details', 'variant' => 'primary', 'disabled' => true]) ?>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consultation History | Healthcare Clinic</title>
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
    'activePage' => 'consultations',
    'pageTitle' => 'Consultations',
    'pageDescription' => 'Find your completed consultations and published summaries.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Consultations'],
    ],
    'user' => ['name' => 'Patient', 'roleLabel' => 'Patient'],
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'showSidebarUser' => true,
    'content' => $content,
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
