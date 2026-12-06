<?php

declare(strict_types=1);

// Manage Users page: list, account detail, add administrator, deactivate/reactivate confirmation.
// Included by public/admin/users.php after authentication, system-administrator and CSRF checks.

require_once __DIR__ . '/../../services/admin-user-service.php';
foreach (['badge', 'button', 'stat-card', 'table'] as $auComponent) {
    require_once __DIR__ . '/../../components/ui/' . $auComponent . '.php';
}

function auE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function auQuery(): array
{
    return array_filter($_GET, 'is_string');
}

function auUrl(array $changes = []): string
{
    $query = array_filter(array_replace(auQuery(), $changes), static fn($v) => $v !== null && $v !== '');
    return '/admin/users.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function auSelect(string $name, string $label, array $options, string $selected, string $all = 'All'): string
{
    $html = '<label class="au-field"><span>' . auE($label) . '</span><select name="' . auE($name) . '"><option value="">' . auE($all) . '</option>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . auE($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . auE($text) . '</option>';
    }
    return $html . '</select></label>';
}

function auInput(string $name, string $label, string $type, string $value, array $errors, string $extra = ''): string
{
    $id = 'au-' . $name;
    $error = $errors[$name] ?? null;
    return '<div class="au-field"><label for="' . auE($id) . '"><span>' . auE($label) . '</span></label><input id="' . auE($id) . '" type="' . auE($type) . '" name="' . auE($name)
        . '" value="' . auE($value) . '" ' . $extra . ($error ? ' aria-invalid="true" aria-describedby="' . auE($id) . '-error"' : '') . '>'
        . ($error ? '<span class="au-error" id="' . auE($id) . '-error" role="alert">' . auE($error) . '</span>' : '') . '</div>';
}

function auFlash(?array $flash): string
{
    if (!$flash) {
        return '';
    }
    $html = '<p class="au-notice au-notice--' . auE($flash['type'] ?? 'info') . '" role="' . (($flash['type'] ?? '') === 'error' ? 'alert' : 'status') . '">' . auE($flash['message'] ?? '') . '</p>';
    if (!empty($flash['warning'])) {
        $html .= '<p class="au-notice au-notice--error" role="alert">' . auE($flash['warning']) . '</p>';
    }
    return $html;
}

function auLinkButton(string $text, string $url, string $variant = 'outline'): string
{
    return '<a class="ui-btn ui-btn--' . auE($variant) . ' ui-btn--medium au-link-btn" href="' . auE($url) . '">' . auE($text) . '</a>';
}

function auStatusBadge(string $status): string
{
    return renderBadge(['label' => ADMIN_USERS_STATUS[$status] ?? ucfirst($status), 'status' => $status]);
}

function auNameCell(array $row): string
{
    return auE($row['name']) . '<br><small>' . auE($row['reference']) . '</small>';
}

