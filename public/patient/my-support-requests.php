<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';

$account = requireAccount('patient');
$service = new PatientService($account);
$timezone = new DateTimeZone('Asia/Colombo');

// Ensure CSRF token exists in session
AuthService::csrf();

// Get query parameters
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
$requestType = is_string($_GET['request_type'] ?? null) ? $_GET['request_type'] : '';
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$search = is_string($_GET['search'] ?? null) && mb_check_encoding($_GET['search'], 'UTF-8') ? trim($_GET['search']) : '';
if (mb_strlen($search, 'UTF-8') > 100) {
    $search = mb_substr($search, 0, 100, 'UTF-8');
}

// Fetch support requests
$result = null;
try {
    $result = $service->getSupportRequests($page, 20, $requestType ?: null, $status ?: null, $search);
    ['requests' => $requests, 'total' => $total, 'total_pages' => $totalPages, 'page' => $page] = $result;
} catch (RuntimeException) {
    http_response_code(503);
}

ob_start();
?>
<section class="patient-support-requests" aria-label="Submitted support requests">

    <div class="patient-support-requests__toolbar">
        <form method="get" action="/patient/my-support-requests.php" class="patient-support-requests__filters">
            <div class="filter-group filter-group--search">
                <label for="search">Search</label>
                <div class="search-input-wrapper">
                    <i data-lucide="search" aria-hidden="true" class="search-icon"></i>
                    <input type="search" id="search" name="search" placeholder="Search subject, description, reference..." value="<?= dashboardEscape($search) ?>" aria-label="Search support requests">
                </div>
            </div>
            <div class="filter-group">
                <label for="request_type">Request Type</label>
                <select id="request_type" name="request_type">
                    <option value="">All Types</option>
                    <option value="inquiry" <?= $requestType === 'inquiry' ? 'selected' : '' ?>>General Inquiry</option>
                    <option value="complaint" <?= $requestType === 'complaint' ? 'selected' : '' ?>>Complaint</option>
                    <option value="feedback" <?= $requestType === 'feedback' ? 'selected' : '' ?>>Feedback</option>
                    <option value="appointment_related" <?= $requestType === 'appointment_related' ? 'selected' : '' ?>>Appointment-related</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (PatientService::SUPPORT_STATUSES as $value => $label): ?>
                        <option value="<?= dashboardEscape($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= dashboardEscape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="patient-support-requests__filter-actions">
                <button type="submit" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                    <i data-lucide="filter" aria-hidden="true"></i>
                    <span>Filter</span>
                </button>
                <a href="/patient/my-support-requests.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <i data-lucide="x" aria-hidden="true"></i>
                    <span>Clear</span>
                </a>
                <a href="/patient/submit-support-request.php" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md patient-support-requests__new-btn">
                    <i data-lucide="message-square-plus" aria-hidden="true"></i>
                    <span>New Request</span>
                </a>
            </div>
        </form>
    </div>

    <?php if ($result === null): ?>
        <p role="alert">Support requests are temporarily unavailable. Please try again.</p>
    <?php elseif ($requests === []): ?>
        <div class="patient-support-requests__empty" role="status">
            <i data-lucide="folder-open" aria-hidden="true"></i>
            <h2>No support requests found</h2>
            <?php if ($search !== '' || $requestType !== '' || $status !== ''): ?>
                <p>Try a different search or clear the filters.</p>
            <?php else: ?>
                <p>You haven't submitted any support requests yet.</p>
                <a href="/patient/submit-support-request.php" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                    <i data-lucide="message-square-plus" aria-hidden="true"></i>
                    <span>Submit Your First Request</span>
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="patient-support-requests__table-wrapper" role="region" aria-label="Support requests" tabindex="0">
            <table class="patient-support-requests__table" role="table">
                <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Type</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Updated</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php foreach ($requests as $request): ?>
                        <tr role="row">
                            <td role="cell" data-label="Reference">
                                <code class="support-ref"><?= dashboardEscape($request['reference']) ?></code>
                            </td>
                            <td role="cell" data-label="Type">
                                <span class="support-type support-type--<?= dashboardEscape($request['request_type']) ?>">
                                    <?= dashboardEscape(PatientService::SUPPORT_TYPES[$request['request_type']] ?? $request['request_type']) ?>
                                </span>
                            </td>
                            <td role="cell" data-label="Subject">
                                <a href="/patient/support-request-details.php?id=<?= dashboardEscape($request['id']) ?>" class="support-subject-link">
                                    <?= dashboardEscape($request['subject']) ?>
                                </a>
                            </td>
                            <td role="cell" data-label="Submitted">
                                <time datetime="<?= dashboardEscape($request['created_at']) ?>">
                                    <?= dashboardEscape((new DateTimeImmutable($request['created_at']))->setTimezone($timezone)->format('d M Y H:i')) ?>
                                </time>
                            </td>
                            <td role="cell" data-label="Updated">
                                <time datetime="<?= dashboardEscape($request['updated_at']) ?>">
                                    <?= dashboardEscape((new DateTimeImmutable($request['updated_at']))->setTimezone($timezone)->format('d M Y H:i')) ?>
                                </time>
                            </td>
                            <td role="cell" data-label="Status">
                                <span class="support-status support-status--<?= dashboardEscape($request['status']) ?>">
                                    <?= dashboardEscape(PatientService::SUPPORT_STATUSES[$request['status']] ?? $request['status']) ?>
                                </span>
                            </td>
                            <td role="cell" data-label="Actions">
                                <a href="/patient/support-request-details.php?id=<?= dashboardEscape($request['id']) ?>" class="ui-btn ui-btn--ghost ui-btn--small ui-btn--rounded-md" aria-label="View details for <?= dashboardEscape($request['reference']) ?>">
                                    <i data-lucide="eye" aria-hidden="true"></i>
                                    <span class="visually-hidden">View</span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="patient-support-requests__pagination" aria-label="Pagination">
                <?php
                $queryParams = $_GET;
                unset($queryParams['page']);
                $baseQuery = $queryParams ? '?' . http_build_query($queryParams) : '';
                $sep = $baseQuery ? '&' : '?';
                ?>
                <?php if ($page > 1): ?>
                    <a href="/patient/my-support-requests.php<?= dashboardEscape($baseQuery . $sep) ?>page=<?= $page - 1 ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md" aria-label="Previous page">
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                        <span>Previous</span>
                    </a>
                <?php endif; ?>

                <span class="pagination-info" aria-live="polite">
                    Page <?= $page ?> of <?= $totalPages ?> (<?= $total ?> total)
                </span>

                <?php if ($page < $totalPages): ?>
                    <a href="/patient/my-support-requests.php<?= dashboardEscape($baseQuery . $sep) ?>page=<?= $page + 1 ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md" aria-label="Next page">
                        <span>Next</span>
                        <i data-lucide="chevron-right" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Support Requests | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'my-support-requests',
    'pageTitle' => 'My Support Requests',
    'pageDescription' => 'View and track your support requests.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Support Centre', 'url' => '/patient/support.php'],
        ['label' => 'My Requests'],
    ],
    'content' => $content,
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
