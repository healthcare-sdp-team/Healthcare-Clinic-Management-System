<?php

declare(strict_types=1);

// Move a booking to another free slot of the same doctor and service at this clinic.

require_once __DIR__ . '/shell.php';

$rcId = availabilityUuid(receptionText($_GET, 'id', 40)) ?? '';
$rcDay = receptionDateOr($_GET, 'day', receptionToday()->format('Y-m-d'));

receptionHandlePost('/receptionist/reschedule.php?' . http_build_query(['id' => $rcId, 'day' => $rcDay]),
    static function (string $action) use ($rcId): array {
        $slot = receptionUuidOrNull($_POST, 'slot') ?? throw new ReceptionActionError('Choose a new slot.');
        receptionWriteRpc('reception_reschedule_appointment', [
            'p_appointment' => $rcId, 'p_expected_version' => (int) receptionText($_POST, 'version', 10),
            'p_slot' => $slot, 'p_reason' => receptionText($_POST, 'reason', 500),
        ]);
        return ['Appointment rescheduled. The old slot is free again and the patient and doctor were notified.',
            '/receptionist/appointment.php?id=' . rawurlencode($rcId)];
    });

receptionPage('appointments', 'Reschedule', static function () use ($rcId, $rcDay): void {
    if ($rcId === '') {
        throw new ReceptionActionError('That record was not found at your clinic.', 404);
    }
    $a = (array) receptionRpc('reception_appointment_detail', ['p_appointment' => $rcId])['appointment'];
    if (!$a['can_change']) {
        throw new ReceptionActionError('Only upcoming pending or confirmed appointments can be rescheduled.');
    }
    $slots = (array) receptionRpc('reception_reschedule_slots', ['p_appointment' => $rcId, 'p_day' => $rcDay]);

    ob_start();
    ?>
    <section class="av-card">
        <h2 class="type-card">Current booking</h2>
        <p><strong><?= rcE($a['code']) ?></strong> with <?= rcE($a['doctor']) ?> (<?= rcE($a['service']) ?>)
            on <?= rcE(receptionLocal($a['starts_at'])) ?></p>
    </section>
    <form class="av-card av-toolbar" method="get" action="/receptionist/reschedule.php">
        <input type="hidden" name="id" value="<?= rcE($rcId) ?>">
        <label>Day <input type="date" name="day" value="<?= rcE($rcDay) ?>" min="<?= rcE(receptionToday()->format('Y-m-d')) ?>" required></label>
        <?= availabilityButton('Show free slots', 'secondary') ?>
    </form>
    <form class="av-card" method="post" data-confirm="Move this appointment to the selected slot?">
        <?= receptionFormFields('reschedule', ['version' => $a['version']]) ?>
        <h2 class="type-card">Free slots on <?= rcE(availabilityDate($rcDay)->format('l, j F Y')) ?></h2>
        <?php if (!$slots): ?>
            <p>No free slots for this doctor and service on this day. Try another day.</p>
        <?php else: ?>
            <fieldset class="rc-slots">
                <legend class="rc-muted">Choose a time (clinic time)</legend>
                <?php foreach ($slots as $s): ?>
                    <label class="av-check"><input type="radio" name="slot" value="<?= rcE($s['id']) ?>" required>
                        <?= rcE(receptionLocal($s['starts_at'], 'H:i') . ' – ' . receptionLocal($s['ends_at'], 'H:i')) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <label for="rc-reason">Reason for the change (shown to the patient)</label>
            <textarea id="rc-reason" name="reason" rows="2" maxlength="500" required></textarea>
            <?= availabilityButton('Move appointment') ?>
        <?php endif; ?>
    </form>
    <?php
    renderReceptionistPage('appointments', 'Reschedule ' . $a['code'], 'Same doctor and service, new time', (string) ob_get_clean(), '',
        '<a href="/receptionist/appointment.php?id=' . rawurlencode($rcId) . '">Back to the booking</a>');
});
