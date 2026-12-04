<?php

declare(strict_types=1);

// Support Inbox page: summary cards, filters, paginated list, submission detail with conversation, reply and status control.

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../services/admin-support-service.php';
foreach (['badge', 'button', 'stat-card', 'table'] as $asComponent) {
    require_once __DIR__ . '/../../components/ui/' . $asComponent . '.php';
}

function asE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function asSelect(string $name, string $label, array $options, string $selected, string $all): string
{
    $html = '<label class="au-field"><span>' . asE($label) . '</span><select name="' . asE($name) . '"><option value="">' . asE($all) . '</option>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . asE($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . asE($text) . '</option>';
    }
    return $html . '</select></label>';
}

function asBadge(string $status): string
{
    $map = ['open' => 'pending', 'in_progress' => 'in progress', 'resolved' => 'completed', 'closed' => 'inactive'];
    return renderBadge(['label' => ADMIN_SUPPORT_STATUS[$status] ?? ucfirst($status), 'status' => $map[$status] ?? $status]);
}

function asFlash(?array $flash): string
{
    return $flash ? '<p class="au-notice au-notice--' . asE($flash['type'] ?? 'info') . '" role="' . (($flash['type'] ?? '') === 'error' ? 'alert' : 'status') . '">' . asE($flash['message'] ?? '') . '</p>' : '';
}

