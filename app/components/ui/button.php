<?php

function renderButton(array $options = []): string
{
    // Default button properties
    $defaults = [
        'text' => 'Button',
        'variant' => 'default',
        'size' => 'medium',
        'rounded' => 'md',
        'glow' => false,
        'hover' => true,
        'blur' => 'none',
        'border' => true,
        'iconLeft' => '',
        'lucideIcon' => '',
        'iconRight' => '',
        'loading' => false,
        'disabled' => false,
        'fullWidth' => false,
        'type' => 'button',
        'className' => '',
        'id' => '',
        'name' => '',
        'value' => ''
    ];

    $options = array_merge($defaults, $options);

    // Validate supported values
    $allowed = [
        'variant' => [
            'default', 'primary', 'secondary',
            'ghost', 'danger', 'success', 'warning', 'outline'
        ],
        'size' => ['small', 'medium', 'large', 'xl'],
        'rounded' => [
            'none', 'sm', 'md', 'lg', 'xl',
            '2xl', '3xl', 'full'
        ],
        'blur' => [
            'none', 'sm', 'md', 'lg',
            'xl', '2xl', '3xl'
        ],
        'type' => ['button', 'submit', 'reset']
    ];

    foreach ($allowed as $key => $values) {
        if (!in_array($options[$key], $values, true)) {
            $options[$key] = $defaults[$key];
        }
    }

    // Build CSS classes
    $classes = [
        'ui-btn',
        'ui-btn--' . $options['variant'],
        'ui-btn--' . $options['size'],
        'ui-btn--rounded-' . $options['rounded']
    ];

    if ($options['glow']) {
        $classes[] = 'ui-btn--glow';
    }

    if ($options['hover']) {
        $classes[] = 'ui-btn--hover';
    }

    if (!$options['border']) {
        $classes[] = 'ui-btn--no-border';
    }

    if ($options['fullWidth']) {
        $classes[] = 'ui-btn--full';
    }

    if ($options['blur'] !== 'none') {
        $classes[] = 'ui-btn--blur-' . $options['blur'];
    }

    // Allow simple custom CSS class names
    $customClasses = preg_split(
        '/\s+/',
        trim((string) $options['className'])
    );

    foreach ($customClasses as $class) {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]*$/', $class)) {
            $classes[] = $class;
        }
    }

    // Escape dynamic HTML values
    $escape = static fn($value) =>
        htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

    $attributes = '';

    foreach (['id', 'name', 'value'] as $attribute) {
        if ($options[$attribute] !== '') {
            $attributes .= ' ' . $attribute . '="' .
                $escape($options[$attribute]) . '"';
        }
    }

    $disabled = $options['disabled'] || $options['loading'];
    $disabledAttribute = $disabled ? ' disabled' : '';
    $busy = $options['loading'] ? 'true' : 'false';

    // Render icons as escaped text or symbols
    $leftIcon = $options['iconLeft'] !== ''
        ? '<span class="ui-btn__icon" aria-hidden="true">' .
          $escape($options['iconLeft']) . '</span>'
        : '';
    if (is_string($options['lucideIcon']) && preg_match('/\A[a-z][a-z0-9-]*\z/', $options['lucideIcon'])) {
        $leftIcon = '<i class="ui-btn__icon" data-lucide="' . $escape($options['lucideIcon']) . '" aria-hidden="true"></i>';
    }

    $rightIcon = $options['iconRight'] !== ''
        ? '<span class="ui-btn__icon" aria-hidden="true">' .
          $escape($options['iconRight']) . '</span>'
        : '';

    return '
        <button
            type="' . $escape($options['type']) . '"
            class="' . $escape(implode(' ', $classes)) . '"
            aria-busy="' . $busy . '"
            ' . $attributes . $disabledAttribute . '
        >
            ' . $leftIcon . '

            <span class="ui-btn__spinner"
                  aria-hidden="true"></span>

            <span class="ui-btn__text">' .
                $escape($options['text']) . '
            </span>

            ' . $rightIcon . '
        </button>
    ';
}
