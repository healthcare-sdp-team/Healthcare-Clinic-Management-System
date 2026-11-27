<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/ui/table.php';
require_once __DIR__ . '/../../components/ui/card.php';

function doctorAppointmentStatuses(): array
{
    return ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In Progress',
        'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show'];
}

function doctorAppointmentActionLabels(): array
{
    return ['confirmed' => 'Confirm appointment', 'cancelled' => 'Cancel appointment', 'no_show' => 'Mark as no-show'];
}

function doctorAppointmentActions(array $appointment): array
{
    $status = $appointment['status'];
    $actions = [];
    if ($status === 'pending') {
        $actions[] = 'confirmed';
    }
    if (in_array($status, ['pending', 'confirmed'], true)
        && new DateTimeImmutable($appointment['appointment_start']) > new DateTimeImmutable()) {
        $actions[] = 'cancelled';
    }
    if ($status === 'confirmed' && $appointment['grace_elapsed'] && !$appointment['has_consultation']) {
        $actions[] = 'no_show';
    }
    return $actions;
}

function doctorAppointmentTime(array $appointment, string $field = 'appointment_start'): DateTimeImmutable
{
    return (new DateTimeImmutable($appointment[$field]))->setTimezone(new DateTimeZone($appointment['timezone']));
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

function renderDoctorAppointments(array $data, array $query, callable $url, DateTimeImmutable $month, DateTimeImmutable $today): void
{
    $escape = 'dashboardEscape';
    $calendar = $query['view'] === 'calendar';
    $optionSets = ['status' => doctorAppointmentStatuses(), 'clinic' => $data['clinics'], 'type' => $data['types']];
    natcasesort($optionSets['clinic']);
    natcasesort($optionSets['type']);
    $types = ['status' => 'Status', 'clinic' => 'Clinic', 'type' => 'Consultation type'];
    renderDoctorAppointmentStatistics($data['statistics']);
    ?>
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
        <form method="get" class="appointment-filters" data-appointment-submit>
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
                    'todayButton' => false, 'interactive' => true]) ?>
            </div>
        </section>
    <?php endif; ?>
    <section aria-label="Matching appointments">
        <div class="appointment-section-heading">
            <h2 class="type-card"><?= $calendar ? $escape(availabilityDate($query['date'])->format('l, j F Y')) : 'Appointment records' ?></h2>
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
            'actions' => static function (array $row) use ($url): array {
                $actions = [['label' => 'View details', 'accessibleLabel' => 'View details for ' . $row['appointment_code'],
                    'url' => $url(['appointment' => $row['id']]), 'variant' => 'outline']];
                foreach (doctorAppointmentActions($row) as $action) {
                    $actions[] = ['label' => doctorAppointmentActionLabels()[$action],
                        'accessibleLabel' => doctorAppointmentActionLabels()[$action] . ' for ' . $row['appointment_code'],
                        'url' => $url(['appointment' => $row['id'], 'confirm' => $action]), 'variant' => 'secondary'];
                }
                return $actions;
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

function renderAppointmentFields(array $fields): void
{
    ?>
    <dl class="appointment-fields">
        <?php foreach ($fields as $label => $value): ?>
            <div><dt><?= dashboardEscape($label) ?></dt><dd><?= dashboardEscape($value ?: 'Not recorded') ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php
}

function renderDoctorAppointmentDetails(array $appointment, array $care, bool $careError, callable $url, string $confirm): void
{
    $escape = 'dashboardEscape';
    $start = doctorAppointmentTime($appointment);
    $dateTime = $start->format('D, j M Y, H:i') . ' - ' . doctorAppointmentTime($appointment, 'appointment_end')->format('H:i T');
    $target = ['appointment' => $appointment['id']];
    $actions = doctorAppointmentActions($appointment);
    $labels = doctorAppointmentActionLabels();
    ?>
    <a href="<?= $escape($url()) ?>">Back to appointments</a>
    <section class="av-card">
        <div class="appointment-detail-heading">
            <div>
                <h2><?= $escape($appointment['appointment_code']) ?></h2>
                <p><?= $escape($dateTime . ' | ' . $appointment['clinic']) ?></p>
            </div>
            <?= doctorAppointmentBadge($appointment['status']) ?>
        </div>
        <?php if ($actions): ?>
            <nav class="appointment-toolbar" aria-label="Appointment actions">
                <?php foreach ($actions as $action): ?>
                    <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $escape($url($target + ['confirm' => $action])) ?>"><?= $labels[$action] ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php if ($appointment['has_consultation']): ?>
            <a href="/doctor/consultations.php?appointment=<?= $escape($appointment['id']) ?>">
                <?= $appointment['status'] === 'in_progress' ? 'Continue consultation' : 'View consultation' ?>
            </a>
        <?php elseif ($appointment['status'] === 'confirmed' && $start <= new DateTimeImmutable()): ?>
            <form method="post" action="/doctor/consultations.php?appointment=<?= $escape($appointment['id']) ?>"
                  data-appointment-submit>
                <?php availabilityForm('start', ['version' => $appointment['version']]); ?>
                <?= availabilityButton('Start consultation') ?>
            </form>
        <?php endif; ?>
    </section>
    <?php if (in_array($confirm, $actions, true)): ?>
        <div data-appointment-confirm>
            <dialog aria-labelledby="appointment-confirm-heading"></dialog>
            <section class="av-card appointment-confirm-panel">
                <h2 id="appointment-confirm-heading"><?= $labels[$confirm] ?></h2>
                <p><?= $escape($appointment['appointment_code'] . ' | ' . $appointment['patient'] . ' | ' . $dateTime) ?></p>
                <form method="post" action="<?= $escape($url($target + ['confirm' => $confirm])) ?>" data-appointment-submit>
                    <?php availabilityForm($confirm, ['version' => $appointment['version']]); ?>
                    <?php if ($confirm === 'cancelled'): ?>
                        <label>Cancellation reason
                            <textarea name="reason" rows="3" maxlength="500" required><?= $escape(availabilityField('reason')) ?></textarea>
                        </label>
                    <?php endif; ?>
                    <p data-appointment-progress role="status" hidden>Saving appointment change...</p>
                    <div class="appointment-toolbar">
                        <a class="ui-btn ui-btn--small ui-btn--ghost" href="<?= $escape($url($target)) ?>" data-appointment-back>Go back</a>
                        <?= availabilityButton($confirm === 'cancelled' ? 'Confirm cancellation' : $labels[$confirm],
                            $confirm === 'cancelled' ? 'danger' : 'primary') ?>
                    </div>
                </form>
            </section>
        </div>
    <?php elseif ($confirm !== ''): ?>
        <p class="av-message" role="status">This action is unavailable for the current appointment.</p>
    <?php endif; ?>
    <div class="appointment-detail-grid">
        <section class="av-card">
            <h2>Patient information</h2>
            <?php renderAppointmentFields(['Patient ID' => $appointment['patient_code'], 'Patient name' => $appointment['patient'],
                'Date of birth' => $appointment['date_of_birth'], 'Gender' => $appointment['gender'],
                'Contact number' => $appointment['contact_number']]); ?>
        </section>
        <section class="av-card">
            <h2>Appointment information</h2>
            <?php renderAppointmentFields([
                'Appointment ID' => $appointment['appointment_code'], 'Date and time' => $dateTime, 'Clinic' => $appointment['clinic'],
                'Consultation type' => $appointment['consultation_type'],
                'Status' => doctorAppointmentStatuses()[$appointment['status']],
                'Booking source' => ucfirst($appointment['booking_source']),
                'Booking date' => doctorAppointmentTime($appointment, 'created_at')->format('j M Y, H:i T'),
                'Reason for visit' => $appointment['booking_reason'],
            ] + ($appointment['status'] === 'cancelled' ? ['Cancellation reason' => $appointment['cancellation_reason']] : [])); ?>
        </section>
        <section class="av-card">
            <h2>Consultation history</h2>
            <?php if ($careError): ?><p role="status">Consultation history is currently unavailable.</p>
            <?php elseif (!$care): ?><p>No previous published consultations are available.</p><?php endif; ?>
            <?php foreach ($care as $visit): ?>
                <details class="appointment-history-entry">
                    <summary><?= $escape($visit['consultation_code'] . ' | ' . doctorAppointmentTime(
                        ['timezone' => $appointment['timezone']] + $visit, 'published_at')->format('j M Y')) ?></summary>
                    <?php renderAppointmentFields(['Patient summary' => $visit['patient_summary'], 'Medical advice' => $visit['medical_advice']]); ?>
                    <?php if ($visit['prescriptions']): ?>
                        <h3 class="type-card">Prescriptions</h3>
                        <ul><?php foreach ($visit['prescriptions'] as $item): ?>
                            <li><?= $escape(implode(' | ', array_filter([$item['medicine_name'], $item['dosage'], $item['frequency'], $item['duration'], $item['instructions']]))) ?></li>
                        <?php endforeach; ?></ul>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
        <section class="av-card">
            <h2>Appointment change history</h2>
            <?php if (!$appointment['history']): ?><p>No changes have been recorded.</p><?php endif; ?>
            <?php
            $eventLabels = ['appointment_no_show' => 'Appointment marked as no-show', 'appointment_completed' => 'Consultation completed'];
            $statuses = doctorAppointmentStatuses();
            ?>
            <ol class="appointment-timeline">
                <?php foreach ($appointment['history'] as $event): ?>
                    <li>
                        <strong><?= $escape($eventLabels[$event['action']] ?? ucfirst(str_replace('_', ' ', $event['action']))) ?></strong>
                        <p><?= $escape(doctorAppointmentTime(['timezone' => $appointment['timezone']] + $event, 'at')->format('j M Y, H:i T')
                            . ' | ' . ucfirst($event['role'])) ?>
                            <span title="<?= $escape($event['actor']) ?>"><?= $escape($event['by_me'] ? '(you)' : substr($event['actor'], 0, 8)) ?></span>
                        </p>
                        <?php if (isset($statuses[$event['status']])): ?>
                            <p><?= $escape((isset($statuses[$event['previous']]) ? $statuses[$event['previous']] . ' to ' : '') . $statuses[$event['status']]) ?></p>
                        <?php endif; ?>
                        <?php if ($event['reason']): ?><p><?= $escape($event['reason']) ?></p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
    <?php
}
