<?php

declare(strict_types=1);

// Clinic-specific inquiries and complaints. System-wide requests (no clinic) go to the system administrator.

require_once __DIR__ . '/shell.php';

receptionHandlePost('/receptionist/inquiries.php' . (empty($_GET) ? '' : '?' . http_build_query(array_filter($_GET, 'is_string'))),
    static function (string $action): string {
        $request = receptionUuidOrNull($_POST, 'request') ?? throw new ReceptionActionError('The request was not valid.');
        if ($action !== 'assign') {
            throw new ReceptionActionError('The request was not valid.');
        }
        receptionWriteRpc('reception_update_inquiry', ['p_request' => $request, 'p_status' => null, 'p_assign_to_me' => true]);
        return 'Assigned to you.';
    });

receptionPage('inquiries', 'Inquiries', static function (): void {
    $status = receptionEnum($_GET, 'status', RECEPTION_INQUIRY_STATUSES);
    $category = receptionEnum($_GET, 'category', RECEPTION_INQUIRY_CATEGORIES);
    $rows = array_map(static fn(array $r): array => $r + ['received' => receptionLocal($r['created_at'])],
        (array) receptionRpc('reception_list_inquiries', ['p_status' => $status, 'p_category' => $category]));

    ob_start();
    ?>
    <form class="av-card av-toolbar" method="get" action="/receptionist/inquiries.php">
        <label>Type <select name="category"><?php availabilityOptions(['' => 'All'] + RECEPTION_INQUIRY_CATEGORIES, (string) $category); ?></select></label>
        <label>Status <select name="status"><?php availabilityOptions(['' => 'All'] + RECEPTION_INQUIRY_STATUSES, (string) $status); ?></select></label>
        <?= availabilityButton('Filter', 'secondary') ?>
    </form>
    <?php
    $filters = (string) ob_get_clean();
    $table = renderTable([
        'id' => 'rc-inquiries', 'mode' => 'client', 'title' => 'Requests for your clinic', 'searchable' => true, 'sortable' => true, 'rows' => $rows,
        'pagination' => ['enabled' => true, 'pageSize' => 25, 'pageSizeOptions' => [25, 50]],
        'columns' => [
            ['key' => 'received', 'label' => 'Received', 'sortable' => true],
            ['key' => 'category', 'label' => 'Type', 'render' => static fn($v, array $r): string => rcE(RECEPTION_INQUIRY_CATEGORIES[$r['category']] ?? '')],
            ['key' => 'subject', 'label' => 'Subject', 'render' => static fn($v, array $r): string =>
                '<a href="/receptionist/inquiry.php?id=' . rawurlencode((string) $r['id']) . '">' . rcE($r['subject']) . '</a>'],
            ['key' => 'patient', 'label' => 'Patient', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'render' => static fn($v, array $r): string => rcBadge((string) $r['status'], RECEPTION_INQUIRY_STATUSES)],
            ['key' => 'id', 'label' => 'Assigned', 'render' => static fn($v, array $r): string => $r['assigned_to_me'] ? 'You'
                : ($r['assigned'] ? 'Another staff member' : '<form method="post" class="rc-inline">'
                    . receptionFormFields('assign', ['request' => $r['id']]) . availabilityButton('Assign to me', 'secondary') . '</form>')],
        ],
        'emptyState' => ['title' => 'No requests', 'description' => 'Inquiries and complaints sent to your clinic will appear here.'],
    ]);
    renderReceptionistPage('inquiries', 'Inquiries and complaints', 'Requests patients sent to your clinic', $filters . $table);
});
