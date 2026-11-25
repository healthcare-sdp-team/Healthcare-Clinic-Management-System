<?php

declare(strict_types=1);

require_once __DIR__ . '/profile-media-preview.php';

require_once __DIR__ . '/../../components/ui/badge.php';
require_once __DIR__ . '/../../components/ui/button.php';
require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../components/ui/table.php';

function doctorProfileInitials(string $name): string
{
    preg_match_all('/(?:^|\s)(\p{L}\p{M}*)/u', trim($name), $matches);
    return strtoupper(implode('', array_slice($matches[1], 0, 2))) ?: 'D';
}

function doctorProfileText(?string $value, string $fallback = 'Not provided'): string
{
    return dashboardEscape($value !== null && trim($value) !== '' ? $value : $fallback);
}

function doctorProfileCard(string $content): string
{
    return renderCard([
        'content' => $content,
        'padding' => 'none',
        'rounded' => 'lg',
        'shadow' => 'md',
        'hover' => false,
        'glow' => false,
        'className' => 'doctor-profile-card',
    ]);
}

function doctorProfileState(string $title, string $message, bool $retry = false, bool $clinics = false): string
{
    $form = $retry
        ? '<form method="get" action="/doctor/profile.php' . ($clinics ? '#clinics-services' : '') . '">'
            . ($clinics ? '<input type="hidden" name="clinics" value="1">' : '')
            . renderButton(['type' => 'submit', 'text' => 'Try again', 'variant' => 'outline', 'size' => 'small'])
            . '</form>'
        : '';

    return doctorProfileCard(
        '<div class="doctor-profile-state"><p class="type-card"><strong>' . dashboardEscape($title)
        . '</strong></p><p>' . dashboardEscape($message) . '</p>' . $form . '</div>'
    );
}

function doctorAssignmentError(): string
{
    return doctorProfileState(
        'Could not load clinic assignments',
        'Your other profile information is still available.',
        retry: true,
        clinics: true
    );
}

function renderDoctorAssignments(array $assignments): string
{
    if ($assignments === []) {
        return doctorProfileState('No clinic assignments', 'Assigned clinics and services will appear here.');
    }

    $groups = [];
    foreach ($assignments as $assignment) {
        $relation = $assignment['clinic_service'] ?? [];
        $clinic = $relation['clinic'] ?? [];
        $key = $clinic['id'] ?? '';
        $groups[$key]['clinic'] = $clinic;
        $groups[$key]['rows'][] = [
            'service' => $relation['service']['name'] ?? 'Service details unavailable',
            'status' => $assignment['status'],
        ];
    }

    $content = '<div class="doctor-profile-clinic-list">';
    foreach (array_values($groups) as $index => $group) {
        $name = $group['clinic']['name'] ?? 'Clinic details unavailable';
        $content .= doctorProfileCard(renderTable([
            'id' => 'doctor-clinic-' . ($index + 1),
            'title' => $name,
            'caption' => 'Assigned services at ' . $name,
            'description' => $group['clinic']['address'] ?? '',
            'columns' => [
                ['key' => 'service', 'label' => 'Healthcare service'],
                ['key' => 'status', 'label' => 'Assignment status', 'type' => 'badge'],
            ],
            'rows' => $group['rows'],
            'sortable' => false,
            'pagination' => ['enabled' => false],
            'footer' => false,
        ]));
    }

    return $content . '</div>';
}

function doctorProfileList(array $items): string
{
    if ($items === []) {
        return '<p class="doctor-profile-muted">Not provided</p>';
    }

    $content = '<ul class="doctor-profile-tags">';
    foreach ($items as $item) {
        $content .= '<li>' . renderBadge(['label' => $item, 'color' => 'neutral', 'variant' => 'soft']) . '</li>';
    }
    return $content . '</ul>';
}

