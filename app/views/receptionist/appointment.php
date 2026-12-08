<?php

declare(strict_types=1);

// One booking: patient contact details, status history, cancel and no-show. Reschedule has its own page.

require_once __DIR__ . '/shell.php';

$rcId = availabilityUuid(receptionText($_GET, 'id', 40)) ?? '';
$rcBack = '/receptionist/appointment.php?id=' . rawurlencode($rcId);

receptionHandlePost($rcBack, static function (string $action) use ($rcId): string {
    $version = (int) receptionText($_POST, 'version', 10);
    if ($action === 'check_in') {
        receptionWriteRpc('reception_check_in_appointment', ['p_appointment' => $rcId, 'p_expected_version' => $version]);
        return 'Patient checked in.';
    }
    if ($action === 'cancel') {
        receptionWriteRpc('reception_cancel_appointment', [
            'p_appointment' => $rcId, 'p_expected_version' => $version, 'p_reason' => receptionText($_POST, 'reason', 500),
        ]);
        return 'Appointment cancelled. The slot is free again and the patient and doctor were notified.';
    }
    if ($action === 'no_show') {
        receptionWriteRpc('reception_mark_no_show', ['p_appointment' => $rcId, 'p_expected_version' => $version]);
        return 'Marked as no-show.';
    }
    throw new ReceptionActionError('The request was not valid.');
});

receptionPage('appointments', 'Appointment', static function () use ($rcId): void {
    if ($rcId === '') {
        throw new ReceptionActionError('That record was not found at your clinic.', 404);
    }
    $data = receptionRpc('reception_appointment_detail', ['p_appointment' => $rcId]);
    $a = (array) $data['appointment'];
    $p = (array) $data['patient'];
    $pairs = static function (array $items): string {
        $html = '<dl class="rc-pairs">';
        foreach ($items as $label => $value) {
            $html .= '<dt>' . rcE($label) . '</dt><dd>' . ($value === '' || $value === null ? '—' : rcE($value)) . '</dd>';
        }
        return $html . '</dl>';
    };

    ob_start();
    ?>
    <div class="av-grid">
        <section class="av-card">
            <h2 class="type-card">Booking <?= rcBadge((string) $a['status']) ?></h2>
            <?= $pairs([
                'Reference' => $a['code'], 'Date and time' => receptionLocal($a['starts_at']) . ' – ' . receptionLocal($a['ends_at'], 'H:i'),
                ...($a['checked_in_at'] === null ? [] : [
                    ($a['checked_in_current_occurrence'] ? 'Checked in' : 'Check-in for a previous occurrence')
                        => receptionLocal($a['checked_in_at']),
                ]),
                'Doctor' => $a['doctor'], 'Service' => $a['service'], 'Reason for visit' => $a['booking_reason'],
                'Cancellation reason' => $a['cancellation_reason'], 'Booked on' => receptionLocal($a['created_at']),
            ]) ?>
        </section>
        <section class="av-card">
            <h2 class="type-card">Patient</h2>
            <?= $pairs([
                'Name' => $p['full_name'] ?? '', 'Patient ID' => $p['code'] ?? '', 'Phone' => $p['contact_number'] ?? '',
                'Address' => $p['address'] ?? '', 'Gender' => $p['gender'] ?? '', 'Date of birth' => $p['date_of_birth'] ?? '',
            ]) ?>
            <p class="rc-muted">Consultation records are not available to reception.</p>
        </section>
    </div>

    <section class="av-card">
        <h2 class="type-card">Check-in</h2>
        <?php if ($a['check_in_state'] === 'eligible'): ?>
            <form method="post">
                <?= receptionFormFields('check_in', ['version' => $a['version']]) ?>
                <?= availabilityButton('Check In') ?>
            </form>
        <?php else: ?>
            <p><?= rcE(match ($a['check_in_state']) {
                'checked_in' => 'The patient is checked in for this occurrence.',
                'too_early' => 'Check-in opens 30 minutes before the appointment.',
                'ended' => 'The appointment has ended.',
                'wrong_date' => 'Check-in is available on the scheduled clinic date.',
                default => 'Only confirmed appointments can be checked in.',
            }) ?></p>
        <?php endif; ?>
    </section>

    <?php if ($a['can_change'] || $a['can_no_show']): ?>
    <section class="av-card">
        <h2 class="type-card">Actions</h2>
        <div class="av-grid">
            <?php if ($a['can_change']): ?>
            <div>
                <p>Move this booking to another free slot with the same doctor and service.</p>
                <a class="ui-btn ui-btn--primary ui-btn--medium" href="/receptionist/reschedule.php?id=<?= rawurlencode($rcId) ?>">Reschedule</a>
            </div>
            <form method="post" data-confirm="Cancel this appointment? The patient and doctor will be notified.">
                <?= receptionFormFields('cancel', ['version' => $a['version']]) ?>
                <label for="rc-reason">Cancellation reason (shown to the patient)</label>
                <textarea id="rc-reason" name="reason" rows="2" maxlength="500" required></textarea>
                <?= availabilityButton('Cancel appointment', 'danger') ?>
            </form>
            <?php endif; ?>
            <?php if ($a['can_no_show']): ?>
            <form method="post" data-confirm="Mark this patient as a no-show?">
                <?= receptionFormFields('no_show', ['version' => $a['version']]) ?>
                <p>The appointment time has passed and the patient did not attend.</p>
                <?= availabilityButton('Mark as no-show', 'secondary') ?>
            </form>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
    <?php
    $content = (string) ob_get_clean();

    $history = array_map(static fn(array $h): array => [
        'at' => receptionLocal($h['at']),
        'action' => ucfirst(str_replace(['appointment_', '_'], ['', ' '], (string) $h['action'])),
        'change' => trim(($h['from_status'] ? (RECEPTION_STATUSES[$h['from_status']] ?? $h['from_status']) . ' → ' : '')
            . (RECEPTION_STATUSES[$h['to_status'] ?? ''] ?? (string) $h['to_status'])),
        'by' => ucfirst((string) ($h['actor_role'] ?? '')), 'reason' => $h['reason'],
    ], (array) $data['history']);
    $content .= renderTable([
        'id' => 'rc-history', 'mode' => 'client', 'title' => 'Status history', 'rows' => $history,
        'columns' => [['key' => 'at', 'label' => 'When'], ['key' => 'action', 'label' => 'Change'], ['key' => 'change', 'label' => 'Status'],
            ['key' => 'by', 'label' => 'By'], ['key' => 'reason', 'label' => 'Reason']],
        'emptyState' => ['title' => 'No history yet', 'description' => 'Changes to this booking will be listed here.'],
    ]);

    renderReceptionistPage('appointments', 'Appointment ' . $a['code'], 'Booking details', $content, [],
        '<a href="/receptionist/appointments.php">Back to appointments</a>');
});
