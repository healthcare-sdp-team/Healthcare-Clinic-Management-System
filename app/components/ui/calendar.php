<?php

require_once __DIR__ . '/badge.php';
require_once __DIR__ . '/../layout/assets.php';

/**
 * Return the deferred Standard bundle and local initializer once per page.
 *
 * @param string $assetBase Trusted, local path to the public assets directory.
 */
function renderCalendarAssets(string $assetBase = 'assets'): string
{
    static $rendered = false;
    if ($rendered) {
        return '';
    }

    $rendered = true;
    $source = htmlspecialchars(rtrim($assetBase, '/') . '/js/calendar.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<script defer src="' . DASHBOARD_CALENDAR_LIBRARY . '"></script>'
        . '<script defer src="' . $source . '"></script>';
}

/** Validate an ISO calendar date or event timestamp without changing its time zone. */
function calendarDate(mixed $value, bool $dateOnly = false): ?string
{
    if (!is_string($value) || !preg_match(
        '/\A(\d{4})-(\d{2})-(\d{2})(T(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,3})?)?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?\z/',
        $value,
        $parts
    ) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || ($dateOnly && isset($parts[4]))) {
        return null;
    }

    return $value;
}

/** Convert documented event fields to FullCalendar data without passing through arbitrary options. */
function calendarEvents(array $events): array
{
    $result = [];
    foreach ($events as $event) {
        if (!is_array($event) || !is_string($event['title'] ?? null)
            || ($start = calendarDate($event['start'] ?? null)) === null) {
            continue;
        }

        $status = normalizeBadgeStatus($event['status'] ?? null);
        $item = [
            'title' => $event['title'],
            'start' => $start,
            'extendedProps' => [
                'status' => $status,
                'statusColor' => badgeStatusColor($status),
                'info' => $event['info'] ?? null,
            ],
        ];
        if (is_string($event['id'] ?? null) || is_int($event['id'] ?? null)) {
            $item['id'] = (string) $event['id'];
        }
        if (($end = calendarDate($event['end'] ?? null)) !== null) {
            $item['end'] = $end;
        }
        if (is_bool($event['allDay'] ?? null)) {
            $item['allDay'] = $event['allDay'];
        }
        // Hex colours allow caller overrides without accepting arbitrary CSS values.
        foreach (['backgroundColor', 'textColor'] as $key) {
            $color = $event[$key] ?? null;
            if (is_string($color) && preg_match('/\A#(?:[0-9a-f]{3}|[0-9a-f]{6})\z/i', $color)) {
                $item[$key] = $color;
            }
        }
        if (isset($item['backgroundColor'])) {
            $item['borderColor'] = $item['backgroundColor'];
        }
        $result[] = $item;
    }

    return $result;
}

/**
 * Render a role-independent calendar and its JSON configuration.
 *
 * @param array $options Title, events, views, initial date, height, and business hours.
 *     interactive enables selection by default. Dragging and resizing require
 *     separate opt-in flags. eventClickable also works for read-only schedules.
 *     firstDay defaults to Monday (1). Set it to 0 for a Sunday start.
 *     Event info may contain JSON-compatible data supplied by the calling page.
 * @return string Semantic calendar container and inert configuration markup.
 */
function renderCalendar(array $options = []): string
{
    $defaultViews = ['dayGridMonth', 'timeGridWeek', 'timeGridDay', 'listWeek'];
    $allowedViews = [...$defaultViews, 'dayGridWeek', 'dayGridDay'];
    $views = array_values(array_intersect($allowedViews, array_filter(
        (array) ($options['views'] ?? $defaultViews),
        'is_string'
    ))) ?: $defaultViews;
    $initialView = $options['initialView'] ?? 'dayGridMonth';
    $initialView = in_array($initialView, $views, true) ? $initialView : $views[0];
    $mobileView = $options['mobileView'] ?? 'listWeek';
    $mobileView = in_array($mobileView, $views, true) ? $mobileView : $initialView;
    $height = $options['height'] ?? 'auto';
    $hours = $options['businessHours'] ?? false;
    $firstDay = $options['firstDay'] ?? 1;
    $interactive = ($options['interactive'] ?? false) === true;
    $configuration = [
        'views' => $views,
        'initialView' => $initialView,
        'mobileView' => $mobileView,
        'initialDate' => calendarDate($options['initialDate'] ?? null, true),
        'height' => is_int($height) && $height > 0 ? $height : 'auto',
        'businessHours' => is_bool($hours) || is_array($hours) ? $hours : false,
        'timeZone' => in_array($options['timeZone'] ?? '', ['UTC', 'Asia/Colombo'], true) ? $options['timeZone'] : 'local',
        'firstDay' => is_int($firstDay) && $firstDay >= 0 && $firstDay <= 6 ? $firstDay : 1,
        'navigation' => ($options['navigation'] ?? true) === true,
        'todayButton' => ($options['todayButton'] ?? true) === true,
        'viewSwitcher' => ($options['viewSwitcher'] ?? true) === true,
        'selectable' => $interactive && ($options['selectable'] ?? true) === true,
        'eventClickable' => ($options['eventClickable'] ?? true) === true,
        'draggable' => $interactive && ($options['draggable'] ?? false) === true,
        'resizable' => $interactive && ($options['resizable'] ?? false) === true,
        'events' => calendarEvents((array) ($options['events'] ?? [])),
    ];
    // Hex-escape markup characters so event text cannot close the JSON script element.
    $json = json_encode($configuration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $title = is_string($options['title'] ?? null) && trim($options['title']) !== '' ? $options['title'] : 'Calendar';
    $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // Deduplicate status markers while retaining explicitly configured event colours.
    $legend = [];
    foreach ($configuration['events'] as $event) {
        $status = $event['extendedProps']['status'];
        if ($status === '') {
            continue;
        }
        $color = $event['backgroundColor'] ?? '';
        $legend[$status . '|' . $color] = [
            'label' => ucfirst($status),
            'semantic' => $event['extendedProps']['statusColor'],
            'color' => $color,
        ];
    }

    ob_start();
    ?>
    <section class="ui-calendar" data-ui-calendar aria-label="<?= $title ?>">
        <?php if (!empty($options['title'])): ?><p class="ui-calendar__label"><?= $title ?></p><?php endif; ?>
        <div class="ui-calendar__body" data-calendar-body></div>
        <?php if ($legend): ?>
            <ul class="ui-calendar__legend" aria-label="Event status colours" role="list">
                <?php foreach ($legend as $item): ?>
                    <li class="ui-badge--color-<?= $item['semantic'] ?>">
                        <span class="ui-calendar__legend-dot" aria-hidden="true"<?= $item['color'] !== '' ? ' style="background-color:' . htmlspecialchars($item['color'], ENT_QUOTES, 'UTF-8') . '"' : '' ?>></span>
                        <?= htmlspecialchars($item['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="ui-calendar__message" data-calendar-message role="status">Calendar requires JavaScript.</p>
        <script type="application/json" data-calendar-options><?= $json ?></script>
    </section>
    <?php
    return ob_get_clean();
}