function asList(): string
{
    $f = adminSupportFilters($_GET);
    $data = adminSupportOverview($f);
    $t = (array) $data['totals'];
    ob_start();
    echo asFlash(adminSupportFlash());
    echo '<div class="au-stats">';
    foreach ([['Total system submissions', $t['total'], 'inbox'], ['Open', $t['open'], 'bell'], ['In progress', $t['in_progress'], 'activity'],
        ['Resolved', $t['resolved'], 'user-round-check'], ['Closed', $t['closed'], 'calendar-x']] as [$label, $value, $icon]) {
        echo renderStatCard(['label' => $label, 'value' => number_format((int) $value), 'icon' => $icon, 'text' => 'All system submissions (not affected by filters)']);
    }
    echo '</div>';
    ?>
    <form method="get" action="/admin/support.php" class="au-filters" aria-label="Search and filter submissions">
        <label class="au-field"><span>Search</span><input type="search" name="q" value="<?= asE($f['q']) ?>" maxlength="100" placeholder="Reference, subject or patient name"></label>
        <?= asSelect('category', 'Category', ADMIN_SUPPORT_CATEGORIES, $f['category'], 'All categories') ?>
        <?= asSelect('status', 'Status', ADMIN_SUPPORT_STATUS, $f['status'], 'All statuses') ?>
        <label class="au-field"><span>Submitted from</span><input type="date" name="from" value="<?= asE($f['from']) ?>"></label>
        <label class="au-field"><span>Submitted to</span><input type="date" name="to" value="<?= asE($f['to']) ?>"></label>
        <div class="au-actions">
            <?= renderButton(['text' => 'Apply filters', 'type' => 'submit']) ?>
            <a class="ui-btn ui-btn--outline ui-btn--medium as-link-btn" href="/admin/support.php">Reset</a>
        </div>
    </form>
    <p class="au-note"><?= asE(number_format((int) $data['matching'])) ?> submission(s) match the current search and filters. Only system inquiries, complaints and feedback appear here; clinic and appointment requests are handled by clinic administrators.</p>
    <?= renderTable([
        'id' => 'as-submissions', 'mode' => 'server', 'caption' => 'System support submissions',
        'query' => array_filter($_GET, 'is_string'), 'rows' => (array) $data['rows'], 'sortable' => true,
        'sortKey' => $f['sort'], 'sortDirection' => $f['dir'], 'params' => ['direction' => 'dir'],
        'columns' => [
            ['key' => 'reference', 'label' => 'Reference', 'sortable' => true], ['key' => 'subject', 'label' => 'Subject', 'sortable' => true],
            ['key' => 'category', 'label' => 'Category', 'sortable' => true, 'render' => static fn($v, array $r): string => asE(ADMIN_SUPPORT_CATEGORIES[$r['category']] ?? $r['category'])],
            ['key' => 'patient', 'label' => 'Patient', 'sortable' => true, 'render' => static fn($v, array $r): string => asE($r['patient_name'])],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'render' => static fn($v, array $r): string => asBadge((string) $r['status'])],
            ['key' => 'created', 'label' => 'Submitted', 'sortable' => true], ['key' => 'updated', 'label' => 'Last updated', 'sortable' => true],
        ],
        'actions' => static fn(array $r): array => [['label' => 'View', 'accessibleLabel' => 'View submission ' . $r['reference'],
            'url' => adminSupportUrl(['view' => 'detail', 'id' => $r['id']]), 'variant' => 'outline']],
        'pagination' => ['enabled' => true, 'currentPage' => $f['page'], 'totalRecords' => (int) $data['matching'], 'pageSize' => ADMIN_SUPPORT_PAGE_SIZE, 'pageSizeOptions' => [ADMIN_SUPPORT_PAGE_SIZE]],
        'emptyState' => ['title' => 'No matching submissions', 'description' => 'Change the search or filters.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

function asDetail(string $id): string
{
    $d = adminSupportDetail($id);
    $closed = $d['status'] === 'closed';
    $gmail = adminSupportGmailUrl($d);
    $facts = [['Reference', $d['reference']], ['Category', ADMIN_SUPPORT_CATEGORIES[$d['category']] ?? $d['category']], ['Patient', $d['patient_name']],
        ['Email', $d['patient_email'] ?? 'No account email'], ['Contact number', $d['patient_contact'] ?? 'Not recorded'],
        ['Submitted', $d['created'] . ' (Asia/Colombo)'], ['Last updated', $d['updated'] . ' (Asia/Colombo)']];
    if ($d['resolved_at']) {
        $facts[] = ['Resolved', $d['resolved_at'] . ' by ' . ($d['resolved_by'] ?? 'unknown')];
    }
    ob_start();
    echo asFlash(adminSupportFlash());
    ?>
    <p><a href="<?= asE(adminSupportUrl(['view' => null, 'id' => null])) ?>">Back to inbox</a></p>
    <section class="au-panel"><h2><?= asE($d['subject']) ?> <?= asBadge((string) $d['status']) ?></h2>
        <dl class="au-dl"><?php foreach ($facts as [$label, $value]): ?><div><dt><?= asE($label) ?></dt><dd><?= asE($value) ?></dd></div><?php endforeach; ?></dl>
    </section>
    <section class="au-panel"><h2>Conversation</h2>
        <div class="as-thread">
            <article class="as-message"><header><strong><?= asE($d['patient_name']) ?> (Patient)</strong><span><?= asE($d['created']) ?> · original message</span></header>
                <p class="as-body"><?= nl2br(asE($d['message'])) ?></p></article>
            <?php foreach ((array) $d['messages'] as $m): ?>
                <article class="as-message<?= $m['sender_role'] === 'Patient' ? '' : ' as-message--admin' ?>"><header><strong><?= asE($m['sender_name']) ?> (<?= asE($m['sender_role']) ?>)</strong><span><?= asE($m['created']) ?></span></header>
                    <p class="as-body"><?= nl2br(asE($m['body'])) ?></p></article>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="au-panel"><h2>Reply</h2>
        <?php if ($closed): ?>
            <p class="au-note">This submission is closed. Reopen it (status control below) to reply.</p>
        <?php else: ?>
            <div class="au-actions">
                <?php if ($gmail !== null): ?>
                    <a class="ui-btn ui-btn--default ui-btn--medium as-link-btn" href="<?= asE($gmail) ?>" target="_blank" rel="noopener noreferrer">Reply by email (Gmail)</a>
                <?php else: ?><p class="au-note">The patient has no email address on record, so an email reply cannot be composed.</p><?php endif; ?>
            </div>
            <p class="au-note">The button opens Gmail in a new tab addressed to the patient. After you send it, record the reply here so the conversation and status stay up to date.</p>
            <form method="post" action="<?= asE(adminSupportUrl(['view' => 'detail', 'id' => $id])) ?>" class="au-form" data-patient-loading="Saving...">
                <input type="hidden" name="csrf" value="<?= asE(AuthService::csrf()) ?>"><input type="hidden" name="action" value="reply">
                <input type="hidden" name="request_key" value="<?= asE(adminSupportRequestKey()) ?>">
                <div class="au-field"><label for="as-body"><span>Reply you sent</span></label><textarea id="as-body" name="body" rows="4" maxlength="4000" required></textarea></div>
                <label class="au-check"><input type="checkbox" name="resolve" value="1" checked><span>Mark as resolved because the reply email was sent</span></label>
                <div class="au-actions"><?= renderButton(['text' => 'Save reply', 'type' => 'submit']) ?></div>
            </form>
        <?php endif; ?>
    </section>
    <section class="au-panel"><h2>Status</h2>
        <?php if ((array) $d['next_statuses']): ?>
            <form method="post" action="<?= asE(adminSupportUrl(['view' => 'detail', 'id' => $id])) ?>" class="as-inline" data-patient-loading="Updating...">
                <input type="hidden" name="csrf" value="<?= asE(AuthService::csrf()) ?>"><input type="hidden" name="action" value="set_status">
                <input type="hidden" name="request_key" value="<?= asE(adminSupportRequestKey()) ?>">
                <label class="au-field"><span>Change status to</span><select name="status">
                    <?php foreach ((array) $d['next_statuses'] as $next): ?>
                        <option value="<?= asE($next) ?>"><?= asE(in_array($d['status'], ['resolved', 'closed'], true) && $next === 'in_progress' ? 'Reopen (In progress)' : ADMIN_SUPPORT_STATUS[$next]) ?></option>
                    <?php endforeach; ?></select></label>
                <?= renderButton(['text' => 'Update status', 'type' => 'submit']) ?>
            </form>
        <?php endif; ?>
        <p class="au-note">Replying never closes a submission on its own. Submissions are never deleted.</p>
    </section>
    <?= renderTable([
        'id' => 'as-events', 'mode' => 'client', 'title' => 'Status history', 'rows' => (array) $d['events'],
        'columns' => [['key' => 'at', 'label' => 'Time'], ['key' => 'by', 'label' => 'By'],
            ['key' => 'from', 'label' => 'From', 'render' => static fn($v, array $r): string => asE(ADMIN_SUPPORT_STATUS[$r['from']] ?? $r['from'])],
            ['key' => 'to', 'label' => 'To', 'render' => static fn($v, array $r): string => asE(ADMIN_SUPPORT_STATUS[$r['to']] ?? $r['to'])]],
        'emptyState' => ['title' => 'No status changes yet', 'description' => 'Changes appear here.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

function renderAdminSupportPage(array $account, string $mode): void
{
    $error = null;
    $content = '';
    $id = adminSupportUuid(adminSupportText($_GET, 'id', 40) ?: '');
    try {
        if ($mode === 'denied') {
            $content = '<p class="au-notice au-notice--error" role="alert">Only system administrators can use the Support Inbox.</p>';
        } elseif (adminSupportText($_GET, 'view', 10) === 'detail' && $id !== null) {
            $content = asDetail($id);
        } else {
            $content = asList();
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (SupabaseException $exception) {
        $error = ($exception->apiCode ?? '') === 'P0002' ? 'That submission was not found in the system Support Inbox.'
            : 'The request could not be completed. Check that the support migration has been applied. Nothing was changed.';
    }
    $body = $error !== null ? '<p class="au-notice au-notice--error" role="alert">' . asE($error) . '</p><p><a href="/admin/support.php">Back to inbox</a></p>' : $content;
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Support Inbox | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <link rel="stylesheet" href="/assets/css/admin_users.css">
    <link rel="stylesheet" href="/assets/css/admin_support.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <script defer src="/assets/js/button.js"></script>
    <script defer src="/assets/js/table.js"></script>
</head>
<body>
<?= renderAdminPortalLayout($account, [
    'activePage' => 'support', 'pageTitle' => 'Support Inbox', 'headingTitle' => 'Support Inbox',
    'pageDescription' => 'Review and respond to system inquiries, complaints and feedback from patients.',
    'content' => '<div class="au-page">' . $body . '</div>',
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
    <?php
}