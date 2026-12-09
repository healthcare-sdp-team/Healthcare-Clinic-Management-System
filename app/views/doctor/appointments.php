<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/ui/table.php';
require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../services/doctor-date-time.php';

function doctorAppointmentStatuses(): array
{
    return ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In Progress',
        'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show'];
}

function doctorAppointmentActionLabels(): array
{
    return ['confirmed' => 'Confirm appointment', 'cancelled' => 'Cancel appointment', 'no_show' => 'Mark as no-show'];
}

function doctorAppointmentActionLinks(array $actions, callable $url, array $target, ?string $code = null): array
{
    $styles = doctorAppointmentActionStyles();
    $labels = doctorAppointmentActionLabels();
    return array_map(static fn(string $action): array => [
        'label' => $code === null ? $labels[$action] : $styles[$action]['short'],
        'accessibleLabel' => $labels[$action] . ($code === null ? '' : ' for ' . $code),
        'url' => $url($target + ['confirm' => $action]),
        'hover' => true,
    ] + $styles[$action], $actions);
}

function doctorAppointmentActionStyles(): array
{
    return [
        'confirmed' => ['short' => 'Confirm', 'variant' => 'success', 'icon' => 'circle-check'],
        'cancelled' => ['short' => 'Cancel', 'variant' => 'danger', 'icon' => 'circle-x'],
        'no_show' => ['short' => 'No-show', 'variant' => 'warning', 'icon' => 'user-x'],
    ];
}

function doctorAppointmentActions(array $appointment, DateTimeImmutable $now): array
{
    $status = $appointment['status'];
    $actions = [];
    if ($status === 'pending') {
        $actions[] = 'confirmed';
    }
    if (in_array($status, ['pending', 'confirmed'], true)
        && doctorAppointmentTime($appointment) > $now) {
        $actions[] = 'cancelled';
    }
    if ($status === 'confirmed' && $appointment['grace_elapsed'] && !$appointment['has_consultation']) {
        $actions[] = 'no_show';
    }
    return $actions;
}

function doctorAppointmentTime(array $appointment, string $field = 'appointment_start'): DateTimeImmutable
{
    return doctorLocalTime($appointment[$field]);
}

function doctorAppointmentBadge(string $status): string
{
    return renderBadge(['status' => $status, 'label' => doctorAppointmentStatuses()[$status] ?? '', 'dot' => true, 'size' => 'small']);
}