function renderDoctorProfileEditor(array $editor): string
{
    $fields = [
        'contact_number' => ['Contact number', ''],
        'languages' => ['Languages spoken', 'Enter one language per line. Leave blank to clear the list.'],
        'biography' => ['Professional biography', ''],
    ];
    ob_start();
    ?>
    <section id="edit-profile" class="doctor-profile__panel" role="tabpanel" aria-labelledby="tab-edit-profile" tabindex="-1">
        <form class="doctor-profile-editor" method="post" action="/doctor/profile.php#edit-profile" data-doctor-profile-editor>
            <h2 id="edit-profile-heading" class="type-card">Edit profile</h2>
            <?php if ($editor['message'] !== ''): ?>
                <p class="doctor-profile-error" role="alert"><?= dashboardEscape($editor['message']) ?></p>
            <?php endif; ?>
            <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
            <input type="hidden" name="edit_ticket" value="<?= dashboardEscape($editor['ticket']) ?>">
            <?php foreach ($fields as $field => [$label, $hint]): ?>
                <?php
                $id = 'edit-' . $field;
                $error = $editor['errors'][$field] ?? '';
                $latest = $editor['latest'][$field] ?? null;
                $descriptions = array_filter([
                    $hint !== '' ? $id . '-hint' : '',
                    $error !== '' ? $id . '-error' : '',
                    $latest !== null ? $id . '-current' : '',
                ]);
                $attributes = ' id="' . $id . '" name="' . $field . '"'
                    . ($error !== '' ? ' aria-invalid="true"' : '')
                    . ($descriptions !== [] ? ' aria-describedby="' . implode(' ', $descriptions) . '"' : '');
                ?>
                <div class="doctor-profile-edit-field">
                    <label for="<?= $id ?>"><?= dashboardEscape($label) ?></label>
                    <?php if ($hint !== ''): ?>
                        <p id="<?= $id ?>-hint" class="doctor-profile-muted"><?= dashboardEscape($hint) ?></p>
                    <?php endif; ?>
                    <?php if ($latest !== null): ?>
                        <p id="<?= $id ?>-current" class="doctor-profile-current"><strong>Currently saved</strong>
                            <span><?= doctorProfileText($latest) ?></span></p>
                    <?php endif; ?>
                    <?php if ($field === 'contact_number' && !str_contains($editor['values'][$field], "\n")
                        && !str_contains($editor['values'][$field], "\r")): ?>
                        <input type="tel" autocomplete="tel"<?= $attributes ?> value="<?= dashboardEscape($editor['values'][$field]) ?>">
                    <?php else: ?>
                        <textarea rows="<?= $field === 'biography' ? 5 : 3 ?>"<?= $attributes ?>>
<?= dashboardEscape($editor['values'][$field]) ?></textarea>
                    <?php endif; ?>
                    <?php if ($error !== ''): ?>
                        <p id="<?= $id ?>-error" class="doctor-profile-error"><?= dashboardEscape($error) ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="doctor-profile-edit-actions">
                <?= renderButton([
                    'type' => 'submit',
                    'text' => $editor['latest'] === [] ? 'Save changes' : 'Save reviewed changes',
                    'variant' => 'primary',
                ]) ?>
                <a href="/doctor/profile.php">Cancel</a>
                <p role="status" data-doctor-profile-save-status></p>
            </div>
        </form>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean());
}

