<?php

/** Normalize a status for shared presentation mappings and readable labels. */
function normalizeBadgeStatus(mixed $status): string
{
    return is_string($status) ? strtolower(trim(preg_replace('/[\s_-]+/', ' ', $status))) : '';
}

/** Return the shared semantic colour for a status, with a neutral fallback. */
function badgeStatusColor(mixed $status): string
{
    // Presentation mapping shared by all dashboard roles.
    static $statusColors = [
        'confirmed' => 'success',
        'in progress' => 'info',
        'completed' => 'primary',
        'pending' => 'warning',
        'cancelled' => 'danger',
        'rescheduled' => 'purple',
        'no show' => 'neutral',
        'paid' => 'success',
        'unpaid' => 'danger',
        'refunded' => 'primary',
        'available' => 'success',
        'booked' => 'primary',
        'held' => 'warning',
        'blocked' => 'danger',
        'expired' => 'neutral',
        'approved' => 'success',
        'rejected' => 'danger',
        'withdrawn' => 'neutral',
        'pending leave' => 'warning',
        'approved leave' => 'purple',
        'date exception' => 'info',
        'break' => 'neutral',
        'unavailable' => 'danger',
        'busy' => 'warning',
        'on leave' => 'neutral',
        'active' => 'success',
        'inactive' => 'neutral',
        'suspended' => 'danger',
        'verified' => 'primary',
    ];
    return $statusColors[normalizeBadgeStatus($status)] ?? 'neutral';
}

/**
 * Render a non-interactive status badge for use in shared application views.
 *
 * @param array{
 *     label?: string, status?: string,
 *     color?: 'success'|'primary'|'info'|'warning'|'danger'|'neutral'|'purple',
 *     variant?: 'soft'|'solid'|'outline', size?: 'small'|'medium'|'large',
 *     rounded?: 'small'|'medium'|'full', icon?: string,
 *     iconPosition?: 'left'|'right', dot?: bool, className?: string
 * } $options A label overrides the formatted status text. A supported color
 *            overrides the status mapping. Icon names use Lucide kebab-case.
 * @return string HTML markup with escaped text and validated attributes.
 */
function renderBadge(array $options = []): string
{
    $status = normalizeBadgeStatus($options['status'] ?? null);
    $label = is_string($options['label'] ?? null) ? trim($options['label']) : '';
    if ($label === '') {
        $label = $status === '' ? 'Status' : ucwords($status);
    }

    // Allow only supported modifier values before constructing CSS classes.
    $select = static function (string $name, array $allowed, string $default) use ($options): string {
        $value = $options[$name] ?? null;
        return in_array($value, $allowed, true) ? $value : $default;
    };

    $color = $select('color', ['success', 'primary', 'info', 'warning', 'danger', 'neutral', 'purple'], badgeStatusColor($status));
    $variant = $select('variant', ['soft', 'solid', 'outline'], 'soft');
    $size = $select('size', ['small', 'medium', 'large'], 'medium');
    $rounded = $select('rounded', ['small', 'medium', 'full'], 'full');
    $iconPosition = $select('iconPosition', ['left', 'right'], 'left');
    $classes = ['ui-badge', 'ui-badge--color-' . $color, 'ui-badge--' . $variant, 'ui-badge--size-' . $size, 'ui-badge--rounded-' . $rounded];

    // Accept individual CSS identifiers from the optional class list.
    $customClasses = $options['className'] ?? '';
    if (is_string($customClasses)) {
        foreach (preg_split('/\s+/', $customClasses, -1, PREG_SPLIT_NO_EMPTY) as $class) {
            if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]*\z/', $class)) {
                $classes[] = $class;
            }
        }
    }

    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    // The label conveys status to assistive technology. Icons and dots are decorative.
    $icon = $options['icon'] ?? '';
    $iconHtml = is_string($icon) && preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $icon)
        ? '<i class="ui-badge__icon" data-lucide="' . $escape($icon) . '" aria-hidden="true"></i>'
        : '';
    $dotHtml = ($options['dot'] ?? false) === true
        ? '<span class="ui-badge__dot" aria-hidden="true"></span>'
        : '';

    return '<span class="' . $escape(implode(' ', $classes)) . '">'
        . $dotHtml
        . ($iconPosition === 'left' ? $iconHtml : '')
        . '<span class="ui-badge__label">' . $escape($label) . '</span>'
        . ($iconPosition === 'right' ? $iconHtml : '')
        . '</span>';
}
