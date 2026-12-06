<?php

declare(strict_types=1);

// System administrator My Profile: view with a pencil beside each editable detail (doctor-profile layout and classes).
// Included by public/admin/profile.php after authentication and the system-administrator check.

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../services/admin-profile-service.php';
foreach (['badge', 'button'] as $apComponent) {
    require_once __DIR__ . '/../../components/ui/' . $apComponent . '.php';
}

function apE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function apForm(string $id, string $action, string $fields, string $submit, string $extra = ''): string
{
    return '<form id="ap-form-' . apE($id) . '" class="ap-form" method="post" action="/admin/profile.php" hidden data-ap-form>'
        . '<input type="hidden" name="csrf" value="' . apE(AuthService::csrf()) . '">'
        . '<input type="hidden" name="action" value="' . apE($action) . '">'
        . '<input type="hidden" name="request_key" value="' . apE(adminProfileRequestKey()) . '">'
        . $extra . $fields
        . '<div class="ap-actions">' . renderButton(['text' => $submit, 'type' => 'submit'])
        . '<button type="button" class="ui-btn ui-btn--outline ui-btn--medium" data-ap-cancel="ap-form-' . apE($id) . '">Cancel</button></div></form>';
}

function apField(string $name, string $label, string $type, string $value = '', string $attributes = ''): string
{
    $id = 'ap-' . $name . '-' . substr(md5($label), 0, 6);
    return '<div class="au-field"><label for="' . apE($id) . '"><span>' . apE($label) . '</span></label><input id="' . apE($id) . '" type="' . apE($type) . '" name="' . apE($name)
        . '" value="' . apE($value) . '" ' . $attributes . '></div>';
}

function apRow(string $id, string $label, string $valueHtml, ?string $editLabel = null, string $formHtml = '', string $icon = 'pencil'): string
{
    $button = $editLabel === null ? '' : '<button type="button" class="doctor-icon-btn" data-ap-edit="' . apE($id) . '" aria-expanded="false" aria-controls="ap-form-' . apE($id)
        . '" aria-label="' . apE($editLabel) . '" title="' . apE($editLabel) . '"><i data-lucide="' . apE($icon) . '" aria-hidden="true"></i></button>';
    return '<div class="ap-row"><div class="ap-row__main"><div class="ap-row__text"><span class="ap-row__label">' . apE($label) . '</span><span class="ap-row__value">'
        . $valueHtml . '</span></div>' . $button . '</div>' . $formHtml . '</div>';
}

function apSection(string $id, string $icon, string $title, string $description, string $body, bool $active): string
{
    return '<section id="' . apE($id) . '" class="doctor-profile__panel" role="tabpanel" aria-labelledby="tab-' . apE($id) . '" tabindex="-1"' . ($active ? '' : ' hidden') . '>'
        . '<header class="doctor-section-head"><span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="' . apE($icon) . '"></i></span><div>'
        . '<h2 class="doctor-section-head__title">' . apE($title) . '</h2><p class="doctor-section-head__desc">' . apE($description) . '</p></div></header>'
        . '<div class="ap-list">' . $body . '</div></section>';
}