function renderDoctorProfile(
    array $profile,
    array $account,
    string $initials,
    ?string $assignments,
    ?array $editor = null,
    ?string $notice = null,
    bool $noticeIsError = false,
    string $corrections = ''
): string
{
    $isPublic = $profile['is_public'];
    $specialisations = $profile['specialisations'];
    $qualifications = $profile['qualifications'];
    $visibility = renderBadge([
        'label' => $isPublic ? 'Public profile visible' : 'Public profile hidden',
        'color' => $isPublic ? 'info' : 'neutral',
        'variant' => 'soft',
    ]);

    $hasCorrections = $corrections !== '';
    $hasEditor = $editor !== null;

    ob_start();
    ?>
    <article class="doctor-profile doctor-profile--tabs" aria-label="Doctor profile" data-doctor-profile-tabs>

        <?php if ($notice !== null): ?>
            <p role="<?= $noticeIsError ? 'alert' : 'status' ?>" class="doctor-profile-notice<?= $noticeIsError ? ' doctor-profile-error' : '' ?>">
                <?= dashboardEscape($notice) ?>
            </p>
        <?php endif; ?>

        <?php /* ---------- Hero (always visible) ---------- */ ?>
        <?php ob_start(); ?>
        <div class="doctor-profile-hero">
            <span class="dashboard-avatar doctor-profile-avatar" aria-hidden="true"><?= dashboardEscape($initials) ?></span>
            <div class="doctor-profile-identity">
                <h2 class="type-section"><?= doctorProfileText($profile['full_name']) ?></h2>
                <p><?= doctorProfileText($profile['designation'], 'Doctor') ?> <span aria-hidden="true">·</span>
                    <span class="doctor-profile-code"><?= doctorProfileText($profile['doctor_code']) ?></span></p>
                <?php if ($specialisations !== []): ?>
                    <?= doctorProfileList($specialisations) ?>
                <?php endif; ?>
            </div>
            <div class="doctor-profile-statuses">
                <?= renderBadge(['status' => $account['status'], 'label' => ucfirst($account['status']) . ' account', 'dot' => true]) ?>
                <?= $visibility ?>
            </div>
        </div>
        <?= doctorProfileCard(ob_get_clean()) ?>

        <?= renderDoctorMediaPreview(true) ?>

        <?php
        /* ---------- Tabs ---------- */
        $tabs = [
            ['id' => 'personal-information',   'label' => 'Personal',       'icon' => 'user-round'],
            ['id' => 'professional-information','label' => 'Professional',   'icon' => 'briefcase-medical'],
            ['id' => 'clinics-services',       'label' => 'Clinics & services', 'icon' => 'building-2'],
        ];
        if ($hasCorrections) {
            $tabs[] = ['id' => 'correction-requests', 'label' => 'Corrections', 'icon' => 'message-square-warning'];
        }
        if ($hasEditor) {
            $tabs[] = ['id' => 'edit-profile', 'label' => 'Edit profile', 'icon' => 'pencil'];
        }
        $firstTabId = $tabs[0]['id'];
        ?>
        <div class="doctor-profile-nav" role="tablist" aria-label="Profile sections" data-doctor-tabs>
            <?php foreach ($tabs as $i => $tab): ?>
                <button
                    type="button"
                    role="tab"
                    id="tab-<?= dashboardEscape($tab['id']) ?>"
                    class="doctor-profile-nav__tab"
                    data-doctor-tab="<?= dashboardEscape($tab['id']) ?>"
                    aria-controls="<?= dashboardEscape($tab['id']) ?>"
                    aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                    tabindex="<?= $i === 0 ? '0' : '-1' ?>">
                    <i data-lucide="<?= dashboardEscape($tab['icon']) ?>" aria-hidden="true"></i>
                    <span><?= dashboardEscape($tab['label']) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <?php
        /* ---------- Panels ---------- */
        $activePanel = $hasEditor ? 'edit-profile' : $firstTabId;
        $panelAttr = static fn (string $id): string =>
            $id === $activePanel ? '' : ' hidden';
        ?>

        <section id="personal-information" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-personal-information" tabindex="-1"<?= $panelAttr('personal-information') ?>>
            <?php ob_start(); ?>
            <h2 class="type-card"><i data-lucide="user-round" aria-hidden="true"></i> Personal information</h2>
            <dl class="doctor-profile-fields">
                <div><dt>Full name</dt><dd><?= doctorProfileText($profile['full_name']) ?></dd></div>
                <div><dt>Registered email</dt><dd><?= doctorProfileText($account['email']) ?></dd></div>
                <div><dt>Contact number</dt><dd><?= doctorProfileText($profile['contact_number']) ?></dd></div>
                <div><dt>Languages spoken</dt><dd><?= doctorProfileList($profile['languages']) ?></dd></div>
            </dl>
            <?= doctorProfileCard(ob_get_clean()) ?>
        </section>

        <section id="professional-information" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-professional-information" tabindex="-1"<?= $panelAttr('professional-information') ?>>
            <?php ob_start(); ?>
            <h2 class="type-card"><i data-lucide="briefcase-medical" aria-hidden="true"></i> Professional information</h2>
            <dl class="doctor-profile-fields">
                <div><dt>Doctor code</dt><dd><?= doctorProfileText($profile['doctor_code']) ?></dd></div>
                <div><dt>Medical registration</dt><dd><?= doctorProfileText($profile['registration_number']) ?></dd></div>
                <div><dt>Professional designation</dt><dd><?= doctorProfileText($profile['designation']) ?></dd></div>
                <div><dt>Specialisations</dt><dd><?= doctorProfileList($specialisations) ?></dd></div>
                <div class="doctor-profile-field-wide"><dt>Qualifications</dt><dd>
                    <?php if ($qualifications === []): ?>
                        <p class="doctor-profile-muted">Not provided</p>
                    <?php else: ?>
                        <ul class="doctor-profile-qualifications">
                            <?php foreach ($qualifications as $qualification): ?>
                                <li><strong><?= doctorProfileText($qualification['title']) ?></strong>
                                    <span><?= doctorProfileText($qualification['institution']) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </dd></div>
                <div class="doctor-profile-field-wide"><dt>Biography</dt>
                    <dd class="doctor-profile-biography"><?= doctorProfileText($profile['biography']) ?></dd>
                </div>
            </dl>
            <?= doctorProfileCard(ob_get_clean()) ?>
        </section>

        <section id="clinics-services" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-clinics-services" tabindex="-1"<?= $panelAttr('clinics-services') ?>>
            <div class="doctor-profile__panel-intro">
                <h2 class="type-section">Clinics &amp; services</h2>
                <p class="doctor-profile-muted">Assignments are managed by your administrator.</p>
            </div>
            <?php if ($assignments !== null): ?>
                <?= $assignments ?>
            <?php else: ?>
                <p role="status" data-doctor-clinics-status></p>
                <div data-doctor-clinics aria-busy="false">
                    <a href="/doctor/profile.php?clinics=1#clinics-services" data-doctor-clinics-fallback>Load clinic assignments</a>
                </div>
                <template data-doctor-clinics-error><?= doctorAssignmentError() ?></template>
            <?php endif; ?>
        </section>

        <?php if ($hasCorrections): ?>
            <section id="correction-requests" class="doctor-profile__panel" role="tabpanel"
                     aria-labelledby="tab-correction-requests" tabindex="-1"<?= $panelAttr('correction-requests') ?>>
                <?= $corrections ?>
            </section>
        <?php endif; ?>

        <?php if ($hasEditor): ?>
            <?= renderDoctorProfileEditor($editor) ?>
        <?php endif; ?>

    </article>
    <script src="/assets/js/doctor-profile.js" defer></script>
    <?php
    return ob_get_clean();
}