// ---------- list ----------
function auList(): string
{
    $f = adminUsersFilters($_GET);
    $data = adminUsersOverview($f);
    $totals = (array) $data['totals'];
    $clinics = array_map(static fn($c) => $c['name'], adminUsersClinics());
    ob_start();
    echo auFlash(adminUsersFlash());
    echo '<div class="au-stats">';
    foreach ([['Total accounts', $totals['total'], 'users'], ['Enabled', $totals['active'], 'user-round-check'], ['Deactivated', $totals['inactive'], 'calendar-x']] as [$label, $value, $icon]) {
        echo renderStatCard(['label' => $label, 'value' => number_format((int) $value), 'icon' => $icon, 'text' => 'All accounts (not affected by filters)']);
    }
    echo '</div>';
    ?>
    <form method="get" action="/admin/users.php" class="au-filters" aria-label="Search and filter users">
        <label class="au-field"><span>Search</span><input type="search" name="q" value="<?= auE($f['q']) ?>" maxlength="100" placeholder="Name, email or reference"></label>
        <?= auSelect('role', 'Role', ADMIN_USERS_ROLES, $f['role'], 'All roles') ?>
        <?= auSelect('status', 'Status', ADMIN_USERS_STATUS, $f['status'], 'All statuses') ?>
        <?= auSelect('clinic', 'Clinic', $clinics, (string) $f['clinic'], 'All clinics') ?>
        <label class="au-field"><span>Created from</span><input type="date" name="from" value="<?= auE($f['from']) ?>"></label>
        <label class="au-field"><span>Created to</span><input type="date" name="to" value="<?= auE($f['to']) ?>"></label>
        <div class="au-actions">
            <?= renderButton(['text' => 'Apply filters', 'type' => 'submit']) ?>
            <?= auLinkButton('Reset', '/admin/users.php') ?>
            <?= auLinkButton('Add user', '/admin/users.php?view=create', 'default') ?>
        </div>
    </form>
    <p class="au-note"><?= auE(number_format((int) $data['matching'])) ?> account(s) match the current search and filters. Last login is the last successful password sign-in recorded by the authentication service.</p>
    <?= renderTable([
        'id' => 'au-users', 'mode' => 'server', 'caption' => 'User accounts', 'query' => auQuery(), 'rows' => (array) $data['rows'], 'sortable' => true,
        'sortKey' => $f['sort'], 'sortDirection' => $f['dir'], 'params' => ['direction' => 'dir'],
        'columns' => [
            ['key' => 'name', 'label' => 'Name', 'sortable' => true, 'render' => static fn($v, array $r): string => auNameCell($r)],
            ['key' => 'email', 'label' => 'Email', 'sortable' => true],
            ['key' => 'role', 'label' => 'Role', 'sortable' => true, 'render' => static fn($v, array $r): string => auE(ADMIN_USERS_ROLES[$r['role_label']] ?? $r['role_label'])],
            ['key' => 'clinics', 'label' => 'Clinic(s)', 'render' => static fn($v, array $r): string => auE($r['clinics'] ?? 'Not applicable')],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'render' => static fn($v, array $r): string => auStatusBadge((string) $r['status'])],
            ['key' => 'created', 'label' => 'Created', 'sortable' => true],
            ['key' => 'last_login', 'label' => 'Last login', 'sortable' => true, 'render' => static fn($v, array $r): string => auE($r['signed_in'] ? $r['last_login'] : 'Never signed in')],
        ],
        'actions' => static fn(array $r): array => [
            ['label' => 'View details', 'accessibleLabel' => 'View details for ' . $r['name'], 'url' => '/admin/users.php?view=detail&account=' . rawurlencode((string) $r['id']), 'variant' => 'outline'],
            $r['status'] === 'active'
                ? ['label' => 'Deactivate', 'accessibleLabel' => 'Deactivate ' . $r['name'], 'url' => '/admin/users.php?view=status&do=deactivate&account=' . rawurlencode((string) $r['id']), 'variant' => 'outline']
                : ['label' => 'Reactivate', 'accessibleLabel' => 'Reactivate ' . $r['name'], 'url' => '/admin/users.php?view=status&do=reactivate&account=' . rawurlencode((string) $r['id']), 'variant' => 'outline'],
        ],
        'pagination' => ['enabled' => true, 'currentPage' => $f['page'], 'totalRecords' => (int) $data['matching'], 'pageSize' => ADMIN_USERS_PAGE_SIZE, 'pageSizeOptions' => [ADMIN_USERS_PAGE_SIZE]],
        'emptyState' => ['title' => 'No matching accounts', 'description' => 'Change the search or filters.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

// ---------- detail ----------
function auDetail(string $id): string
{
    $d = adminUsersDetail($id);
    $clinics = array_map(static fn($c) => $c['name'] . ' (' . $c['code'] . ')', (array) $d['clinics']);
    $rows = [
        ['User reference', $d['reference']], ['Account ID', $d['id']], ['Name', $d['name']], ['Email', $d['email']],
        ['Contact number', $d['contact'] ?? 'Not recorded'], ['Role', ADMIN_USERS_ROLES[$d['role_label']] ?? $d['role_label']],
        ['Assigned clinic(s)', $clinics ? implode(', ', $clinics) : 'Not applicable'], ['Status', ADMIN_USERS_STATUS[$d['status']] ?? $d['status']],
        ['Created', $d['created'] . ' (Asia/Colombo)'], ['Created by', $d['created_by'] ?? 'Not recorded'],
        ['Last successful login', $d['last_login'] ? $d['last_login'] . ' (Asia/Colombo)' : 'Never signed in'],
        ['Password change required', $d['must_change_password'] ? 'Yes (first sign-in pending)' : 'No'],
    ];
    if ($d['deactivation']) {
        $rows[] = ['Deactivated', $d['deactivation']['at'] . ' by ' . ($d['deactivation']['by'] ?? 'unknown')];
        $rows[] = ['Deactivation reason', $d['deactivation']['reason'] ?? 'Not recorded'];
    }
    ob_start();
    echo auFlash(adminUsersFlash());
    ?>
    <p><a href="/admin/users.php">Back to all users</a></p>
    <section class="au-panel"><h2><?= auE($d['name']) ?> <?= auStatusBadge((string) $d['status']) ?></h2>
        <dl class="au-dl">
            <?php foreach ($rows as [$label, $value]): ?>
                <div><dt><?= auE($label) ?></dt><dd><?= auE($value) ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <p class="au-note">Only operational account information is shown. Consultation notes and medical records are not available here.</p>
    </section>
    <section class="au-panel"><h2>Account actions</h2>
        <?php if ($d['upcoming_appointments'] !== null && (int) $d['upcoming_appointments'] > 0): ?>
            <p class="au-notice au-notice--info">This account has <?= auE($d['upcoming_appointments']) ?> upcoming pending or confirmed appointment(s). Deactivating access does not cancel or move them. Review them through the appointment and schedule pages.</p>
        <?php endif; ?>
        <div class="au-actions">
            <?php if ($d['can_deactivate']): ?>
                <?= auLinkButton('Deactivate account', '/admin/users.php?view=status&do=deactivate&account=' . rawurlencode($id)) ?>
            <?php endif; ?>
            <?php if ($d['can_reactivate']): ?>
                <?= auLinkButton('Reactivate account', '/admin/users.php?view=status&do=reactivate&account=' . rawurlencode($id)) ?>
            <?php endif; ?>
        </div>
        <?php if ($d['block_reason']): ?><p class="au-note"><?= auE($d['block_reason']) ?></p><?php endif; ?>
        <p class="au-note">Roles cannot be edited here. Passwords are never shown or replaced by an administrator.</p>
    </section>
    <?= renderTable([
        'id' => 'au-history', 'mode' => 'client', 'title' => 'Account-management history', 'rows' => (array) $d['history'],
        'columns' => [
            ['key' => 'at', 'label' => 'Time'], ['key' => 'action', 'label' => 'Action', 'render' => static fn($v, array $r): string => auE(ADMIN_USERS_EVENTS[$r['action']] ?? $r['action'])],
            ['key' => 'by', 'label' => 'By'], ['key' => 'reason', 'label' => 'Reason', 'render' => static fn($v, array $r): string => auE($r['reason'] ?? 'Not applicable')],
        ],
        'emptyState' => ['title' => 'No recorded events', 'description' => 'Account-management actions appear here.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

// ---------- add administrator ----------
function auCreate(): string
{
    $state = adminUsersFormState();
    $v = $state['values'] + ['full_name' => '', 'email' => '', 'contact' => '', 'level' => '', 'clinic_name' => ''];
    $e = $state['errors'];
    ob_start();
    ?>
    <p><a href="/admin/users.php">Back to all users</a></p>
    <?php if ($state['message']): ?><p class="au-notice au-notice--error" role="alert"><?= auE($state['message']) ?></p><?php endif; ?>
    <form method="post" action="/admin/users.php?view=create" class="au-form" id="au-create" novalidate>
        <input type="hidden" name="csrf" value="<?= auE(AuthService::csrf()) ?>">
        <input type="hidden" name="action" value="create_admin">
        <input type="hidden" name="request_id" value="<?= auE(adminUsersRequestId()) ?>">
        <h2>Add administrator</h2>
        <p class="au-note">Only Clinic Administrator and System Administrator accounts are created here. An email that already has an account is never converted.</p>
        <?= auInput('full_name', 'Full name', 'text', $v['full_name'], $e, 'maxlength="120" required autocomplete="off"') ?>
        <?= auInput('email', 'Email', 'email', $v['email'], $e, 'maxlength="254" required autocomplete="off"') ?>
        <?= auInput('contact', 'Contact number (optional)', 'tel', $v['contact'], $e, 'maxlength="30"') ?>
        <div class="au-field">
            <label for="au-level"><span>Administrator role</span></label>
            <select id="au-level" name="level" required<?= isset($e['level']) ? ' aria-invalid="true"' : '' ?>>
                <option value="">Choose a role</option>
                <option value="clinic"<?= $v['level'] === 'clinic' ? ' selected' : '' ?>>Clinic Administrator</option>
                <option value="system"<?= $v['level'] === 'system' ? ' selected' : '' ?>>System Administrator</option>
            </select>
            <?php if (isset($e['level'])): ?><span class="au-error" role="alert"><?= auE($e['level']) ?></span><?php endif; ?>
        </div>
        <fieldset class="au-field" id="au-clinic-set"><legend>New clinic (required for Clinic Administrators)</legend>
            <?= auInput('clinic_name', 'Clinic name', 'text', $v['clinic_name'], $e, 'maxlength="120" autocomplete="off"') ?>
            <span class="au-note">A new clinic with this name is added to the system, and this account becomes its only clinic administrator.</span>
        </fieldset>
        <div id="au-system-set" class="au-callout">
            <p><strong>System Administrator access.</strong> This role grants system-wide account-management access, including creating administrators and deactivating any account.</p>
            <label class="au-check"><input type="checkbox" name="confirm_system" value="1"><span>I understand and want to grant this access.</span></label>
            <?php if (isset($e['confirm_system'])): ?><span class="au-error" role="alert"><?= auE($e['confirm_system']) ?></span><?php endif; ?>
            <?= auInput('stepup_password', 'Your current password (required to confirm)', 'password', '', $e, 'autocomplete="current-password"') ?>
        </div>
        <?= auInput('temp_password', 'Temporary password', 'password', '', $e, 'autocomplete="new-password" minlength="12" maxlength="72" required') ?>
        <?= auInput('temp_password_confirm', 'Confirm temporary password', 'password', '', $e, 'autocomplete="new-password" maxlength="72" required') ?>
        <p class="au-note">Share the temporary password through a secure channel. It is never stored or shown again. The new administrator must change it at first sign-in before using the system.</p>
        <div class="au-actions">
            <?= renderButton(['text' => 'Create account', 'type' => 'submit']) ?>
            <?= auLinkButton('Cancel', '/admin/users.php') ?>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

// ---------- deactivate / reactivate confirmation ----------
function auStatus(string $id, string $do): string
{
    $d = adminUsersDetail($id);
    $state = adminUsersFormState();
    $deactivate = $do === 'deactivate';
    $e = $state['errors'];
    ob_start();
    ?>
    <p><a href="<?= auE('/admin/users.php?view=detail&account=' . rawurlencode($id)) ?>">Back to account</a></p>
    <?php if ($state['message']): ?><p class="au-notice au-notice--error" role="alert"><?= auE($state['message']) ?></p><?php endif; ?>
    <?php if (($deactivate && !$d['can_deactivate']) || (!$deactivate && !$d['can_reactivate'])): ?>
        <p class="au-notice au-notice--error" role="alert"><?= auE($d['block_reason'] ?? 'This action is not available for this account.') ?></p>
    <?php else: ?>
    <form method="post" action="<?= auE('/admin/users.php?view=status&do=' . $do . '&account=' . rawurlencode($id)) ?>" class="au-form" id="au-status">
        <input type="hidden" name="csrf" value="<?= auE(AuthService::csrf()) ?>">
        <input type="hidden" name="action" value="set_status">
        <input type="hidden" name="do" value="<?= auE($do) ?>">
        <input type="hidden" name="account" value="<?= auE($id) ?>">
        <input type="hidden" name="request_id" value="<?= auE(adminUsersRequestId()) ?>">
        <h2><?= $deactivate ? 'Deactivate' : 'Reactivate' ?> account</h2>
        <dl class="au-dl">
            <div><dt>Name</dt><dd><?= auE($d['name']) ?></dd></div>
            <div><dt>Email</dt><dd><?= auE($d['email']) ?></dd></div>
            <div><dt>Role</dt><dd><?= auE(ADMIN_USERS_ROLES[$d['role_label']] ?? $d['role_label']) ?></dd></div>
        </dl>
        <?php if ($deactivate): ?>
            <p>Sign-in and access will be blocked, and current sessions stop working. Appointment history, records, notifications, reports and audit history are kept. Appointments and schedules are not cancelled or changed.</p>
            <?php if ($d['upcoming_appointments'] !== null && (int) $d['upcoming_appointments'] > 0): ?>
                <p class="au-notice au-notice--info"><?= auE($d['upcoming_appointments']) ?> upcoming pending or confirmed appointment(s) remain assigned to this account. Review them separately.</p>
            <?php endif; ?>
        <?php else: ?>
            <p>Access is restored only after the user signs in again. Appointments, schedules and clinic assignments are not changed, and any pending password change is still required.</p>
        <?php endif; ?>
        <div class="au-field">
            <label for="au-reason"><span>Reason (required)</span></label>
            <textarea id="au-reason" name="reason" rows="3" maxlength="500" required<?= isset($e['reason']) ? ' aria-invalid="true"' : '' ?>><?= auE($state['values']['reason'] ?? '') ?></textarea>
            <?php if (isset($e['reason'])): ?><span class="au-error" role="alert"><?= auE($e['reason']) ?></span><?php endif; ?>
        </div>
        <label class="au-check"><input type="checkbox" name="confirm" value="1"><span>I confirm I want to <?= $deactivate ? 'deactivate' : 'reactivate' ?> this account.</span></label>
        <?php if (isset($e['confirm'])): ?><span class="au-error" role="alert"><?= auE($e['confirm']) ?></span><?php endif; ?>
        <div class="au-actions">
            <?= renderButton(['text' => $deactivate ? 'Deactivate account' : 'Reactivate account', 'type' => 'submit']) ?>
            <?= auLinkButton('Cancel', '/admin/users.php?view=detail&account=' . rawurlencode($id)) ?>
        </div>
    </form>
    <?php endif; ?>
    <?php
    return (string) ob_get_clean();
}

// ---------- page ----------
function renderAdminUsersPage(string $mode): void
{
    $error = null;
    $content = '';
    $view = $mode === 'denied' ? 'denied' : adminUsersText($_GET, 'view', 10);
    $id = adminUsersUuid(adminUsersText($_GET, 'account', 40) ?: '');
    $do = adminUsersText($_GET, 'do', 12) === 'reactivate' ? 'reactivate' : 'deactivate';
    try {
        if ($view === 'denied') {
            $content = '<p class="au-notice au-notice--error" role="alert">Only system administrators can manage users. Ask a system administrator if you need access.</p>';
        } else {
            $content = match (true) {
                $view === 'create' => auCreate(),
                $view === 'detail' && $id !== null => auDetail($id),
                $view === 'status' && $id !== null => auStatus($id, $do),
                default => auList(),
            };
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (SupabaseException $exception) {
        $error = ($exception->apiCode ?? '') === 'P0002' ? 'That account was not found.'
            : 'The request could not be completed. Check that the user-management migration has been applied. Nothing was changed.';
    }
    $body = ($error !== null ? '<p class="au-notice au-notice--error" role="alert">' . auE($error) . '</p><p><a href="/admin/users.php">Back to all users</a></p>' : $content);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Users | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/admin_users.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <script defer src="/assets/js/button.js"></script>
    <script defer src="/assets/js/table.js"></script>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'admin', 'activePage' => 'users', 'pageTitle' => 'Admin Dashboard', 'headingTitle' => 'Manage Users',
    'pageDescription' => 'View accounts, add administrators, and deactivate or reactivate access.',
    'className' => 'admin-users', 'user' => ['roleLabel' => 'System Admin', 'initials' => 'A'],
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'content' => '<div class="au-page">' . $body . '</div>',
]) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => {
        window.lucide?.createIcons();
        document.querySelectorAll("form.au-form").forEach((form) => {
            form.addEventListener("submit", () => {
                form.querySelectorAll("button[type=submit]").forEach((b) => { b.disabled = true; b.textContent = "Working…"; });
            });
        });
        const level = document.getElementById("au-level");
        if (level) {
            const sync = () => {
                document.getElementById("au-clinic-set").hidden = level.value === "system";
                document.getElementById("au-system-set").hidden = level.value !== "system";
            };
            level.addEventListener("change", sync);
            sync();
        }
    });
</script>
</body>
</html>
    <?php
}
