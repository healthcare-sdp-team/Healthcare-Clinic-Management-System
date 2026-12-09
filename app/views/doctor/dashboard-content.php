<?php

// These variables are in scope when public/doctor/index.php requires this view.
/** @var DateTimeImmutable $now */
/** @var string $today */
/** @var string $name */
/** @var string $dashboardUrl */
/** @var array<string, true> $errors */
/** @var array{id: string, full_name: string, specialisations: list<string>, profile_picture_path: string|null}|null $profile */
/** @var array{rows: list<array<string, string|int|bool>>, link_date: string|null}|null $appointments */
/** @var list<array<string, string|int|bool>>|null $upcoming */
/** @var array<string, array{id: string, name: string, timezone: string, hours: list<array{id: string, clinic_id: string, schedule_date: string|null, day_of_week: int|null, start_time: string, end_time: string, is_working: bool}>, date: string, status: string, counts: array<string, int>}>|null $schedules */
/** @var string|null $notificationError */
/** @var list<array{id: string, title: string, message: string, created_at: string, is_read: bool, reference_id: string}>|null $notifications */
/** @var array<string, string> $periods */
/** @var string $period */
/** @var string $customStart */
/** @var string $customEnd */
/** @var string $start */
/** @var string $end */
/** @var bool $rangeError */
/** @var array{trend: array<string, int>, status: array<string, int>}|null $analytics */

$e = 'dashboardEscape';
$appointmentPath = '/doctor/appointments.php';
$detailUrl = static fn(array $row): string => $appointmentPath . '?appointment=' . rawurlencode($row['id']);
$time = static fn(array $row): string => doctorAppointmentTime($row)->format('g:i A') . ' – '
    . doctorAppointmentTime($row, 'appointment_end')->format('g:i A');
$labels = doctorAppointmentStatuses();
$colors = ['#a16207', '#1d4ed8', '#7e22ce', '#047857', '#b91c1c', '#475569'];
$badgeColors = array_combine(array_keys($labels), ['warning', 'primary', 'purple', 'success', 'danger', 'neutral']);
$badge = static fn(string $status): string => renderBadge([
    'label' => $labels[$status], 'color' => $badgeColors[$status], 'dot' => true, 'size' => 'small',
]);
$failure = static fn(string $message): string => '<p class="dd-empty" role="alert">' . dashboardEscape($message)
    . ' <a href="' . dashboardEscape($dashboardUrl) . '">Retry</a></p>';
$greeting = match (true) {
    (int) $now->format('G') < 12 => 'Good morning',
    (int) $now->format('G') < 18 => 'Good afternoon',
    default => 'Good evening',
};
$displayName = $name === '' || preg_match('/\Adr\b/i', $name) ? $name : 'Dr. ' . $name;
$todayUrl = $appointments !== null && $appointments['link_date'] !== null
    ? $appointmentPath . '?' . http_build_query(['date' => $appointments['link_date'], 'direction' => 'asc'])
    : null;