function renderDoctorAppointmentStatistics(array $statistics): void
{
    $labels = ['today' => "Today's Appointments"] + doctorAppointmentStatuses();
    $icons = ['calendar-days', 'clock', 'calendar-check', 'stethoscope', 'clipboard-list', 'calendar-x', 'users'];
    $colors = ['blue', 'orange', 'green', 'cyan', 'blue', 'red', 'purple'];
    ?>
    <section aria-label="Appointment summary">
        <div class="appointment-section-heading">
            <h2 class="type-card">Appointment summary</h2>
            <p>Today uses each clinic's local date. Status totals cover all dates.</p>
        </div>
        <div class="appointment-stats">
            <?php foreach (array_keys($labels) as $index => $key): ?>
                <?= renderStatCard(['label' => $labels[$key], 'value' => $statistics[$key],
                    'icon' => $icons[$index], 'color' => $colors[$index], 'hover' => false]) ?>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function renderDoctorAppointments(array $data, array $query, callable $url, DateTimeImmutable $month, DateTimeImmutable $today, DateTimeImmutable $now): void
{
    $escape = 'dashboardEscape';
    $calendar = $query['view'] === 'calendar';
    $optionSets = ['status' => doctorAppointmentStatuses(), 'clinic' => $data['clinics'], 'type' => $data['types']];
    natcasesort($optionSets['clinic']);
    natcasesort($optionSets['type']);
    $types = ['status' => 'Status', 'clinic' => 'Clinic', 'type' => 'Consultation type'];
    ?>
    <div class="appointment-summary">
        <?php renderDoctorAppointmentStatistics($data['statistics']); ?>
    </div>
    <section class="av-card appointment-controls" aria-label="Appointment views and filters">
        <nav class="appointment-switch" aria-label="Appointment view">
            <?php foreach (['table' => 'Table view', 'calendar' => 'Calendar view'] as $mode => $label): ?>
                <a class="ui-btn ui-btn--small ui-btn--<?= $query['view'] === $mode ? 'primary' : 'ghost' ?>"
                   <?= $query['view'] === $mode ? 'aria-current="page"' : '' ?>
                   href="<?= $escape($url(['view' => $mode, 'month' => '', 'page' => 1])) ?>">
                    <i data-lucide="<?= $mode === 'table' ? 'list' : 'calendar-days' ?>" aria-hidden="true"></i><?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form method="get" class="appointment-filters" data-appointment-submit data-alert-loading="Loading appointments…">
            <?php foreach (array_intersect_key($query, array_flip(['view', 'calendarView', 'sort', 'direction', 'pageSize'])) as $key => $value): ?>
                <input type="hidden" name="<?= $key ?>" value="<?= $escape((string) $value) ?>">
            <?php endforeach; ?>
            <label>Search <input type="search" name="q" maxlength="100" placeholder="Appointment ID or patient name" value="<?= $escape($query['q']) ?>"></label>
            <label>Appointment date <input type="date" name="date" value="<?= $escape($query['date']) ?>"></label>
            <?php foreach ($types as $key => $label): ?>
                <label><?= $label ?>
                    <select name="<?= $key ?>"><?php availabilityOptions(['' => 'All'] + $optionSets[$key], $query[$key]); ?></select>
                </label>
            <?php endforeach; ?>
            <div class="appointment-toolbar">
                <?= availabilityButton('Apply filters') ?>
                <a class="ui-btn ui-btn--small ui-btn--ghost" href="<?= $escape($url([
                    'q' => '', 'status' => '', 'clinic' => '', 'type' => '', 'date' => '', 'page' => 1,
                ])) ?>">Clear filters</a>
            </div>
            <p data-appointment-progress role="status" hidden>Loading appointments...</p>
        </form>
    </section>
    <?php if ($calendar):
        $events = [];
        foreach ($data['calendar'] as $group) {
            $events[] = ['title' => $group['count'] . ' ' . doctorAppointmentStatuses()[$group['status']],
                'start' => $group['date'], 'status' => $group['status'], 'allDay' => true];
        }
        ?>
        <section class="av-card">
            <nav class="appointment-toolbar" aria-label="Calendar month navigation">
                <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $escape($url(['month' => $month->modify('-1 month')->format('Y-m-d'), 'date' => '', 'page' => 1])) ?>">Previous month</a>
                <a class="ui-btn ui-btn--small ui-btn--ghost" href="<?= $escape($url(['month' => '', 'date' => $today->format('Y-m-d'), 'page' => 1])) ?>">Today</a>
                <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $escape($url(['month' => $month->modify('+1 month')->format('Y-m-d'), 'date' => '', 'page' => 1])) ?>">Next month</a>
            </nav>
            <div data-appointment-calendar data-day="<?= $escape($query['date']) ?>"
                 data-url="<?= $escape($url(['date' => '', 'page' => 1])) ?>">
                <?= renderCalendar(['title' => 'Appointments by clinic-local date', 'events' => $events,
                    'views' => ['dayGridMonth', 'dayGridWeek', 'dayGridDay'], 'initialView' => $query['calendarView'],
                    'mobileView' => $query['calendarView'], 'initialDate' => $query['date'], 'navigation' => false,
                    'timeZone' => DOCTOR_CLINIC_TIME_ZONE,
                    'todayButton' => false, 'interactive' => true]) ?>
            </div>
        </section>
    <?php endif; ?>
    <section class="appointment-results" aria-label="Matching appointments">
        <div class="appointment-section-heading">
            <h2 class="type-card"><?= $calendar ? $escape(doctorLocalTime($query['date'])->format('l, j F Y')) : 'Appointment records' ?></h2>
            <p><?= number_format($data['total']) ?> matching <?= $data['total'] === 1 ? 'appointment' : 'appointments' ?></p>
        </div>
        <?= renderTable([
            'id' => 'doctor-appointment-table', 'caption' => 'Appointment records', 'mode' => 'server',
            'query' => $query, 'sortKey' => $query['sort'], 'sortDirection' => $query['direction'], 'rows' => $data['rows'],
            'columns' => [
                ['key' => 'code', 'label' => 'Appointment ID', 'sortable' => true, 'render' => static fn($v, $row) => $escape($row['appointment_code'])],
                ['key' => 'patient', 'label' => 'Patient', 'type' => 'avatar', 'sortable' => true],
                ['key' => 'clinic', 'label' => 'Clinic'],
                ['key' => 'consultation_type', 'label' => 'Consultation type'],
                ['key' => 'date', 'label' => 'Date', 'sortable' => true, 'render' => static fn($v, $row) => doctorAppointmentTime($row)->format('j M Y')],
                ['key' => 'time', 'label' => 'Time (clinic local)', 'render' => static fn($v, $row) =>
                    doctorAppointmentTime($row)->format('H:i') . ' - ' . doctorAppointmentTime($row, 'appointment_end')->format('H:i')],
                ['key' => 'status', 'label' => 'Status', 'render' => 'doctorAppointmentBadge'],
            ],
            'actions' => static function (array $row) use ($url, $now): array {
                $target = ['appointment' => $row['id']];
                return [
                    ['label' => 'View', 'icon' => 'eye', 'accessibleLabel' => 'View appointment details for ' . $row['appointment_code'],
                        'url' => $url($target), 'variant' => 'primary', 'hover' => true],
                    ...doctorAppointmentActionLinks(doctorAppointmentActions($row, $now), $url, $target, $row['appointment_code']),
                ];
            },
            'pagination' => ['enabled' => true, 'currentPage' => $data['page'], 'totalRecords' => $data['total'],
                'pageSize' => $data['page_size'], 'pageSizeOptions' => [10, 25, 50]],
            'emptyState' => ['title' => 'No matching appointments',
                'description' => $calendar ? 'Choose another date or clear your filters.' : 'Clear your filters or try a different search.'],
        ]) ?>
    </section>
    <?= $calendar ? renderCalendarAssets('/assets') : '' ?>
    <?php
}

