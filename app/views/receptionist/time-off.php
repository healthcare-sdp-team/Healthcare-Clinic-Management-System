<?php

declare(strict_types=1);

// Doctors' leave requests for this clinic: approve, or reject with a note shown to the doctor.
// Approval is refused while bookings clash; those are listed so they can be rescheduled or cancelled first.

require_once __DIR__ . '/shell.php';

$rcStatus = receptionEnum($_GET, 'status', RECEPTION_LEAVE_STATUSES) ?? 'pending';

receptionHandlePost('/receptionist/time-off.php?status=' . $rcStatus, static function (string $action): string {
    $request = receptionUuidOrNull($_POST, 'request') ?? throw new ReceptionActionError('The request was not valid.');
    if (!in_array($action, ['approved', 'rejected'], true)) {
        throw new ReceptionActionError('The request was not valid.');
    }
    receptionWriteRpc('reception_decide_leave', [
        'p_request' => $request, 'p_decision' => $action, 'p_notes' => receptionText($_POST, 'notes', 500) ?: null,
    ]);
    return $action === 'approved'
        ? 'Leave approved. Those dates are blocked for booking and the doctor was notified.'
        : 'Leave rejected. The doctor was notified with your note.';
});

receptionPage('time-off', 'Leave requests', static function () use ($rcStatus): void {
    $rows = (array) receptionRpc('reception_list_leave', ['p_status' => $rcStatus]);

    ob_start();
    ?>
    <nav class="av-tabs" aria-label="Leave status">
        <?php foreach (RECEPTION_LEAVE_STATUSES as $key => $label): ?>
            <a href="?status=<?= rcE($key) ?>"<?= $key === $rcStatus ? ' aria-current="page"' : '' ?>><?= rcE($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$rows): ?>
        <?= renderCard(['content' => '<p>No ' . rcE(strtolower(RECEPTION_LEAVE_STATUSES[$rcStatus])) . ' leave requests.</p>']) ?>
    <?php endif; ?>
    <?php foreach ($rows as $l): ?>
        <section class="av-card">
            <h2 class="type-card"><?= rcE($l['doctor']) ?> <?= rcBadge((string) $l['status'], RECEPTION_LEAVE_STATUSES) ?></h2>
            <p><strong><?= rcE(availabilityDate($l['start_date'])->format('j M Y')) ?> – <?= rcE(availabilityDate($l['end_date'])->format('j M Y')) ?></strong>
                · <?= rcE($l['leave_type']) ?></p>
            <p><?= rcE($l['reason']) ?></p>
            <?php if ($l['rejection_reason']): ?><p>Rejection note: <?= rcE($l['rejection_reason']) ?></p><?php endif; ?>
            <?php if ($l['status'] === 'pending'): ?>
                <?php if ($l['clashes']): ?>
                    <div class="av-message av-error" role="note">
                        <p>These bookings fall in the leave dates. Reschedule or cancel them before approving:</p>
                        <ul>
                            <?php foreach ($l['clashes'] as $c): ?>
                                <li><a href="/receptionist/appointment.php?id=<?= rawurlencode((string) $c['id']) ?>"><?= rcE($c['code']) ?></a>
                                    · <?= rcE(receptionLocal($c['starts_at'])) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <div class="av-inline">
                    <form method="post" data-confirm="Approve this leave? Free slots on these dates will be blocked.">
                        <?= receptionFormFields('approved', ['request' => $l['id']]) ?>
                        <?= availabilityButton('Approve', 'success') ?>
                    </form>
                    <form method="post" class="av-inline">
                        <?= receptionFormFields('rejected', ['request' => $l['id']]) ?>
                        <label>Reason for rejection (shown to the doctor)
                            <input name="notes" maxlength="500" required></label>
                        <?= availabilityButton('Reject', 'danger') ?>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach;
    renderReceptionistPage('time-off', 'Leave requests', 'Doctors\' leave at your clinic', (string) ob_get_clean());
});
