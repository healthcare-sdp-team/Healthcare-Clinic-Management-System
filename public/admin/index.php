<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('admin');
require_once __DIR__ . '/../../app/views/availability-shared.php';

$path = '/admin/index.php';
$tabs = ['schedules' => 'Doctor Schedules', 'leave' => 'Doctor Leave Requests', 'clinics' => 'Clinic Availability'];
$tab = availabilityQuery('tab', 'schedules');
$tab = isset($tabs[$tab]) ? $tab : 'schedules';
$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$escape = 'dashboardEscape';
$error = availabilityWrite($path, static function (string $action) use ($days): void {
    switch ($action) {
        case 'approval':
            availabilityRpc('decide_clinic_leave', ['request' => availabilityField('request'),
                'decision' => availabilityField('decision'), 'notes' => availabilityField('notes')]);
            break;
        case 'assignment':
            availabilityRpc('set_doctor_clinic_assignment', ['doctor' => availabilityField('doctor'),
                'clinic_service' => availabilityField('service'), 'enable' => availabilityField('enable') === 'yes']);
            break;
        case 'clinic':
            $hours = [];
            foreach ($days as $number => $name) {
                $hours[$number] = availabilityPeriods('day' . $number);
            }
            availabilityRpc('configure_clinic_availability', ['clinic' => availabilityField('clinic'),
                'hours' => (object) $hours, 'services' => array_values((array) ($_POST['services'] ?? []))]);
            break;
        default:
            throw new SupabaseException('Unsupported scheduling action.');
    }
});
ob_start();
try {
    $doctors = array_column(availabilityRows('doctor_profiles', ['select' => 'id,full_name,doctor_code', 'order' => 'full_name,id']), null, 'id');
    $clinics = array_column(availabilityRows('clinics', ['select' => 'id,name,operating_hours,timezone,status', 'order' => 'name,id']), null, 'id');
    $doctorId = availabilityUuid(availabilityQuery('doctor')) ?? '';
    $clinicId = availabilityUuid(availabilityQuery('clinic')) ?? '';
    $doctorOptions = array_map(static fn(array $d): string => $d['full_name'] . ' · ' . $d['doctor_code'], $doctors);
    $clinicOptions = array_map(static fn(array $c): string => $c['name'], $clinics);
    $day = availabilityDate(availabilityQuery('day'));
    $status = availabilityQuery('status');
    $search = trim(availabilityQuery('q'));
    $clinic = $clinics[$clinicId] ?? null;
    if ($tab === 'clinics' && $clinic === null && $clinics) {
        $clinicId = array_key_first($clinics);
        $clinic = $clinics[$clinicId];
    }
    $doctorScope = $doctorId === '' ? [] : ['doctor_id' => 'eq.' . $doctorId];
    $clinicScope = $clinicId === '' ? [] : ['clinic_id' => 'eq.' . $clinicId];
    $scope = $doctorScope + $clinicScope;
    $matches = static function (string $doctor, ?string $clinic) use ($doctorOptions, $clinicOptions, $search): bool {
        return $search === '' || stripos(($doctorOptions[$doctor] ?? '') . ' ' . ($clinicOptions[$clinic ?? ''] ?? ''), $search) !== false;
    };
    ?>
    <nav class="av-tabs" aria-label="Admin scheduling">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="?tab=<?= $key ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" class="av-card">
        <input type="hidden" name="tab" value="<?= $tab ?>">
        <div class="av-inline">
            <?php if ($tab !== 'clinics'): ?>
                <label>Search doctor or clinic <input type="search" name="q" value="<?= $escape($search) ?>"></label>
                <label>Doctor <select name="doctor"><?php availabilityOptions(['' => 'All doctors'] + $doctorOptions, $doctorId); ?></select></label>
            <?php endif; ?>
            <label>Clinic <select name="clinic"><?php availabilityOptions(($tab === 'clinics' ? [] : ['' => 'All clinics']) + $clinicOptions, $clinicId); ?></select></label>
            <?php if ($tab === 'leave'): ?>
                <label>Status <select name="status"><?php availabilityOptions([
                    '' => 'All statuses', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected',
                    'withdrawn' => 'Withdrawn', 'active' => 'Legacy active', 'cancelled' => 'Legacy cancelled',
                ], $status); ?></select></label>
            <?php endif; ?>
            <?php if ($tab !== 'clinics'): ?>
                <label><?= $tab === 'leave' ? 'Includes date' : 'Slot date' ?>
                    <input type="date" name="day" value="<?= $escape($tab === 'leave' ? (calendarDate(availabilityQuery('day'), true) ?? '') : $day->format('Y-m-d')) ?>">
                </label>
            <?php endif; ?>
            <?= availabilityButton('Apply filters', 'outline') ?>
        </div>
    </form>

    <?php if ($tab === 'leave'):
        $leaveQuery = $scope + ['order' => 'created_at.desc,id'];
        if (in_array($status, ['pending', 'approved', 'rejected', 'withdrawn', 'active', 'cancelled'], true)) {
            $leaveQuery['status'] = 'eq.' . $status;
        }
        if (calendarDate(availabilityQuery('day'), true) !== null) {
            $leaveQuery += ['start_date' => 'lte.' . $day->format('Y-m-d'), 'end_date' => 'gte.' . $day->format('Y-m-d')];
        }
        $leaves = array_filter(availabilityRows('doctor_leaves', $leaveQuery),
            static fn(array $l): bool => $matches($l['doctor_id'], $l['clinic_id']));
        $reviewId = availabilityUuid(availabilityQuery('review'));
        ?>
        <?php if (!$leaves): ?><section class="av-card"><p>No leave requests match these filters.</p></section><?php endif; ?>
        <?php foreach ($leaves as $leave): ?>
            <article class="av-card">
                <div class="av-toolbar">
                    <h2><?= $escape($doctorOptions[$leave['doctor_id']] ?? 'Doctor') ?> · <?= $escape($clinicOptions[$leave['clinic_id'] ?? ''] ?? 'All clinics') ?></h2>
                    <?= renderBadge(['status' => $leave['status']]) ?>
                </div>
                <p><?= $escape($leave['leave_type'] ?? 'Leave') ?> · <?= $escape($leave['start_date'] . ' – ' . $leave['end_date']) ?> ·
                    <?= availabilityDate($leave['start_date'])->diff(availabilityDate($leave['end_date']))->days + 1 ?> days</p>
                <p><?= $escape($leave['reason'] ?? '') ?></p>
                <small>Request <?= $escape($leave['id']) ?> · Submitted <?= $escape(availabilityLocal($leave['created_at'])->format('j M Y, H:i')) ?></small>
                <div class="av-inline">
                    <a href="?<?= $escape(http_build_query(['tab' => 'leave', 'review' => $leave['id']] + $_GET)) ?>#leave-<?= $escape($leave['id']) ?>">Inspect availability for this period</a>
                    <a href="?<?= $escape(http_build_query(['tab' => 'schedules', 'doctor' => $leave['doctor_id'], 'clinic' => $leave['clinic_id'],
                        'day' => $leave['start_date']])) ?>">View doctor schedule</a>
                </div>
                <?php if ($reviewId === $leave['id']):
                    $reviewSlots = availabilityLeaveSlots($leave['doctor_id'], $leave['clinic_id'], $leave['start_date'], $leave['end_date'], false);
                    $statusCounts = array_count_values(array_column($reviewSlots, 'status'));
                    ?>
                    <section class="av-day" id="leave-<?= $escape($leave['id']) ?>">
                        <h3>Availability during the requested period</h3>
                        <div class="av-inline">
                            <?php foreach (['available', 'booked', 'held', 'blocked'] as $key): ?>
                                <?= renderBadge(['status' => $key, 'label' => ucfirst($key) . ' · ' . ($statusCounts[$key] ?? 0)]) ?>
                            <?php endforeach; ?>
                        </div>
                        <?php if (empty($statusCounts['booked']) && empty($statusCounts['held'])): ?>
                            <p>No booked or held slots were found.</p>
                        <?php else: ?>
                            <ul class="av-slot-list">
                            <?php foreach ($reviewSlots as $slot): if (!in_array($slot['status'], ['booked', 'held'], true)) { continue; } ?>
                                <li><?= $escape(availabilityLocal($slot['start_at'])->format('D, j M Y, H:i')) ?>
                                    <?= renderBadge(['status' => $slot['status']]) ?></li>
                            <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($leave['reviewed_at']): ?>
                    <p>Reviewed <?= $escape(availabilityLocal($leave['reviewed_at'])->format('j M Y, H:i')) ?> · Admin <?= $escape($leave['reviewed_by']) ?></p>
                    <?php if ($leave['rejection_reason']): ?><p><?= $escape($leave['rejection_reason']) ?></p><?php endif; ?>
                <?php endif; ?>
                <?php if ($leave['status'] === 'pending'): ?>
                    <div class="av-grid">
                        <form method="post" data-confirm="Approve this leave request?">
                            <?php availabilityForm('approval', ['request' => $leave['id'], 'decision' => 'approved']); ?>
                            <?= availabilityButton('Approve leave') ?>
                        </form>
                        <form method="post" class="av-inline" data-confirm="Reject this leave request and reopen eligible slots?">
                            <?php availabilityForm('approval', ['request' => $leave['id'], 'decision' => 'rejected']); ?>
                            <label>Rejection reason <input name="notes" required maxlength="1000"></label>
                            <?= availabilityButton('Reject leave', 'danger') ?>
                        </form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>

    <?php elseif ($tab === 'clinics' && $clinic !== null):
        $services = array_column(availabilityRows('healthcare_services', ['select' => 'id,name', 'status' => 'eq.active', 'order' => 'name,id']), 'name', 'id');
        $clinicServices = availabilityRows('clinic_services', ['clinic_id' => 'eq.' . $clinicId, 'status' => 'eq.active', 'select' => 'id,service_id']);
        $serviceOptions = [];
        foreach ($clinicServices as $service) {
            if (isset($services[$service['service_id']])) {
                $serviceOptions[$service['id']] = $services[$service['service_id']];
            }
        }
        $assignments = $serviceOptions ? availabilityRows('doctor_clinic_assignments', [
            'select' => 'id,doctor_id,clinic_service_id', 'status' => 'eq.active',
            'clinic_service_id' => 'in.(' . implode(',', array_keys($serviceOptions)) . ')',
        ]) : [];
        ?>
        <form method="post" class="av-card">
            <?php availabilityForm('clinic', ['clinic' => $clinicId]); ?>
            <h2><?= $escape($clinic['name']) ?> operating hours</h2>
            <small><?= $escape($clinic['timezone']) ?></small>
            <div class="av-grid">
                <?php foreach ($days as $n => $name): ?>
                    <fieldset><legend><?= $name ?></legend><?php availabilityPeriodEditor('day' . $n, 'Operating period', $clinic['operating_hours'][$n] ?? []); ?></fieldset>
                <?php endforeach; ?>
            </div>
            <fieldset><legend>Supported consultation types and services</legend>
                <?php foreach ($services as $id => $name): ?>
                    <label class="av-check"><input type="checkbox" name="services[]" value="<?= $escape($id) ?>"
                        <?= in_array($id, array_column($clinicServices, 'service_id'), true) ? 'checked' : '' ?>> <?= $escape($name) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <?= availabilityButton('Save clinic availability') ?>
        </form>
        <section class="av-card">
            <h2>Doctor assignments</h2>
            <?php if ($serviceOptions && $doctorOptions): ?>
                <form method="post" class="av-inline">
                    <?php availabilityForm('assignment', ['enable' => 'yes']); ?>
                    <label>Doctor <select name="doctor" required><?php availabilityOptions($doctorOptions, ''); ?></select></label>
                    <label>Clinic service <select name="service" required><?php availabilityOptions($serviceOptions, ''); ?></select></label>
                    <?= availabilityButton('Assign doctor') ?>
                </form>
            <?php else: ?><p>Assign an active service to this clinic before adding doctors.</p><?php endif; ?>
            <?php foreach ($assignments as $assignment): ?>
                <div class="av-day av-toolbar">
                    <span><?= $escape(($doctorOptions[$assignment['doctor_id']] ?? 'Doctor') . ' · ' . $serviceOptions[$assignment['clinic_service_id']]) ?></span>
                    <form method="post" data-confirm="End this doctor’s clinic service assignment?">
                        <?php availabilityForm('assignment', ['enable' => 'no', 'doctor' => $assignment['doctor_id'], 'service' => $assignment['clinic_service_id']]); ?>
                        <?= availabilityButton('End assignment', 'outline') ?>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>

    <?php elseif ($tab === 'schedules'):
        $assignments = availabilityRows('doctor_clinic_assignments', $doctorScope + [
            'select' => 'id,doctor_id,clinic_services!inner(id,clinic_id,healthcare_services(name))',
            'status' => 'eq.active',
        ] + ($clinicId === '' ? [] : ['clinic_services.clinic_id' => 'eq.' . $clinicId]));
        $groups = [];
        foreach ($assignments as $a) {
            $k = $a['clinic_services'];
            if ($matches($a['doctor_id'], $k['clinic_id'])) {
                $groups[$a['doctor_id']][$k['clinic_id']][$k['id']] = $k['healthcare_services']['name'] ?? 'Service';
            }
        }
        $schedules = $settings = $slots = $leaveCounts = [];
        if ($groups) {
            foreach (availabilityRows('doctor_schedules', $scope + ['is_active' => 'eq.true', 'order' => 'day_of_week,schedule_date,start_time,id']) as $row) {
                $schedules[$row['doctor_id']][$row['clinic_id']][] = $row;
            }
            foreach (availabilityRows('doctor_clinic_consultation_settings', $scope + ['order' => 'doctor_id,clinic_id']) as $row) {
                $settings[$row['doctor_id']][$row['clinic_id']] = $row;
            }
            foreach (availabilityRows('appointment_slots', $scope + ['select' => 'id,doctor_id,clinic_id,start_at,end_at,status',
                'and' => '(start_at.gte.' . $day->format(DATE_ATOM) . ',start_at.lt.' . $day->modify('+1 day')->format(DATE_ATOM) . ')',
                'order' => 'start_at,id']) as $row) {
                if ($row['status'] !== 'expired' || availabilityLocal($row['start_at']) <= new DateTimeImmutable()) {
                    $slots[$row['doctor_id']][$row['clinic_id']][] = $row;
                }
            }
            foreach (availabilityRows('doctor_leaves', $scope + ['start_date' => 'lte.' . $day->format('Y-m-d'),
                'end_date' => 'gte.' . $day->format('Y-m-d'), 'status' => 'in.(pending,approved,active)']) as $row) {
                $leaveCounts[$row['doctor_id']][$row['clinic_id'] ?? ''][] = $row['status'];
            }
        }
        ?>
        <?php if (!$groups): ?><section class="av-card"><p>No active doctor clinic assignments match these filters.</p></section><?php endif; ?>
        <?php foreach ($groups as $doctor => $locations): foreach ($locations as $location => $serviceNames):
            $configured = $settings[$doctor][$location] ?? null;
            ?>
            <article class="av-card">
                <h2><?= $escape(($doctorOptions[$doctor] ?? 'Doctor') . ' · ' . ($clinicOptions[$location] ?? 'Clinic')) ?></h2>
                <p><?= $escape(implode(', ', $serviceNames)) ?></p>
                <?php if ($configured): ?>
                    <p><?= (int) $configured['slot_duration'] ?> minutes · <?= $escape(implode(', ', array_intersect_key($serviceNames, array_flip($configured['clinic_service_ids'])))) ?></p>
                <?php endif; ?>
                <?php if (empty($schedules[$doctor][$location])): ?><p>No working schedule has been configured.</p><?php endif; ?>
                <?php foreach ($schedules[$doctor][$location] ?? [] as $row): ?>
                    <div class="av-day">
                        <h3><?= $escape($row['schedule_date'] ?? $days[$row['day_of_week']]) ?>
                            <?= $row['schedule_date'] === null ? '' : renderBadge(['status' => 'date exception']) ?></h3>
                        <?php if ($row['is_working']): ?>
                            <p><?= $escape(availabilityTimes([['start' => $row['start_time'], 'end' => $row['end_time']]])) ?>
                                · <?= (int) $row['slot_duration'] ?> minutes
                                <?php if ($row['break_times']): ?> · Break <?= $escape(availabilityTimes($row['break_times'])) ?><?php endif; ?></p>
                            <small><?= $escape(implode(', ', $row['clinic_service_ids'] ? array_intersect_key($serviceNames, array_flip($row['clinic_service_ids'])) : $serviceNames)) ?></small>
                        <?php else: ?><p>Non-working day</p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <details class="av-day">
                    <summary>Slots on <?= $escape($day->format('j F Y')) ?> (<?= count($slots[$doctor][$location] ?? []) ?>)</summary>
                    <?php foreach (array_merge($leaveCounts[$doctor][$location] ?? [], $leaveCounts[$doctor][''] ?? []) as $leaveStatus): ?>
                        <?= renderBadge(['status' => $leaveStatus === 'pending' ? 'pending leave' : 'approved leave']) ?>
                    <?php endforeach; ?>
                    <ul class="av-slot-list">
                        <?php foreach ($slots[$doctor][$location] ?? [] as $slot): ?>
                            <li><?= $escape(availabilityLocal($slot['start_at'])->format('H:i') . '–' . availabilityLocal($slot['end_at'])->format('H:i')) ?>
                                <?= renderBadge(['status' => $slot['status']]) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            </article>
        <?php endforeach; endforeach; ?>
    <?php else: ?><section class="av-card"><p>No clinic records are available.</p></section><?php endif;
} catch (SupabaseException $failure) {
    ob_clean();
    $error = availabilityError($failure);
}
availabilityShell('admin', $tab, $tabs[$tab], 'Review doctor availability, manage leave decisions and configure clinic schedules.', ob_get_clean(), $error);