function renderAppointmentFields(array $fields, array $wide = [], ?string $status = null): void
{
    ?>
    <dl class="appointment-fields">
        <?php foreach ($fields as $label => $value): ?>
            <div<?= in_array($label, $wide, true) ? ' class="appointment-field-wide"' : '' ?>>
                <dt><?= dashboardEscape($label) ?></dt>
                <dd><?= $label === 'Status' && $status !== null
                    ? doctorAppointmentBadge($status) : dashboardEscape($value ?: 'Not recorded') ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php
}

function renderAppointmentBackLink(string $url): string
{
    return '<a class="ui-btn ui-btn--small ui-btn--ghost ui-btn--hover appointment-back" href="' . dashboardEscape($url)
        . '">' . tableIcon('arrow-left') . 'Back to appointments</a>';
}

function renderDoctorAppointmentDetails(array $appointment, array $care, bool $careError, callable $url, string $confirm, DateTimeImmutable $now): void
{
    $escape = 'dashboardEscape';
    $start = doctorAppointmentTime($appointment);
    $date = $start->format('D, j M Y');
    $time = $start->format('H:i') . '–' . doctorAppointmentTime($appointment, 'appointment_end')->format('H:i');
    $dateTime = $date . ' · ' . $time . ' (clinic local time)';
    $target = ['appointment' => $appointment['id']];
    $actions = doctorAppointmentActions($appointment, $now);
    $labels = doctorAppointmentActionLabels();
    $links = doctorAppointmentActionLinks($actions, $url, $target);
    $consultationUrl = '/doctor/consultations.php?appointment=' . rawurlencode($appointment['id']);
    if ($appointment['has_consultation']) {
        $continuing = $appointment['status'] === 'in_progress';
        $links[] = ['label' => $continuing ? 'Continue consultation' : 'View consultation',
            'icon' => $continuing ? 'arrow-right' : 'eye', 'variant' => 'primary', 'hover' => true,
            'url' => $consultationUrl . ($appointment['status'] === 'completed' ? '&view=published' : '')];
    } elseif ($appointment['status'] === 'confirmed' && $start <= $now) {
        $links[] = ['label' => 'Start consultation', 'icon' => 'stethoscope', 'variant' => 'primary',
            'hover' => true, 'url' => $consultationUrl];
    }
    ?>
    <div class="appointment-detail">
    <?= renderAppointmentBackLink($url()) ?>
    <section class="av-card appointment-detail-header">
        <div class="appointment-detail-heading">
            <div>
                <h2><?= $escape($appointment['appointment_code']) ?></h2>
                <ul class="appointment-metadata">
                    <li><?= tableIcon('calendar-days') ?><time datetime="<?= $start->format('Y-m-d') ?>"><?= $escape($date) ?></time></li>
                    <li><?= tableIcon('clock') ?><?= $escape($time) ?> <span>clinic local time</span></li>
                    <li><?= tableIcon('building-2') ?><?= $escape($appointment['clinic']) ?></li>
                </ul>
            </div>
            <?= doctorAppointmentBadge($appointment['status']) ?>
        </div>
        <?php if ($links): ?>
            <nav class="appointment-toolbar appointment-action-group" aria-label="Appointment actions">
                <?= tableActions($links) ?>
            </nav>
        <?php endif; ?>
    </section>
    <?php if (in_array($confirm, $actions, true)):
        $style = doctorAppointmentActionStyles()[$confirm]; ?>
        <div data-alert-panel <?= $confirm === 'cancelled' || $confirm === 'no_show' ? 'data-confirm-danger' : '' ?>>
            <section class="av-card appointment-confirm-panel">
                <h2 id="appointment-confirm-heading"><?= $labels[$confirm] ?></h2>
                <p data-alert-description><?= $escape($appointment['appointment_code'] . ' | ' . $appointment['patient'] . ' | ' . $dateTime) ?></p>
                <form method="post" action="<?= $escape($url($target + ['confirm' => $confirm])) ?>"
                      data-appointment-submit data-alert-loading="Saving appointment change…">
                    <?php availabilityForm($confirm, ['version' => $appointment['version']]); ?>
                    <?php if ($confirm === 'cancelled'): ?>
                        <label>Cancellation reason
                            <textarea name="reason" rows="3" maxlength="500" required data-alert-input="Cancellation reason"><?= $escape(availabilityField('reason')) ?></textarea>
                        </label>
                    <?php endif; ?>
                    <p data-appointment-progress role="status" hidden>Saving appointment change...</p>
                    <div class="appointment-toolbar appointment-action-group">
                        <a class="ui-btn ui-btn--small ui-btn--default ui-btn--hover" href="<?= $escape($url($target)) ?>" data-alert-back>Go back</a>
                        <?= renderButton(['text' => $confirm === 'cancelled' ? 'Confirm cancellation' : $labels[$confirm],
                            'variant' => $style['variant'], 'lucideIcon' => $style['icon'], 'type' => 'submit', 'size' => 'small']) ?>
                    </div>
                </form>
            </section>
        </div>
    <?php elseif ($confirm !== ''): ?>
        <p class="av-message" role="status">This action is unavailable for the current appointment.</p>
    <?php endif; ?>
    <div class="appointment-detail-grid">
        <div class="appointment-detail-column">
            <section class="av-card">
                <h2>Patient information</h2>
                <?php renderAppointmentFields(['Patient ID' => $appointment['patient_code'], 'Patient name' => $appointment['patient'],
                    'Date of birth' => $appointment['date_of_birth']
                        ? doctorAppointmentTime($appointment, 'date_of_birth')->format('j M Y') : null,
                    'Gender' => $appointment['gender'],
                    'Contact number' => $appointment['contact_number']]); ?>
            </section>
            <section class="av-card">
                <h2>Consultation history</h2>
                <?php if ($careError): ?><p class="appointment-empty" role="status">Consultation history is currently unavailable.</p>
                <?php elseif (!$care): ?><p class="appointment-empty">No previous published consultations are available.</p><?php endif; ?>
                <?php foreach ($care as $visit): ?>
                    <details class="appointment-history-entry">
                        <summary>
                            <strong><?= $escape($visit['consultation_code']) ?></strong>
                            <time datetime="<?= $escape(doctorAppointmentTime($visit, 'published_at')->format(DATE_ATOM)) ?>"><?= $escape(doctorAppointmentTime($visit, 'published_at')->format('j M Y')) ?></time>
                            <?= tableIcon('chevron-down') ?>
                        </summary>
                        <div class="appointment-history-body">
                        <?php renderAppointmentFields(['Patient summary' => $visit['patient_summary'], 'Medical advice' => $visit['medical_advice']],
                            ['Patient summary', 'Medical advice']); ?>
                        <?php if ($visit['prescriptions']): ?>
                            <h3 class="type-card">Prescriptions</h3>
                            <ul><?php foreach ($visit['prescriptions'] as $item): ?>
                                <li><?= $escape(implode(' | ', array_filter([$item['medicine_name'], $item['dosage'], $item['frequency'], $item['duration'], $item['instructions']]))) ?></li>
                            <?php endforeach; ?></ul>
                        <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </section>
        </div>
        <div class="appointment-detail-column">
            <section class="av-card">
                <h2>Appointment information</h2>
                <?php renderAppointmentFields([
                    'Appointment ID' => $appointment['appointment_code'], 'Date and time' => $dateTime, 'Clinic' => $appointment['clinic'],
                    'Consultation type' => $appointment['consultation_type'],
                    'Status' => doctorAppointmentStatuses()[$appointment['status']],
                    'Booking source' => ucfirst($appointment['booking_source']),
                    'Booking date' => doctorAppointmentTime($appointment, 'created_at')->format('j M Y, H:i'),
                ] + array_filter([
                    'Reason for visit' => $appointment['booking_reason'],
                    'Cancellation reason' => $appointment['status'] === 'cancelled' ? $appointment['cancellation_reason'] : null,
                ], static fn($value) => $value !== null && trim($value) !== ''),
                    ['Reason for visit', 'Cancellation reason'], $appointment['status']); ?>
            </section>
            <section class="av-card">
                <h2>Appointment change history</h2>
                <?php if (!$appointment['history']): ?><p class="appointment-empty">No changes have been recorded.</p><?php endif; ?>
                <?php
                $eventLabels = ['appointment_no_show' => 'Appointment marked as no-show', 'appointment_completed' => 'Consultation completed'];
                $statuses = doctorAppointmentStatuses();
                ?>
                <ol class="appointment-timeline">
                    <?php foreach ($appointment['history'] as $event): ?>
                        <li>
                            <strong><?= $escape($eventLabels[$event['action']] ?? ucfirst(str_replace('_', ' ', $event['action']))) ?></strong>
                            <p><time datetime="<?= $escape(doctorAppointmentTime($event, 'at')->format(DATE_ATOM)) ?>"><?= $escape(doctorAppointmentTime($event, 'at')->format('j M Y, H:i')) ?></time>
                                · <?= $escape(ucfirst($event['role'])) ?>
                                <span title="<?= $escape($event['actor']) ?>"><?= $escape($event['by_me'] ? '(you)' : substr($event['actor'], 0, 8)) ?></span>
                            </p>
                            <?php if (isset($statuses[$event['status']])): ?>
                                <div class="appointment-status-change">
                                    <?php if (isset($statuses[$event['previous']])): ?>
                                        <?= doctorAppointmentBadge($event['previous']) ?> <span>to</span>
                                    <?php endif; ?>
                                    <?= doctorAppointmentBadge($event['status']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($event['reason']): ?><p class="appointment-event-reason"><?= $escape($event['reason']) ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>
        </div>
    </div>
    </div>
    <?php
}