function apContent(array $p, ?array $flash): string
{
    $name = (string) $p['name'];
    $contact = (string) ($p['contact'] ?? '');
    $words = preg_split('/\s+/u', $name, 3, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = mb_strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    $current = static fn(string $form): string => '<div class="au-field"><label for="ap-current-' . $form . '"><span>Current password (required to confirm)</span></label><input id="ap-current-' . $form . '" type="password" name="current_password" autocomplete="current-password" required></div>';

    $personal = apRow('name', 'Full name', apE($name), 'Edit full name', apForm('name', 'update_details',
        apField('full_name', 'Full name', 'text', $name, 'maxlength="120" required autocomplete="name"'), 'Save name',
        '<input type="hidden" name="edit_field" value="name"><input type="hidden" name="contact" value="' . apE($contact) . '">'))
        . apRow('contact', 'Contact number', apE($contact !== '' ? $contact : 'Not provided'), 'Edit contact number', apForm('contact', 'update_details',
        apField('contact', 'Contact number (optional)', 'tel', $contact, 'maxlength="30" autocomplete="tel"'), 'Save contact number',
        '<input type="hidden" name="edit_field" value="contact"><input type="hidden" name="full_name" value="' . apE($name) . '">'));

    $security = apRow('email', 'Email (used to sign in)', apE($p['email']), 'Change email address', apForm('email', 'change_email',
        apField('new_email', 'New email address', 'email', '', 'maxlength="254" required autocomplete="off"') . $current('email'), 'Change email')
        . '')
        . apRow('password', 'Password', '••••••••••••', 'Change password', apForm('password', 'change_password',
        apField('new_password', 'New password', 'password', '', 'minlength="12" maxlength="72" required autocomplete="new-password"')
        . apField('confirm_password', 'Confirm new password', 'password', '', 'maxlength="72" required autocomplete="new-password"') . $current('password'), 'Change password'))
        . '<p class="ap-note">After you change your email address or password you are signed out everywhere and must sign in again with the new details. Password: 12 to 72 characters with upper-case, lower-case and a number.</p>';

    $level = $p['level'] === 'system' ? 'System Administrator' : 'Administrator';
    $account = apRow('role', 'Role', apE($level)) . apRow('status', 'Account status', renderBadge(['status' => (string) $p['status'], 'label' => ucfirst((string) $p['status']), 'dot' => true, 'size' => 'small']))
        . apRow('created', 'Account created', apE($p['created'] . ' (Asia/Colombo)'))
        . apRow('last', 'Last sign-in', apE($p['last_login'] ? $p['last_login'] . ' (Asia/Colombo)' : 'Never signed in'))
        . apRow('updated', 'Profile last updated', apE($p['updated'] . ' (Asia/Colombo)'))
        . '<div class="ap-row ap-danger"><div class="ap-row__main"><div class="ap-row__text"><span class="ap-row__label">Deactivate account</span><span class="ap-row__value">Blocks sign-in for this account. Records and history are kept.</span></div>'
        . '<button type="button" class="doctor-icon-btn" data-ap-edit="deactivate" aria-expanded="false" aria-controls="ap-form-deactivate" aria-label="Deactivate account" title="Deactivate account"><i data-lucide="user-round-x" aria-hidden="true"></i></button></div>'
        . apForm('deactivate', 'deactivate',
            '<p class="ap-note">You will be signed out immediately. This is refused if you are the only system administrator.</p>'
            . '<div class="au-field"><label for="ap-reason"><span>Reason (optional)</span></label><textarea id="ap-reason" name="reason" rows="2" maxlength="500"></textarea></div>'
            . $current('deactivate') . '<label class="au-check"><input type="checkbox" name="confirm" value="1"><span>I understand and want to deactivate my account.</span></label>', 'Deactivate account')
        . '</div>';

    $tabs = [['personal-information', 'Personal', 'user-round'], ['login-security', 'Login & security', 'lock-keyhole'], ['account-settings', 'Account', 'settings']];
    ob_start();
    ?>
    <article class="doctor-profile doctor-profile--tabs" aria-label="Administrator profile" data-doctor-profile-tabs>
        <?php if ($flash): $isError = ($flash['type'] ?? '') === 'error'; ?>
            <div role="<?= $isError ? 'alert' : 'status' ?>" class="doctor-toast <?= $isError ? 'doctor-toast--error' : 'doctor-toast--success' ?>" data-doctor-toast>
                <i data-lucide="<?= $isError ? 'alert-circle' : 'check-circle-2' ?>" aria-hidden="true"></i><span><?= apE($flash['message'] ?? '') ?></span>
            </div>
        <?php endif; ?>
        <section class="doctor-hero" aria-labelledby="ap-hero-name">
            <div class="doctor-hero__avatar-wrap"><span class="doctor-hero__avatar" aria-hidden="true"><span class="doctor-hero__initials"><?= apE($initials) ?></span></span></div>
            <div class="doctor-hero__identity">
                <div class="doctor-hero__badges">
                    <?= renderBadge(['status' => (string) $p['status'], 'label' => ucfirst((string) $p['status']), 'dot' => true, 'size' => 'small']) ?>
                    <?= renderBadge(['label' => $level, 'color' => 'info', 'variant' => 'soft', 'size' => 'small']) ?>
                </div>
                <h1 id="ap-hero-name" class="doctor-hero__name"><?= apE($name) ?></h1>
                <p class="doctor-hero__role"><?= apE($p['email']) ?></p>
            </div>
        </section>
        <nav class="doctor-tabs" role="tablist" aria-label="Profile sections" data-doctor-tabs><div class="doctor-tabs__scroll">
            <?php foreach ($tabs as $i => [$id, $label, $icon]): ?>
                <button type="button" role="tab" id="tab-<?= apE($id) ?>" class="doctor-tabs__tab" data-doctor-tab="<?= apE($id) ?>" aria-controls="<?= apE($id) ?>"
                        aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><i data-lucide="<?= apE($icon) ?>" aria-hidden="true"></i><span><?= apE($label) ?></span></button>
            <?php endforeach; ?>
        </div></nav>
        <?= apSection('personal-information', 'user-round', 'Personal information', 'Your name and contact number.', $personal, true) ?>
        <?= apSection('login-security', 'lock-keyhole', 'Login & security', 'Your sign-in email and password.', $security, false) ?>
        <?= apSection('account-settings', 'settings', 'Account', 'Account details and deactivation.', $account, false) ?>
    </article>
    <?php
    return (string) ob_get_clean();
}

function renderAdminProfilePage(array $account, string $mode): void
{
    $flash = adminProfileFlash();
    $body = '';
    try {
        $body = $mode === 'denied'
            ? '<p class="au-notice au-notice--error" role="alert">Only system administrators can open this profile page.</p>'
            : apContent(adminProfileLoad(), $flash);
    } catch (Throwable) {
        error_log('[admin_profile] unable to load profile');
        $body = '<p class="au-notice au-notice--error" role="alert">Your profile could not be loaded. Check that the profile migration has been applied, then try again.</p>';
    }
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/doctor-profile.css">
    <link rel="stylesheet" href="/assets/css/admin_users.css">
    <link rel="stylesheet" href="/assets/css/admin_profile.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <script defer src="/assets/js/button.js"></script>
    <script defer src="/assets/js/doctor-profile.js"></script>
    <script defer src="/assets/js/admin-profile.js"></script>
</head>
<body>
<?= renderAdminPortalLayout($account, [
    'activePage' => 'profile', 'pageTitle' => 'My Profile', 'headingTitle' => 'My Profile',
    'pageDescription' => 'View and update your administrator account details.',
    'content' => '<div class="au-page">' . $body . '</div>',
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
    <?php
}