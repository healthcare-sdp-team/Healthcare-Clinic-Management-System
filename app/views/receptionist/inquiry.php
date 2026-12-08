<?php

declare(strict_types=1);

// One inquiry or complaint: thread, reply to the patient, internal note (never shown to the patient), status.

require_once __DIR__ . '/shell.php';

$rcId = availabilityUuid(receptionText($_GET, 'id', 40)) ?? '';

receptionHandlePost('/receptionist/inquiry.php?id=' . rawurlencode($rcId), static function (string $action) use ($rcId): string {
    if ($action === 'reply') {
        $internal = receptionText($_POST, 'internal', 1) === '1';
        receptionWriteRpc('reception_reply_inquiry', ['p_request' => $rcId, 'p_body' => receptionText($_POST, 'body', 4000), 'p_internal' => $internal]);
        return $internal ? 'Internal note added. The patient cannot see it.' : 'Reply sent. The patient was notified.';
    }
    if ($action === 'update') {
        $status = receptionEnum($_POST, 'status', RECEPTION_INQUIRY_STATUSES);
        $assign = receptionText($_POST, 'assign', 1) === '1';
        if ($status === null && !$assign) {
            throw new ReceptionActionError('The request was not valid.');
        }
        receptionWriteRpc('reception_update_inquiry', ['p_request' => $rcId, 'p_status' => $status, 'p_assign_to_me' => $assign]);
        return 'Request updated.';
    }
    throw new ReceptionActionError('The request was not valid.');
});

receptionPage('inquiries', 'Inquiry', static function () use ($rcId): void {
    if ($rcId === '') {
        throw new ReceptionActionError('That record was not found at your clinic.', 404);
    }
    $data = receptionRpc('reception_inquiry_detail', ['p_request' => $rcId]);
    $r = (array) $data['request'];
    $p = (array) $data['patient'];
    $a = $data['appointment'];

    ob_start();
    ?>
    <section class="av-card">
        <h2 class="type-card"><?= rcE(RECEPTION_INQUIRY_CATEGORIES[$r['category']] ?? '') ?>: <?= rcE($r['subject']) ?>
            <?= rcBadge((string) $r['status'], RECEPTION_INQUIRY_STATUSES) ?></h2>
        <p class="rc-muted">From <?= rcE($p['full_name'] ?? '') ?> (<?= rcE($p['code'] ?? '') ?><?= !empty($p['contact_number']) ? ', ' . rcE($p['contact_number']) : '' ?>)
            · <?= rcE(receptionLocal($r['created_at'])) ?>
            <?php if (is_array($a)): ?> · Booking <a href="/receptionist/appointment.php?id=<?= rawurlencode((string) $a['id']) ?>"><?= rcE($a['code']) ?></a><?php endif; ?></p>
        <p class="rc-pre"><?= rcE($r['message']) ?></p>
    </section>

    <section class="av-card">
        <h2 class="type-card">Conversation</h2>
        <?php if (!$data['replies']): ?><p>No replies yet.</p><?php endif; ?>
        <?php foreach ((array) $data['replies'] as $x): ?>
            <article class="rc-reply<?= $x['is_internal'] ? ' rc-internal' : '' ?>">
                <p class="rc-muted"><?= $x['is_internal'] ? '<strong>Internal note</strong> · ' : '' ?><?= rcE($x['mine'] ? 'You' : ucfirst((string) $x['author_role'])) ?>
                    · <?= rcE(receptionLocal($x['at'])) ?></p>
                <p class="rc-pre"><?= rcE($x['body']) ?></p>
            </article>
        <?php endforeach; ?>
        <form method="post">
            <?= receptionFormFields('reply') ?>
            <label for="rc-body">Message</label>
            <textarea id="rc-body" name="body" rows="4" maxlength="4000" required></textarea>
            <label class="av-check"><input type="checkbox" name="internal" value="1"> Internal note (staff only, not sent to the patient)</label>
            <?= availabilityButton('Send') ?>
        </form>
    </section>

    <form class="av-card av-toolbar" method="post">
        <?= receptionFormFields('update') ?>
        <label>Status <select name="status"><?php availabilityOptions(RECEPTION_INQUIRY_STATUSES, (string) $r['status']); ?></select></label>
        <?php if (!$r['assigned_to_me']): ?>
            <label class="av-check"><input type="checkbox" name="assign" value="1"> Assign to me</label>
        <?php endif; ?>
        <?= availabilityButton('Update', 'secondary') ?>
    </form>
    <?php
    renderReceptionistPage('inquiries', 'Request', $r['assigned_to_me'] ? 'Assigned to you' : ($r['assigned'] ? 'Assigned to another staff member' : 'Not assigned'),
        (string) ob_get_clean(), '', '<a href="/receptionist/inquiries.php">Back to inquiries</a>');
});
