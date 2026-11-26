<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('doctor');
require_once __DIR__ . '/../../app/views/availability-shared.php';

$path = '/doctor/appointments.php';
$escape = 'dashboardEscape';
$error = availabilityWrite($path, static function (string $action): void {
    if ($action === 'withdraw') {
        availabilityRpc('withdraw_doctor_reschedule', ['request' => availabilityField('request')]);
        return;
    }
    $args = ['appointment' => availabilityField('appointment'), 'expected_version' => (int) availabilityField('version'),
        'reason' => availabilityField('reason') ?: null];
    switch ($action) {
        case 'reschedule':
            availabilityRpc('request_doctor_appointment_reschedule', $args + ['proposed_slot' => availabilityField('slot')]);
            break;
        case 'confirmed':
        case 'cancelled':
        case 'no_show':
            availabilityRpc('change_doctor_appointment_status', $args + ['next_status' => $action]);
            break;
        default:
            throw new SupabaseException('Unsupported appointment action.');
    }
});

ob_start();
try {
    $clinics = array_column(availabilityRows('clinics', ['select' => 'id,name', 'order' => 'name,id']), 'name', 'id');
    $appointments = availabilityRows('appointments', [
        'select' => 'id,appointment_code,clinic_id,appointment_start,appointment_end,status,version',
        'order' => 'appointment_start.desc,id',
    ]);
    $holds = array_column(availabilityRows('appointment_reschedule_requests', [
        'select' => 'id,appointment_id,expires_at,reason,appointment_slots!appointment_reschedule_requests_proposed_slot_id_fkey(start_at)',
        'status' => 'eq.pending', 'expires_at' => 'gt.' . (new DateTimeImmutable())->format(DATE_ATOM),
        'order' => 'created_at,id',
    ]), null, 'appointment_id');
    $selected = availabilityUuid(availabilityQuery('appointment')) ?? '';
    $status = availabilityQuery('status');
    $statuses = ['' => 'All statuses', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In progress',
        'cancelled' => 'Cancelled', 'completed' => 'Completed', 'no_show' => 'No show'];
    $today = availabilityDate('today');
    $end = $today->modify('+29 days');
    $day = max($today, min(availabilityDate(availabilityQuery('day')), $end));
    $now = new DateTimeImmutable();
    ?>
    <form method="get" class="av-card av-toolbar">
        <div class="av-inline">
            <label>Appointment status <select name="status"><?php availabilityOptions($statuses, $status); ?></select></label>
            <?= availabilityButton('Apply', 'outline') ?>
        </div>
        <a href="/doctor/availability.php?tab=leave">Back to leave management</a>
    </form>
    <section class="av-card">
        <h2>Appointments and rescheduling holds</h2>
        <?php
        $visible = array_filter($appointments, static fn(array $a): bool =>
            $status === '' || $a['status'] === $status || $a['id'] === $selected);
        if (!$visible): ?><p>No appointments match this filter.</p><?php endif; ?>
        <?php foreach ($visible as $appointment):
            $id = $appointment['id'];
            $fields = ['appointment' => $id, 'version' => $appointment['version']];
            $hold = $holds[$id] ?? null;
            $upcoming = availabilityLocal($appointment['appointment_start']) > $now;
            $active = in_array($appointment['status'], ['pending', 'confirmed'], true);
            ?>
            <article class="av-day">
                <div class="av-toolbar">
                    <h3><?= $escape($appointment['appointment_code'] . ' · ' . ($clinics[$appointment['clinic_id']] ?? 'Clinic')) ?></h3>
                    <?= renderBadge(['status' => $appointment['status']]) ?>
                </div>
                <p><?= $escape(availabilityLocal($appointment['appointment_start'])->format('D, j M Y, H:i')
                    . '–' . availabilityLocal($appointment['appointment_end'])->format('H:i')) ?></p>
                <?php if ($hold): ?>
                    <p><?= renderBadge(['status' => 'held']) ?> Awaiting the patient’s decision
                        <?php if ($hold['appointment_slots']): ?>
                            · Proposed <?= $escape(availabilityLocal($hold['appointment_slots']['start_at'])->format('D, j M Y, H:i')) ?>
                        <?php endif; ?>
                        · Expires <?= $escape(availabilityLocal($hold['expires_at'])->format('D, j M Y, H:i')) ?></p>
                    <form method="post" data-confirm="Withdraw the proposed time and keep the original appointment?">
                        <?php availabilityForm('withdraw', ['request' => $hold['id']]); ?><?= availabilityButton('Withdraw rescheduling request', 'outline') ?>
                    </form>
                <?php endif; ?>
                <?php if ($active): ?>
                    <div class="av-inline">
                        <?php if ($appointment['status'] === 'pending'): ?>
                            <form method="post"><?php availabilityForm('confirmed', $fields); ?><?= availabilityButton('Confirm appointment', 'outline') ?></form>
                        <?php endif; ?>
                        <?php if ($upcoming && !$hold && $selected !== $id): ?>
                            <a href="?<?= $escape(http_build_query(['appointment' => $id, 'status' => $status])) ?>#reschedule">Propose new time</a>
                        <?php endif; ?>
                        <?php if ($appointment['status'] === 'confirmed' && availabilityLocal($appointment['appointment_start'])->modify('+15 minutes') <= $now): ?>
                            <form method="post" data-confirm="Mark this appointment as a no-show?">
                                <?php availabilityForm('no_show', $fields); ?><?= availabilityButton('Mark no-show', 'outline') ?>
                            </form>
                        <?php endif; ?>
                    </div>
                    <details><summary>Cancel appointment</summary>
                        <form method="post" class="av-inline" data-confirm="Cancel this patient appointment?">
                            <?php availabilityForm('cancelled', $fields); ?>
                            <label>Cancellation reason <input name="reason" maxlength="500" required></label>
                            <?= availabilityButton('Cancel appointment', 'danger') ?>
                        </form>
                    </details>
                <?php endif; ?>
                <?php if ($selected === $id && $active && $upcoming && !$hold):
                    $slots = availabilityRpc('list_doctor_reschedule_options', ['appointment' => $id, 'day' => $day->format('Y-m-d')]);
                    ?>
                    <section class="av-card" id="reschedule">
                        <h3>Propose a new time</h3>
                        <p>The patient’s original appointment stays booked while they review the proposed time.</p>
                        <form method="get" class="av-inline">
                            <input type="hidden" name="appointment" value="<?= $escape($id) ?>">
                            <input type="hidden" name="status" value="<?= $escape($status) ?>">
                            <label>Proposed date <input type="date" name="day" value="<?= $day->format('Y-m-d') ?>"
                                min="<?= $today->format('Y-m-d') ?>" max="<?= $end->format('Y-m-d') ?>" required></label>
                            <?= availabilityButton('Find times', 'outline') ?>
                        </form>
                        <?php if (!$slots): ?><p>No eligible slots on this date. Choose another day.</p>
                        <?php else: ?>
                            <form method="post" class="av-inline" data-confirm="Reserve this proposed time and send it to the patient?">
                                <?php availabilityForm('reschedule', $fields); ?>
                                <label>Proposed time <select name="slot" required>
                                    <?php foreach ($slots as $slot): ?>
                                        <option value="<?= $escape($slot['slot_id']) ?>"><?= $escape(availabilityLocal($slot['start_at'])->format('H:i')) ?></option>
                                    <?php endforeach; ?>
                                </select></label>
                                <label>Reason <input name="reason" maxlength="500" required></label>
                                <?= availabilityButton('Send rescheduling request') ?>
                            </form>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
    <?php
} catch (SupabaseException $failure) {
    ob_clean();
    $error = availabilityError($failure);
}
availabilityShell('doctor', 'appointments', 'Appointments', 'Manage booked appointments and patient-approved changes.', ob_get_clean(), $error);
