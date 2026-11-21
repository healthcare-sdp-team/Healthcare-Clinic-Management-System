<?php

/*Reusable Healthcare Card Component.*/

function renderCard(array $options = []): string
{
    // Default card properties
    $defaults = [
        'content' => '',
        'variant' => 'default',
        'glow' => true,
        'hover' => true,
        'padding' => 'large',
        'rounded' => '3xl',
        'shadow' => 'xl',
        'border' => true,
        'accentTop' => false,
        'accentBottom' => false,
        'className' => ''
    ];

    $options = array_merge($defaults, $options);

    // Supported options
    $allowed = [
        'variant' => ['default', 'gradient', 'minimal'],
        'padding' => ['none', 'small', 'medium', 'large'],
        'rounded' => [
            'none', 'sm', 'md', 'lg',
            'xl', '2xl', '3xl', 'full'
        ],
        'shadow' => ['none', 'md', 'lg', 'xl', '2xl']
    ];

    // Validate selected values
    foreach ($allowed as $key => $values) {
        if (!in_array($options[$key], $values, true)) {
            $options[$key] = $defaults[$key];
        }
    }

    // Build CSS classes
    $classes = [
        'ui-card',
        'ui-card--' . $options['variant'],
        'ui-card--padding-' . $options['padding'],
        'ui-card--rounded-' . $options['rounded'],
        'ui-card--shadow-' . $options['shadow']
    ];

    if ($options['glow']) {
        $classes[] = 'ui-card--glow';
    }

    if ($options['hover']) {
        $classes[] = 'ui-card--hover';
    }

    if ($options['border']) {
        $classes[] = 'ui-card--border';
    }

    // Validate custom CSS class names
    $customClasses = preg_split(
        '/\s+/',
        trim((string) $options['className'])
    );

    foreach ($customClasses as $class) {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $class)) {
            $classes[] = $class;
        }
    }

    $escape = static fn($value) =>
        htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

    // Optional outer glow
    $glow = $options['glow']
        ? '<div class="ui-card__glow" aria-hidden="true"></div>'
        : '';

    // Optional accent circles
    $topAccent = $options['accentTop']
        ? '<div class="ui-card__accent ui-card__accent--top"
                aria-hidden="true"></div>'
        : '';

    $bottomAccent = $options['accentBottom']
        ? '<div class="ui-card__accent ui-card__accent--bottom"
                aria-hidden="true"></div>'
        : '';

    // Render card
    return '
        <div class="' . $escape(implode(' ', $classes)) . '">

            ' . $glow . '

            <div class="ui-card__body">

                ' . $topAccent . '
                ' . $bottomAccent . '

                <div class="ui-card__content">
                    ' . $options['content'] . '
                </div>

            </div>
        </div>
    ';
}