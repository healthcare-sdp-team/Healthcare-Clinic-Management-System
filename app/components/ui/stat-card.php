
<?php

/**
 * Reusable Healthcare Statistics Card.
 *
 * Features:
 * - Lucide icons
 * - Labels and static values
 * - Multiple color variants
 * - Optional description text
 * - Percentage trends
 * - Hover effects
 * - Optional navigation links
 */

function renderStatCard(array $options = []): string
{
    // 1. Default properties
    $defaults = [
        'icon' => 'activity',
        'label' => 'Statistics',
        'value' => 0,
        'color' => 'blue',
        'text' => '',
        'trend' => null,
        'trendLabel' => '',
        'className' => '',
        'href' => '',
        'hover' => true
    ];

    $options = array_merge($defaults, $options);

    // 2. Escape output to prevent HTML injection
    $escape = static fn($value): string =>
        htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );

    // 3. Validate Lucide icon
    $allowedIcons = [
        'activity',
        'users',
        'calendar',
        'calendar-days',
        'calendar-clock',
        'calendar-check',
        'calendar-x',
        'user-round-check',
        'stethoscope',
        'heart-pulse',
        'wallet',
        'clock',
        'building-2',
        'clipboard-list',
        'star',
        'bell'
    ];

    $icon = in_array($options['icon'], $allowedIcons, true)
        ? $options['icon']
        : 'activity';

    // 4. Validate color variant
    $allowedColors = [
        'blue',
        'green',
        'red',
        'orange',
        'purple',
        'cyan'
    ];

    $color = in_array($options['color'], $allowedColors, true)
        ? $options['color']
        : 'blue';

    // 5. Build CSS classes
    $classes = [
        'ui-stat-card',
        'ui-stat-card--' . $color
    ];

    if ($options['hover']) {
        $classes[] = 'ui-stat-card--hover';
    }

    // Add valid custom CSS classes
    $customClasses = preg_split(
        '/\s+/',
        trim((string) $options['className']),
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    foreach ($customClasses as $class) {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $class)) {
            $classes[] = $class;
        }
    }

    // 6. Generate trend indicator
    $trendHtml = '';

    if (
        $options['trend'] !== null &&
        is_numeric($options['trend'])
    ) {
        $trend = (float) $options['trend'];

        $trendDirection = $trend > 0
            ? 'up'
            : ($trend < 0 ? 'down' : 'neutral');

        $trendIcon = $trend > 0
            ? 'trending-up'
            : ($trend < 0 ? 'trending-down' : 'minus');

        $trendValue = rtrim(
            rtrim(
                number_format(abs($trend), 2, '.', ''),
                '0'
            ),
            '.'
        );

        $trendHtml = '
            <div class="ui-stat-card__trend ui-stat-card__trend--' .
                $trendDirection . '">

                <span
                    class="ui-stat-card__trend-icon"
                    data-lucide="' . $trendIcon . '">
                </span>

                <span>' . $escape($trendValue) . '%</span>

                <span class="ui-stat-card__trend-label">' .
                    $escape($options['trendLabel']) . '
                </span>

            </div>
        ';
    }

    // 7. Prepare static value and description
    $value = $escape($options['value']);

    $textHtml = '';

    if ($options['text'] !== '') {
        $textHtml = '
            <p class="ui-stat-card__text">' .
                $escape($options['text']) . '
            </p>
        ';
    }

    // 8. Validate optional navigation link
    $href = trim((string) $options['href']);
    $safeHref = '';

    if (
        $href !== '' &&
        !preg_match('/[\x00-\x1F\x7F]/', $href) &&
        !str_contains($href, '\\') &&
        (
            preg_match('~^https?://~i', $href) ||
            (
                !str_starts_with($href, '//') &&
                !preg_match('~^[a-z][a-z0-9+.-]*:~i', $href)
            )
        )
    ) {
        $safeHref = $href;
    }

    // Use an anchor only when a valid link exists
    $tag = $safeHref !== '' ? 'a' : 'div';

    $hrefAttribute = $safeHref !== ''
        ? ' href="' . $escape($safeHref) . '"'
        : '';

    // 9. Render StatCard
    return '
        <' . $tag . '
            class="' . $escape(implode(' ', $classes)) . '"' .
            $hrefAttribute . '
        >

            <div class="ui-stat-card__layout">

                <div class="ui-stat-card__icon">
                    <i data-lucide="' . $escape($icon) . '"></i>
                </div>

                <div class="ui-stat-card__content">

                    <p class="ui-stat-card__label">' .
                        $escape($options['label']) . '
                    </p>

                    <p class="ui-stat-card__value">' .
                        $value . '
                    </p>

                    ' . $textHtml . '

                    ' . $trendHtml . '

                </div>

            </div>

        </' . $tag . '>
    ';
}
