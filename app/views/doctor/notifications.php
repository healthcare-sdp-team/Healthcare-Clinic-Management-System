<?php

/**
 * Doctor Notifications View
 *
 * @var string $actionUrl
 * @var string $csrf
 * @var array|null $feedback
 * @var array|null $counts
 * @var array $filters
 * @var string $filter
 * @var \Closure $url
 * @var bool $loadError
 * @var array $notifications
 * @var array $codes
 * @var int $page
 * @var bool $hasNextPage
 */

$e = 'dashboardEscape';
$types = [
    'appointment_created' => ['New Appointment', 'calendar-plus', 'blue'],
    'appointment_confirmed' => ['Appointment Confirmed', 'calendar-check', 'green'],
    'appointment_cancelled' => ['Appointment Cancelled', 'calendar-x', 'red'],
    'appointment_rescheduled' => ['Appointment Rescheduled', 'calendar-sync', 'blue'],
    'appointment_reminder' => ['Upcoming Appointment Reminder', 'clock', 'orange'],
    'upcoming_appointment_reminder' => ['Upcoming Appointment Reminder', 'clock', 'orange'],
    'appointment_confirmation_reminder' => ['Appointment Confirmation Reminder', 'clock', 'orange'],
    'schedule_updated' => ['Doctor Schedule Updated', 'calendar-days', 'blue'],
    'doctor_schedule_updated' => ['Doctor Schedule Updated', 'calendar-days', 'blue'],
    'system_announcement' => ['System Announcement', 'megaphone', 'blue'],
];

ob_start();
?>
<form method="post" action="<?= $actionUrl ?>" data-alert-loading="Updating notifications…"
      data-confirm="Mark all notifications as read?" data-confirm-label="Mark all as read">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="read_all">
    <button class="ui-btn ui-btn--primary ui-btn--rounded-md" type="submit"
            <?= empty($counts['unread']) ? 'disabled' : '' ?>>Mark All as Read</button>
</form>
<?php $pageActions = ob_get_clean(); ?>

<div class="doctor-notifications">
    <p class="dd-empty" role="status" data-doctor-notification-loading hidden>Updating notifications…</p>
    <?php if ($feedback !== null): ?>
        <p class="dd-empty" role="<?= $feedback['success'] ? 'status' : 'alert' ?>"
           data-alert-feedback="<?= $feedback['success'] ? 'toast' : 'error' ?>"
           data-alert-title="Unable to update notifications"><?= $e($feedback['message']) ?></p>
    <?php endif; ?>

    <?php if ($counts !== null): ?>
        <section class="doctor-notifications__summary" aria-label="Notification summary">
            <?= renderStatCard(['label' => 'Total Notifications', 'value' => $counts['total'], 'icon' => 'clipboard-list', 'hover' => false]) ?>
            <?= renderStatCard(['label' => 'Unread Notifications', 'value' => $counts['unread'], 'icon' => 'bell', 'color' => 'orange', 'hover' => false]) ?>
            <?= renderStatCard(['label' => 'Read Notifications', 'value' => $counts['read'], 'icon' => 'calendar-check', 'color' => 'green', 'hover' => false]) ?>
        </section>
    <?php endif; ?>

    <nav class="doctor-notifications__controls" aria-label="Filter notifications">
        <?php foreach ($filters as $value => $label): ?>
            <a class="ui-btn ui-btn--<?= $value === $filter ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
               href="<?= $e($url($value)) ?>" <?= $value === $filter ? 'aria-current="page"' : '' ?>
               data-doctor-notification-link><?= $e($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($loadError): ?>
        <p class="dd-empty" role="alert">Notifications could not be loaded.
            <a href="<?= $actionUrl ?>" data-doctor-notification-link>Try again</a>
        </p>
    <?php elseif ($notifications === []): ?>
        <p class="dd-empty"><?= $filter === 'all' ? 'No notifications yet.' : 'No notifications match this filter.' ?></p>
    <?php else: ?>
        <ul class="doctor-notifications__list" aria-label="Notifications">
            <?php foreach ($notifications as $row):
                [$label, $icon, $color] = $types[$row['type']] ?? ['Notification', 'bell', 'blue'];
                $time = doctorLocalTime($row['created_at']);
                $code = $row['reference_type'] === 'appointment' ? ($codes[$row['reference_id']] ?? null) : null;
                ?>
                <li class="dd-card doctor-notifications__item<?= $row['is_read'] ? '' : ' doctor-notifications__item--unread' ?>">
                    <span class="doctor-notifications__icon doctor-notifications__icon--<?= $color ?>" role="img"
                          aria-label="<?= $e($label) ?>"><i data-lucide="<?= $icon ?>" aria-hidden="true"></i></span>
                    <div class="doctor-notifications__body">
                        <div class="doctor-notifications__controls">
                            <h2><?= $e($row['title'] === 'Appointment update' && isset($types[$row['type']])
                                ? $label : $row['title']) ?></h2>
                            <span class="doctor-notifications__status"><?= $row['is_read'] ? 'Read' : 'Unread' ?></span>
                        </div>
                        <p><?= $e($row['message']) ?></p>
                        <div class="doctor-notifications__controls doctor-notifications__meta">
                            <time datetime="<?= $e($time->format(DATE_ATOM)) ?>"><?= $e($time->format('j M Y, g:i a')) ?></time>
                            <?php if ($code !== null): ?><span>Appointment <?= $e($code) ?></span><?php endif; ?>
                        </div>
                        <?php if ($code !== null || !$row['is_read']): ?>
                            <div class="doctor-notifications__controls doctor-notifications__actions">
                                <?php if ($code !== null): ?>
                                    <a class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                                       href="/doctor/appointments.php?appointment=<?= $e(rawurlencode($row['reference_id'])) ?>">View Appointment</a>
                                <?php endif; ?>
                                <?php if (!$row['is_read']): ?>
                                    <form method="post" action="<?= $actionUrl ?>" data-alert-loading="Updating notifications…">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                        <input type="hidden" name="action" value="read">
                                        <input type="hidden" name="notification" value="<?= $e($row['id']) ?>">
                                        <button class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md" type="submit">Mark as Read</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($page > 1 || $hasNextPage): ?>
            <nav class="doctor-notifications__controls" aria-label="Notification pages">
                <?php if ($page > 1): ?>
                    <a class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                       href="<?= $e($url($filter, $page - 1)) ?>" rel="prev" data-doctor-notification-link>Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?></span>
                <?php if ($hasNextPage): ?>
                    <a class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                       href="<?= $e($url($filter, $page + 1)) ?>" rel="next" data-doctor-notification-link>Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