$next = $upcoming[0] ?? null;
?>
<div class="dd">
    <section class="dd-welcome" aria-labelledby="dd-welcome">
        <div>
            <time datetime="<?= $e($today) ?>"><?= $e($now->format('l, j F Y')) ?></time>
            <h2 id="dd-welcome"><?= $e($greeting . ($displayName === '' ? '' : ', ' . $displayName)) ?></h2>
            <p>Here’s your appointment and schedule overview for today.</p>
        </div>
        <i data-lucide="stethoscope" aria-hidden="true"></i>
    </section>
    <?php if (isset($errors['profile'])): ?>
        <?= $failure('Your profile information is temporarily unavailable.') ?>
    <?php elseif ($profile === null): ?>
        <p class="dd-empty">Your doctor profile is unavailable. Clinic schedules and upcoming bookings require an active profile.</p>
    <?php endif; ?>

    <section aria-labelledby="dd-summary">
        <h2 id="dd-summary">Today’s appointment summary</h2>
        <?php if ($appointments === null): ?>
            <?= $failure('Today’s appointment counts are temporarily unavailable.') ?>
        <?php else:
            $counts = array_count_values(array_column($appointments['rows'], 'status'));
            $icons = ['calendar-days', 'clock', 'calendar-check', 'stethoscope', 'clipboard-list', 'calendar-x', 'users'];
            $variants = ['cyan', 'orange', 'blue', 'purple', 'green', 'red', 'blue'];
            ?>
            <div class="dd-stats">
                <?php foreach (['total' => 'Today’s appointments'] + $labels as $status => $label):
                    $index = array_search($status, ['total', ...array_keys($labels)], true);
                    echo renderStatCard([
                        'label' => $label, 'value' => $status === 'total' ? count($appointments['rows']) : ($counts[$status] ?? 0),
                        'icon' => $icons[$index], 'color' => $variants[$index], 'className' => 'dd-stat dd-stat-' . $status,
                        'href' => $todayUrl === null ? '' : $todayUrl . ($status === 'total' ? '' : '&status=' . $status),
                    ]);
                endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="dd-card dd-table-full" aria-labelledby="dd-today">
        <header class="dd-heading">
            <h2 id="dd-today">Today’s appointments</h2>
            <a href="<?= $e($appointmentPath) ?>">View all appointments</a>
        </header>
        <?php if ($appointments === null): ?>
            <?= $failure('Today’s appointments are temporarily unavailable.') ?>
        <?php else: ?>
            <?= renderTable([
                'id' => 'dashboard-today', 'title' => 'Today’s appointments', 'rows' => $appointments['rows'],
                'header' => false, 'footer' => true,
                'size' => 'small', 'variant' => 'minimal',
                'emptyState' => ['title' => 'No appointments scheduled for today.', 'description' => ''],
                'columns' => [
                    ['key' => 'appointment_code', 'label' => 'Appointment ID'],
                    ['key' => 'patient', 'label' => 'Patient'],
                    ['key' => 'appointment_start', 'label' => 'Time', 'render' => static fn($value, $row) => $e($time($row))],
                    ['key' => 'clinic', 'label' => 'Clinic'],
                    ['key' => 'consultation_type', 'label' => 'Consultation type'],
                    ['key' => 'status', 'label' => 'Status', 'render' => $badge],
                ],
                'actions' => static fn(array $row): array => [[
                    'label' => 'View details', 'accessibleLabel' => 'View appointment ' . $row['appointment_code'],
                    'url' => $detailUrl($row), 'variant' => 'outline',
                ]],
                'pagination' => [
                    'enabled' => true,
                    'pageSize' => 5,
                    'pageSizeOptions' => [5],
                ],
            ]) ?>
        <?php endif; ?>
    </section>

    <div class="dd-grid dd-grid--split">
        <section class="dd-card" aria-labelledby="dd-next">
            <h2 id="dd-next">Next appointment</h2>
            <?php if ($upcoming === null): ?>
                <?= isset($errors['upcoming']) ? $failure('The next appointment is temporarily unavailable.')
                    : '<p class="dd-empty">Upcoming bookings require a doctor profile.</p>' ?>
            <?php elseif ($next === null): ?>
                <p class="dd-empty">No upcoming appointment.</p>
            <?php else: ?>
                <div class="dd-next">
                    <span class="dd-icon"><i data-lucide="user-round" aria-hidden="true"></i></span>
                    <div><strong><?= $e($next['patient']) ?></strong><small><?= $e($next['appointment_code']) ?></small></div>
                    <?= $badge($next['status']) ?>
                </div>
                <dl class="dd-meta">
                    <div><dt>Date</dt><dd><?= $e(doctorAppointmentTime($next)->format('D, j M Y')) ?></dd></div>
                    <div><dt>Time</dt><dd><?= $e($time($next)) ?></dd></div>
                    <div><dt>Clinic</dt><dd><?= $e($next['clinic']) ?></dd></div>
                    <div><dt>Consultation</dt><dd><?= $e($next['consultation_type']) ?></dd></div>
                </dl>
                <a class="ui-btn ui-btn--primary ui-btn--small" href="<?= $e($detailUrl($next)) ?>">View appointment details</a>
            <?php endif; ?>
        </section>

        <section class="dd-card" aria-labelledby="dd-availability">
            <header class="dd-heading">
                <h2 id="dd-availability">Availability</h2>
                <a href="/doctor/availability.php">Manage availability</a>
            </header>
            <?php if ($schedules === null): ?>
                <?= isset($errors['availability']) ? $failure('Your availability is temporarily unavailable.')
                    : '<p class="dd-empty">Availability requires a doctor profile.</p>' ?>
            <?php elseif (!$schedules): ?>
                <p class="dd-empty">No schedule configured. There are no active clinic assignments.</p>
            <?php endif; ?>
            <?php foreach ($schedules ?? [] as $clinic): ?>
                <article class="dd-clinic">
                    <div class="dd-heading">
                        <h3><?= $e($clinic['name']) ?></h3>
                        <?= renderBadge(['label' => $clinic['status'], 'color' => match ($clinic['status']) {
                            'Scheduled' => 'success', 'On leave' => 'warning', default => 'neutral',
                        }, 'size' => 'small']) ?>
                    </div>
                    <p class="dd-muted"><?= $e($clinic['date']) ?> · <?= $e($clinic['timezone']) ?></p>
                    <p><?= $clinic['hours']
                        ? $e(availabilityTimes(array_map(static fn(array $shift): array => [
                            'start' => $shift['start_time'], 'end' => $shift['end_time'],
                        ], $clinic['hours'])))
                        : 'No working hours scheduled.' ?></p>
                    <dl class="dd-slots">
                        <?php foreach ($clinic['counts'] as $status => $count): ?>
                            <div><dt><?= $e(ucfirst($status)) ?></dt><dd><?= $count ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                    <?php if (!$clinic['counts']['available']): ?><p class="dd-muted">No available slots remain.</p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    </div>

    <div class="dd-grid dd-grid--split">
        <section class="dd-card" aria-labelledby="dd-upcoming">
            <header class="dd-heading"><h2 id="dd-upcoming">Upcoming appointments</h2><a href="<?= $e($appointmentPath) ?>">View all</a></header>
            <?php if ($upcoming === null): ?>
                <?= isset($errors['upcoming']) ? $failure('Upcoming appointments are temporarily unavailable.')
                    : '<p class="dd-empty">Upcoming bookings require a doctor profile.</p>' ?>
            <?php elseif (!$upcoming): ?>
                <p class="dd-empty">No upcoming appointments.</p>
            <?php else: ?>
                <ul class="dd-list">
                    <?php foreach ($upcoming as $row): $local = doctorAppointmentTime($row); ?>
                        <li class="dd-entry">
                            <time class="dd-date" datetime="<?= $e($local->format(DATE_ATOM)) ?>">
                                <strong><?= $e($local->format('j')) ?></strong><small><?= $e($local->format('M Y')) ?></small>
                            </time>
                            <div class="dd-entry-body">
                                <strong><?= $e($row['patient']) ?></strong>
                                <small><?= $e($time($row) . ' · ' . $row['clinic']) ?></small>
                                <small><?= $e($row['consultation_type']) ?></small>
                            </div>
                            <div class="dd-entry-action">
                                <?= $badge($row['status']) ?>
                                <a href="<?= $e($detailUrl($row)) ?>" aria-label="<?= $e('View appointment ' . $row['appointment_code']) ?>">View details</a>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="dd-card" id="notifications" aria-labelledby="dd-notifications">
            <h2 id="dd-notifications">Recent notifications</h2>
            <?php if ($notificationError !== null): ?>
                <p role="alert" data-alert-feedback="error" data-alert-title="Unable to update notifications"><?= $e($notificationError) ?></p>
            <?php endif; ?>
            <?php if ($notifications === null): ?>
                <?= $failure('Notifications are temporarily unavailable.') ?>
            <?php elseif (!$notifications): ?>
                <p class="dd-empty">You’re all up to date.</p>
            <?php else: ?>
                <ul class="dd-list">
                    <?php foreach ($notifications as $notification): ?>
                        <li class="dd-entry<?= $notification['is_read'] ? '' : ' dd-unread' ?>">
                            <span class="dd-icon"><i data-lucide="bell" aria-hidden="true"></i></span>
                            <div class="dd-entry-body">
                                <strong><?= $e($notification['title']) ?></strong>
                                <small><?= $e($notification['message']) ?></small>
                                <small><?= $e(doctorLocalTime($notification['created_at'])->format('j M Y, g:i A')) ?></small>
                                <?php if ($notification['reference_id']): ?>
                                    <a href="<?= $e($detailUrl(['id' => $notification['reference_id']])) ?>">View appointment</a>
                                <?php endif; ?>
                                <small><?= $notification['is_read'] ? 'Read' : 'Unread' ?></small>
                                <?php if (!$notification['is_read']): ?>
                                    <form method="post" action="<?= $e($dashboardUrl . '#notifications') ?>"
                                          data-alert-loading="Updating notification…">
                                        <?php availabilityForm('', ['notification' => $notification['id']]); ?>
                                        <?= availabilityButton('Mark as read', 'outline') ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="dd-card" id="analytics" aria-labelledby="dd-analytics">
        <div class="dd-heading"><h2 id="dd-analytics">Appointment analytics</h2></div>
        <form class="dd-filters" method="get" action="/doctor/index.php#analytics" data-dd-filters>
            <label>Period
                <select name="period"><?php availabilityOptions($periods, $period); ?></select>
            </label>
            <label>Start date <input type="date" name="start" value="<?= $e($customStart) ?>"></label>
            <label>End date <input type="date" name="end" value="<?= $e($customEnd) ?>"></label>
            <?= availabilityButton('Apply period', 'outline') ?>
            <span role="status" data-dd-loading hidden>Loading analytics…</span>
        </form>
        <?php if ($rangeError): ?>
            <p class="dd-empty" role="alert">Choose a start and end date in order, within a one-year range.</p>
        <?php elseif ($analytics === null): ?>
            <?= $failure('Appointment analytics are temporarily unavailable.') ?>
        <?php else: ?>
            <p class="dd-muted"><?= $e(doctorLocalTime($start)->format('j M Y') . ' – ' . doctorLocalTime($end)->format('j M Y')) ?> · Clinic-local appointment dates</p>
            <?php if (!array_sum($analytics['status'])): ?>
                <p class="dd-empty">No appointment data for this period.</p>
            <?php else: ?>
                <div class="dd-charts">
                    <?= renderBarChart([
                        'title' => 'Appointment trends', 'labels' => array_map(
                            static fn(string $day): string => doctorLocalTime($day)->format('j M'), array_keys($analytics['trend'])
                        ), 'datasets' => [['label' => 'Appointments', 'data' => array_values($analytics['trend']), 'color' => '#0f766e']],
                        'height' => 230, 'legend' => false, 'xLabel' => 'Scheduled date', 'yLabel' => 'Appointments',
                    ]) ?>
                    <?= renderPieChart([
                        'title' => 'Status breakdown', 'labels' => array_map(
                            static fn(string $status): string => $labels[$status] . ' (' . $analytics['status'][$status] . ')',
                            array_keys($labels)
                        ), 'data' => array_values($analytics['status']),
                        'colors' => $colors, 'height' => 190,
                    ]) ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section aria-labelledby="dd-quick">
        <h2 id="dd-quick">Quick actions</h2>
        <div class="dd-quick">
            <?php foreach ([
                [$appointmentPath, 'calendar-days', 'View appointments', 'Review and manage your bookings'],
                ['/doctor/availability.php', 'clock', 'Manage availability', 'Review working hours and slots'],
                ['/doctor/consultations.php', 'clipboard-list', 'View consultations', 'Open your consultation workspace'],
                ['/doctor/profile.php', 'user-round', 'My profile', 'Review your professional information'],
            ] as [$href, $icon, $title, $description]): ?>
                <a class="dd-card dd-quick-link" href="<?= $e($href) ?>">
                    <span class="dd-icon"><i data-lucide="<?= $e($icon) ?>" aria-hidden="true"></i></span>
                    <span><strong><?= $e($title) ?></strong><small><?= $e($description) ?></small></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<script>
    window.addEventListener('pageshow', (event) => { if (event.persisted) window.location.reload(); });
    document.querySelector('[data-dd-filters]').addEventListener('submit', (event) => {
        event.currentTarget.querySelector('[data-dd-loading]').hidden = false;
    });
</script>
