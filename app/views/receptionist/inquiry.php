<?php

declare(strict_types=1);

// Canonical clinic request conversation and status.

require_once __DIR__ . '/shell.php';

$rcId = availabilityUuid(receptionText($_GET, 'id', 40)) ?? '';

receptionHandlePost('/receptionist/inquiry.php?id=' . rawurlencode($rcId), static function (string $action) use ($rcId): string {
    $key = availabilityUuid(receptionText($_POST, 'request_key', 40))
        ?? throw new ReceptionActionError('The request was not valid.');
    if ($action === 'reply') {
        receptionWriteRpc('reception_reply_inquiry', [
            'p_request' => $rcId, 'p_body' => receptionText($_POST, 'body', 4000), 'p_request_key' => $key,
        ]);
        return 'Reply sent.';
    }
    if ($action === 'update') {
        $status = receptionEnum($_POST, 'status', RECEPTION_INQUIRY_STATUSES)
            ?? throw new ReceptionActionError('The status was not valid.');
        receptionWriteRpc('reception_update_inquiry', [
            'p_request' => $rcId, 'p_status' => $status, 'p_request_key' => $key,
        ]);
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
    $statuses = match ($r['status']) {
        'open' => ['in_progress', 'resolved'],
        'in_progress' => ['resolved', 'closed'],
        'resolved' => ['in_progress', 'closed'],
        'closed' => ['in_progress'],
        default => [],
    };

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
            <article class="rc-reply">
                <p class="rc-muted"><?= rcE($x['mine'] ? 'You' : ucfirst((string) $x['author_role'])) ?>
                    · <?= rcE(receptionLocal($x['at'])) ?></p>
                <p class="rc-pre"><?= rcE($x['body']) ?></p>
            </article>
        <?php endforeach; ?>
        <?php if (in_array($r['status'], ['open', 'in_progress'], true)): ?>
        <form method="post">
            <?= receptionFormFields('reply', ['request_key' => receptionSupportRequestKey()]) ?>
            <label for="rc-body">Message</label>
            <textarea id="rc-body" name="body" rows="4" maxlength="4000" required></textarea>
            <?= availabilityButton('Send') ?>
        </form>
        <?php endif; ?>
    </section>

    <section class="av-card">
        <h2 class="type-card">Status History</h2>
        <?php if (!$data['history']): ?><p>No status changes yet.</p><?php endif; ?>
        <?php foreach ($data['history'] as $event): ?>
            <p><?= rcE(RECEPTION_INQUIRY_STATUSES[$event['from_status']] ?? $event['from_status']) ?>
                → <?= rcE(RECEPTION_INQUIRY_STATUSES[$event['to_status']] ?? $event['to_status']) ?>
                · <?= rcE(receptionLocal($event['at'])) ?></p>
        <?php endforeach; ?>
    </section>

    <?php if ($statuses !== []): ?>
    <form class="av-card av-toolbar" method="post">
        <?= receptionFormFields('update', ['request_key' => receptionSupportRequestKey()]) ?>
        <label>Status <select name="status" required><?php availabilityOptions(
            ['' => 'Select a status'] + array_intersect_key(RECEPTION_INQUIRY_STATUSES, array_flip($statuses)), ''
        ); ?></select></label>
        <?= availabilityButton('Update', 'secondary') ?>
    </form>
    <?php endif; ?>
    <?php
    renderReceptionistPage('inquiries', 'Request', (string) $r['reference'],
        (string) ob_get_clean(), [], '<a href="/receptionist/inquiries.php">Back to inquiries</a>');
});
