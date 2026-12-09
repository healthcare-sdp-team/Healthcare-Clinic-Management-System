<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
$account = requireAccount('doctor');
require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/services/doctor-date-time.php';

$path = '/doctor/availability.php';
$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$tabs = ['calendar' => 'Calendar', 'weekly' => 'Weekly Schedule', 'settings' => 'Consultation Settings',
    'exceptions' => 'Date Exceptions', 'leave' => 'Leave Management'];
$tab = availabilityQuery('tab', 'calendar');
$tab = isset($tabs[$tab]) ? $tab : 'calendar';
$now = doctorLocalTime();
$today = doctorCalendarDate(null, $now);
$date = doctorCalendarDate(availabilityQuery('day'), $now);
$horizon = $today->modify('+30 days');
$day = $date->format('Y-m-d');
$escape = 'dashboardEscape';
$error = null;
ob_start();
try {
    $profile = availabilityRows('doctor_profiles', ['select' => 'id', 'account_id' => 'eq.' . $account['id']])[0] ?? null;
    $scope = ['doctor_id' => 'eq.' . ($profile['id'] ?? '00000000-0000-0000-0000-000000000000')];
    $clinics = [];
    foreach (availabilityRows('doctor_clinic_assignments', $scope + [
        'select' => 'clinic_services!inner(id,status,clinics!inner(id,name,timezone,operating_hours,status),healthcare_services!inner(name,status))',
        'status' => 'eq.active',
    ]) as $assignment) {
        $service = $assignment['clinic_services'];
        $item = $service['clinics'];
        if ($service['status'] === 'active' && $item['status'] === 'active' && $service['healthcare_services']['status'] === 'active') {
            $clinics[$item['id']] ??= $item + ['services' => []];
            $clinics[$item['id']]['services'][$service['id']] = $service['healthcare_services']['name'];
        }
    }
    uasort($clinics, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    $clinicId = availabilityQuery('clinic');
    if (!isset($clinics[$clinicId])) {
        $clinicId = in_array($tab, ['calendar', 'leave'], true) ? '' : (array_key_first($clinics) ?? '');
    }
    $clinic = $clinics[$clinicId] ?? null;
    $scheduleRows = availabilityRows('doctor_schedules', $scope + ['is_active' => 'eq.true', 'order' => 'start_time,id']);
    $schedules = [];
    foreach ($scheduleRows as $row) {
        $schedules[$row['clinic_id']][$row['schedule_date'] ?? $row['day_of_week']][] = $row;
    }
    $leaves = availabilityRows('doctor_leaves', $scope + ['order' => 'created_at.desc,id']);
    $settings = $clinic === null ? [] : (availabilityRows('doctor_clinic_consultation_settings', $scope + [
        'clinic_id' => 'eq.' . $clinicId, 'order' => 'doctor_id',
    ])[0] ?? []);
    if (!$settings && $clinic !== null) {
        foreach ($scheduleRows as $row) {
            if ($row['clinic_id'] === $clinicId) {
                $settings = $row;
                break;
            }
        }
    }
    $services = $clinic['services'] ?? [];
    $serviceIds = array_values(array_intersect(($settings['clinic_service_ids'] ?? []) ?: array_keys($services), array_keys($services)));
    $duration = $settings['slot_duration'] ?? 15;

    $error = availabilityWrite($path, static function (string $action) use ($clinics, $schedules, $clinicId, $serviceIds, $duration): void {
        $target = availabilityField('clinic', $clinicId);
        if ($action === 'slot') {
            availabilityRpc('set_doctor_slot_block', ['slot' => availabilityField('slot'), 'expected_version' => (int) availabilityField('version'),
                'reason' => availabilityField('mode') === 'unblock' ? null : (availabilityField('reason') ?: 'Manually blocked')]);
            return;
        }
        if ($action === 'withdraw') {
            availabilityRpc('decide_clinic_leave', ['request' => availabilityField('request'), 'decision' => 'withdrawn']);
            return;
        }
        if ($action === 'read-notification') {
            availabilityRpc('mark_doctor_module_notification_read', ['notification' => availabilityField('notification')]);
            return;
        }
        if (!isset($clinics[$target])) {
            throw new SupabaseException('Clinic unavailable', apiCode: '22023', apiMessage: 'Select an assigned clinic.');
        }
        if ($action === 'leave') {
            availabilityRpc('request_clinic_leave', ['clinic' => $target, 'starts' => availabilityField('starts'),
                'ends' => availabilityField('ends'), 'kind' => availabilityField('kind'), 'justification' => availabilityField('reason')]);
            return;
        }
        if ($action === 'settings') {
            $selected = array_values(array_intersect((array) ($_POST['services'] ?? []), array_keys($clinics[$target]['services'])));
            availabilityRpc('save_clinic_consultation_settings', ['clinic' => $target, 'duration' => (int) availabilityField('duration'), 'services' => $selected]);
            return;
        }
        $id = availabilityUuid(availabilityField('schedule'));
        $kind = $action === 'weekly' ? 'weekly' : 'exception';
        $key = $kind === 'weekly' ? (int) availabilityField('weekday') : availabilityField('date');
        $stored = null;
        foreach ($schedules[$target][$key] ?? [] as $row) {
            if ($row['id'] === $id) {
                $stored = $row;
                break;
            }
        }
        if (!in_array($action, ['weekly', 'exception', 'remove'], true) || ($id !== null && $stored === null)
            || ($action === 'remove' && $stored === null)) {
            throw new SupabaseException('Schedule unavailable', apiCode: '40001', apiMessage: 'Schedule unavailable. Refresh and try again.');
        }
        $working = $kind === 'exception' || availabilityField('working') === 'on';
        $remove = $action === 'remove';
        $enabled = !$remove && ($working || count($schedules[$target][$key] ?? []) <= 1);
        availabilityRpc('save_doctor_schedule', [
            'schedule' => $id, 'expected_version' => $id === null ? null : (int) availabilityField('version'),
            'clinic' => $target, 'kind' => $kind, 'weekday' => $kind === 'weekly' ? $key : null,
            'on_date' => $kind === 'exception' ? $key : null,
            'starts' => $remove ? $stored['start_time'] : ($working ? availabilityField('starts') : null),
            'ends' => $remove ? $stored['end_time'] : ($working ? availabilityField('ends') : null),
            'duration' => $duration, 'breaks' => $remove ? $stored['break_times'] : ($working ? availabilityPeriods('break') : []),
            'working' => $remove ? $stored['is_working'] : $working, 'enabled' => $enabled, 'services' => $serviceIds,
        ]);
    });
    $clinicOptions = array_map(static fn(array $row): string => $row['name'], $clinics);
    $visible = $clinic === null ? $clinics : [$clinicId => $clinic];
    $overview = $clinicId === '' ? $scope : $scope + ['clinic_id' => 'eq.' . $clinicId];
    $pending = array_filter($leaves, static fn(array $l): bool => $l['status'] === 'pending' && ($clinicId === '' || $l['clinic_id'] === $clinicId));
    $slots = $tab === 'calendar' ? availabilityRows('appointment_slots', $overview + [
        'select' => 'id,clinic_id,start_at,end_at,status,version,blocked_reason,hold_expires_at',
        'or' => '(and(start_at.gte.' . $today->format(DATE_ATOM) . ',start_at.lt.' . $horizon->format(DATE_ATOM)
            . '),and(start_at.gte.' . $date->format(DATE_ATOM) . ',start_at.lt.' . $date->modify('+1 day')->format(DATE_ATOM) . '))',
        'order' => 'start_at,id',
    ]) : [];
    $slotCounts = ['available' => 0, 'booked' => 0, 'held' => 0, 'blocked' => 0];
    $daySlots = [];
    foreach ($slots as $slot) {
        $local = doctorLocalTime($slot['start_at']);
        if ($slot['status'] === 'expired' && $local > $now) {
            continue;
        }
        if ($local <= $now && in_array($slot['status'], ['available', 'held', 'blocked'], true)) {
            $slot['status'] = 'expired';
        }
        if ($local > $now && $local < $horizon && isset($slotCounts[$slot['status']])) {
            $slotCounts[$slot['status']]++;
        }
        if ($local->format('Y-m-d') === $day) {
            $daySlots[$slot['clinic_id']][] = $slot;
        }
    }
    ?>
    <section class="av-card av-toolbar" aria-label="Availability filters">
        <form method="get" class="av-inline">
            <input type="hidden" name="tab" value="<?= $escape($tab) ?>">
            <input type="hidden" name="day" value="<?= $escape($day) ?>">
            <label>Assigned clinic <select name="clinic"><?php availabilityOptions(
                (in_array($tab, ['calendar', 'leave'], true) ? ['' => 'All assigned clinics'] : []) + $clinicOptions, $clinicId
            ); ?></select></label>
            <?= availabilityButton('Apply', 'outline') ?>
        </form>
        <?= renderBadge(['status' => 'pending', 'label' => count($pending) . ' pending leave']) ?>
    </section>
    <nav class="av-tabs" aria-label="Availability sections">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="?<?= $escape(http_build_query(['tab' => $key, 'clinic' => $clinicId, 'day' => $day])) ?>"
               <?= $key === $tab ? 'aria-current="page"' : '' ?>><?= $escape($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$clinics): ?>
        <section class="av-card"><h2>No clinics assigned</h2><p>An administrator can assign you to a clinic service.</p></section>
    <?php endif; ?>
    <?php if ($clinic !== null): ?>
        <details class="av-card">
            <summary>Clinic operating hours and services</summary>
            <dl class="av-hours">
                <?php foreach ($days as $n => $name): ?>
                    <div><dt><?= $name ?></dt><dd><?= $escape(availabilityTimes($clinic['operating_hours'][$n] ?? []) ?: 'Closed') ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p><?= $escape(implode(', ', $clinic['services'])) ?></p>
            <small><?= $escape($clinic['timezone']) ?></small>
        </details>
    <?php endif; ?>

    <?php if ($tab === 'calendar' && $clinics):
        $events = [];
        $first = $date->modify('first day of previous month');
        $last = $date->modify('last day of next month');
        $effective = static fn(string $id, DateTimeImmutable $at): array => $schedules[$id][$at->format('Y-m-d')]
            ?? $schedules[$id][(int) $at->format('N')] ?? [];
        foreach ($visible as $id => $item) {
            for ($at = $first; $at <= $last; $at = $at->modify('+1 day')) {
                $on = $at->format('Y-m-d');
                $forDay = array_filter($effective($id, $at), static fn(array $row): bool => $row['is_working']);
                $restrictions = array_values(array_filter($leaves, static fn(array $l): bool =>
                    ($l['clinic_id'] === null || $l['clinic_id'] === $id) && in_array($l['status'], ['pending', 'approved', 'active'], true)
                    && $l['start_date'] <= $on && $l['end_date'] >= $on));
                $status = $restrictions ? ($restrictions[0]['status'] === 'pending' ? 'Pending leave' : 'Approved leave')
                    : ($forDay ? (isset($schedules[$id][$on]) ? 'Date exception' : 'Available') : 'Non-working day');
                $events[] = ['title' => $item['name'] . ' · ' . ($status === 'Available'
                    ? availabilityTimes(array_map(static fn(array $s): array => ['start' => $s['start_time'], 'end' => $s['end_time']], $forDay))
                    : $status), 'status' => $status, 'start' => $on, 'allDay' => true, 'info' => ['day' => $on]];
            }
        }
        $appointments = array_column(availabilityRows('appointments', $scope + [
            'select' => 'id,slot_id,appointment_code,status',
            'status' => 'neq.cancelled',
            'and' => '(appointment_start.gte.' . $date->format(DATE_ATOM) . ',appointment_start.lt.' . $date->modify('+1 day')->format(DATE_ATOM) . ')',
            'order' => 'appointment_start,id',
        ]), null, 'slot_id');
        ?>
        <div class="av-stats" aria-label="Next 30 days">
            <?php
            $style = ['available' => ['calendar', 'green'], 'booked' => ['calendar-check', 'blue'],
                'held' => ['clock', 'orange'], 'blocked' => ['calendar-x', 'red']];
            foreach ($slotCounts as $status => $count) {
                echo renderStatCard(['label' => ucfirst($status), 'value' => $count, 'text' => 'Next 30 days',
                    'icon' => $style[$status][0], 'color' => $style[$status][1], 'hover' => false]);
            }
            ?>
        </div>
        <section class="av-card" data-availability-calendar
                 data-first-day="<?= $escape($first->format('Y-m-d')) ?>" data-last-day="<?= $escape($last->format('Y-m-d')) ?>">
            <?= renderCalendarAssets('/assets') ?>
            <?= renderCalendar(['title' => 'Clinic calendar', 'events' => $events, 'initialDate' => $day, 'timeZone' => DOCTOR_CLINIC_TIME_ZONE,
                'views' => ['dayGridMonth', 'timeGridWeek', 'listWeek'], 'mobileView' => 'listWeek', 'eventClickable' => true]) ?>
        </section>
        <section class="av-card" id="daily">
            <div class="av-toolbar">
                <h2><?= $escape($date->format('l, j F Y')) ?></h2>
                <form class="av-inline" method="get"><input type="hidden" name="clinic" value="<?= $escape($clinicId) ?>">
                    <label>Daily details <input type="date" name="day" value="<?= $escape($day) ?>"></label>
                    <?= availabilityButton('View day', 'outline') ?>
                </form>
            </div>
            <?php foreach ($visible as $id => $item): ?>
                <article class="av-day">
                    <h3><?= $escape($item['name']) ?></h3>
                    <?php foreach ($leaves as $l):
                        if (($l['clinic_id'] === null || $l['clinic_id'] === $id) && in_array($l['status'], ['pending', 'approved', 'active'], true)
                            && $l['start_date'] <= $day && $l['end_date'] >= $day): ?>
                            <?= renderBadge(['status' => $l['status'] === 'pending' ? 'pending leave' : 'approved leave']) ?>
                        <?php endif; endforeach; ?>
                    <?php if (isset($schedules[$id][$day])): ?><?= renderBadge(['status' => 'date exception']) ?><?php endif; ?>
                    <?php $working = array_filter($effective($id, $date), static fn(array $row): bool => $row['is_working']); ?>
                    <?php if (!$working): ?><p>Non-working day</p><?php endif; ?>
                    <?php foreach ($working as $row): ?>
                        <p><?= $escape(availabilityTimes([['start' => $row['start_time'], 'end' => $row['end_time']]])) ?>
                            <?php if ($row['break_times']): ?> · Break <?= $escape(availabilityTimes($row['break_times'])) ?><?php endif; ?></p>
                    <?php endforeach; ?>
                    <?php if (empty($daySlots[$id])): ?><p>No appointment slots for this day.</p><?php endif; ?>
                    <ul class="av-slot-list">
                    <?php foreach ($daySlots[$id] ?? [] as $slot): ?>
                        <li><span><?= $escape(doctorLocalTime($slot['start_at'])->format('H:i') . '–' . doctorLocalTime($slot['end_at'])->format('H:i')) ?></span>
                            <?= renderBadge(['status' => $slot['status']]) ?>
                            <?php if (isset($appointments[$slot['id']])): ?>
                                <a href="/doctor/appointments.php?appointment=<?= $escape($appointments[$slot['id']]['id']) ?>"><?= $escape($appointments[$slot['id']]['appointment_code']) ?></a>
                                <?= renderBadge(['status' => $appointments[$slot['id']]['status']]) ?>
                            <?php endif; ?>
                            <?php if (in_array($slot['status'], ['available', 'blocked'], true)): ?>
                                <form method="post" class="av-inline" data-confirm="<?= $slot['status'] === 'blocked' ? 'Make this slot bookable again?' : 'Block this appointment slot?' ?>"
                                      data-confirm-label="<?= $slot['status'] === 'blocked' ? 'Unblock slot' : 'Block slot' ?>">
                                    <?php availabilityForm('slot', ['slot' => $slot['id'], 'version' => $slot['version'],
                                        'mode' => $slot['status'] === 'blocked' ? 'unblock' : 'block']); ?>
                                    <?php if ($slot['status'] === 'available'): ?>
                                        <span data-alert-input-wrap><input name="reason" maxlength="200" aria-label="Block reason"
                                            placeholder="Block reason" data-alert-input="Block reason (optional)"></span>
                                    <?php else: ?><small><?= $escape($slot['blocked_reason'] ?? '') ?></small><?php endif; ?>
                                    <?= availabilityButton($slot['status'] === 'blocked' ? 'Unblock' : 'Block', 'outline') ?>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                </article>
            <?php endforeach; ?>
        </section>
    <?php elseif ($tab === 'settings' && $clinic !== null): ?>
        <form class="av-card" method="post">
            <?php availabilityForm('settings', ['clinic' => $clinicId]); ?>
            <h2>Consultation settings</h2>
            <label>Consultation duration <select name="duration"><?php availabilityOptions([15 => '15 minutes', 20 => '20 minutes', 30 => '30 minutes', 60 => '60 minutes'], (string) $duration); ?></select></label>
            <fieldset><legend>Consultation types and services</legend>
                <?php foreach ($services as $id => $service): ?>
                    <label class="av-check"><input type="checkbox" name="services[]" value="<?= $escape($id) ?>"
                        <?= in_array($id, $serviceIds, true) ? 'checked' : '' ?>> <?= $escape($service) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <?= availabilityButton('Save consultation settings') ?>
        </form>
    <?php elseif (in_array($tab, ['weekly', 'exceptions'], true) && $clinic !== null):
        $renderEditor = static function (string $kind, string $title, ?array $row, int $weekday = 0) use ($clinicId, $today, $escape): void {
            $exception = $kind === 'exception';
            ?>
            <form method="post" class="av-card av-editor" data-working-editor>
                <h3><?= $escape($title) ?></h3>
                <input type="hidden" name="csrf" value="<?= $escape(AuthService::csrf()) ?>">
                <input type="hidden" name="clinic" value="<?= $escape($clinicId) ?>">
                <input type="hidden" name="schedule" value="<?= $escape($row['id'] ?? '') ?>">
                <input type="hidden" name="version" value="<?= (int) ($row['version'] ?? 0) ?>">
                <?php if ($exception): ?>
                    <label>Date <input type="date" name="date" value="<?= $escape($row['schedule_date'] ?? '') ?>"
                        min="<?= $today->format('Y-m-d') ?>" <?= $row ? 'readonly' : '' ?> required></label>
                <?php else: ?>
                    <input type="hidden" name="weekday" value="<?= $weekday ?>">
                    <label class="av-check"><input type="checkbox" name="working" <?= ($row['is_working'] ?? false) ? 'checked' : '' ?>> Working day</label>
                <?php endif; ?>
                <div data-working-hours>
                    <div class="av-inline">
                        <label>Start <input type="time" name="starts" value="<?= $escape(substr($row['start_time'] ?? '', 0, 5)) ?>"></label>
                        <label>End <input type="time" name="ends" value="<?= $escape(substr($row['end_time'] ?? '', 0, 5)) ?>"></label>
                    </div>
                    <?php availabilityPeriodEditor('break', 'Break', $row['break_times'] ?? []); ?>
                </div>
                <div class="av-inline">
                    <?= renderButton(['text' => 'Save', 'type' => 'submit', 'name' => 'action', 'value' => $kind, 'variant' => 'primary', 'size' => 'small']) ?>
                    <?php if ($exception && $row): ?>
                        <button class="ui-btn ui-btn--outline ui-btn--small" name="action" value="remove"
                                data-confirm="Remove this exception and restore the usual schedule?"
                                data-confirm-label="Remove exception" data-confirm-danger>Remove exception</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php
        };
        ?>
        <div class="av-grid">
        <?php if ($tab === 'weekly'):
            foreach ($days as $n => $name) {
                foreach ($schedules[$clinicId][$n] ?? [null] as $row) {
                    $renderEditor('weekly', $name, $row, $n);
                }
            }
        else:
            $renderEditor('exception', 'Add a date exception', null);
            foreach ($scheduleRows as $row) {
                if ($row['clinic_id'] === $clinicId && $row['schedule_date'] !== null) {
                    if ($row['schedule_date'] >= $today->format('Y-m-d')) {
                        $renderEditor('exception', $row['schedule_date'], $row);
                    } else {
                        echo '<article class="av-card"><h3>' . $escape($row['schedule_date']) . '</h3><p>Past date exception</p></article>';
                    }
                }
            }
        endif; ?>
        </div>
    <?php elseif ($tab === 'leave'): ?>
        <?php
        $notifications = availabilityRequest('GET', 'notifications?' . http_build_query([
            'select' => 'id,title,message,created_at', 'reference_type' => 'eq.doctor_leave',
            'is_read' => 'eq.false', 'order' => 'created_at.desc,id', 'limit' => 20,
        ]));
        $leaveFrom = calendarDate(availabilityField('starts'), true);
        $leaveUntil = calendarDate(availabilityField('ends'), true);
        $leaveClinic = availabilityField('clinic');
        $conflicts = $error !== null && $leaveFrom && $leaveUntil && $leaveFrom <= $leaveUntil && isset($clinics[$leaveClinic])
            ? availabilityLeaveSlots($profile['id'], $leaveClinic, $leaveFrom, $leaveUntil, true) : [];
        ?>
        <?php if ($notifications): ?>
            <section class="av-card">
                <h2>Leave decision notifications</h2>
                <?php foreach ($notifications as $notification): ?>
                    <article class="av-day">
                        <h3><?= $escape($notification['title']) ?></h3>
                        <p><?= $escape($notification['message']) ?></p>
                        <small><?= $escape(doctorLocalTime($notification['created_at'])->format('j M Y, H:i')) ?></small>
                        <form method="post">
                            <?php availabilityForm('read-notification', ['notification' => $notification['id']]); ?>
                            <?= availabilityButton('Mark as read', 'outline') ?>
                        </form>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php if ($conflicts): ?>
            <section class="av-card">
                <h2>Appointments and holds in the requested period</h2>
                <ul class="av-slot-list">
                    <?php foreach ($conflicts as $slot): ?>
                        <li><?= $escape(doctorLocalTime($slot['start_at'])->format('D, j M Y, H:i')) ?>
                            <?= renderBadge(['status' => $slot['status']]) ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="/doctor/appointments.php">Review affected appointments</a>
            </section>
        <?php endif; ?>
        <?php if ($clinics): ?>
        <form method="post" class="av-card" data-confirm="Submit this leave request for approval?"
              data-confirm-label="Submit leave request">
            <?php availabilityForm('leave'); ?>
            <h2>Request clinic leave</h2>
            <p>Pending requests pause new bookings. <a href="/doctor/appointments.php">Review appointments</a> before submitting.</p>
            <div class="av-grid">
                <label>Clinic <select name="clinic" required><?php availabilityOptions($clinicOptions, availabilityField('clinic', $clinicId)); ?></select></label>
                <label>Leave type <input name="kind" required maxlength="80" value="<?= $escape(availabilityField('kind')) ?>"></label>
                <label>First day <input type="date" name="starts" min="<?= $today->format('Y-m-d') ?>" value="<?= $escape(availabilityField('starts')) ?>" required></label>
                <label>Last day <input type="date" name="ends" min="<?= $today->format('Y-m-d') ?>" value="<?= $escape(availabilityField('ends')) ?>" required></label>
            </div>
            <label data-alert-input-wrap>Reason <textarea name="reason" maxlength="1000" required data-alert-input="Leave reason"><?= $escape(availabilityField('reason')) ?></textarea></label>
            <?= availabilityButton('Submit for approval') ?>
        </form>
        <?php endif; ?>
        <section class="av-card">
            <h2>Leave history</h2>
            <?php
            $history = array_filter($leaves, static fn(array $l): bool => $clinicId === '' || $l['clinic_id'] === $clinicId);
            if (!$history): ?><p>No leave requests for this selection.</p><?php endif; ?>
            <?php foreach ($history as $leave): ?>
                <article class="av-day">
                    <div class="av-toolbar">
                        <h3><?= $escape($clinicOptions[$leave['clinic_id'] ?? ''] ?? ($leave['clinic_id'] ? 'Previously assigned clinic' : 'All clinics')) ?>
                            · <?= $escape($leave['leave_type'] ?? 'Leave') ?></h3>
                        <?= renderBadge(['status' => $leave['status']]) ?>
                    </div>
                    <p><?= $escape($leave['start_date'] . ' – ' . $leave['end_date']) ?> ·
                        <?= doctorLocalTime($leave['start_date'])->diff(doctorLocalTime($leave['end_date']))->days + 1 ?> days</p>
                    <p><?= $escape($leave['reason'] ?? '') ?></p>
                    <small>Request <?= $escape($leave['id']) ?> · Submitted <?= $escape(doctorLocalTime($leave['created_at'])->format('j M Y, H:i')) ?></small>
                    <?php if ($leave['reviewed_at']): ?>
                        <p>Reviewed <?= $escape(doctorLocalTime($leave['reviewed_at'])->format('j M Y, H:i')) ?>
                            <?= $escape($leave['rejection_reason'] ?? '') ?></p>
                    <?php endif; ?>
                    <?php if ($leave['status'] === 'pending'): ?>
                        <form method="post" data-confirm="Withdraw this pending leave request?" data-confirm-label="Withdraw request" data-confirm-danger>
                            <?php availabilityForm('withdraw', ['request' => $leave['id']]); ?><?= availabilityButton('Withdraw request', 'outline') ?>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif;
} catch (SupabaseException $failure) {
    ob_clean();
    $error = availabilityError($failure);
}
require_once __DIR__ . '/../../app/views/doctor/shell.php';
renderDoctorWorkspace('availability', 'Availability', 'Manage your schedules, appointment slots and leave across assigned clinics.', ob_get_clean(), $error);
