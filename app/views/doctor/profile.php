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

function doctorProfileCard(string $content, string $extraClass = ''): string
{
    return renderCard([
        'content' => $content,
        'padding' => 'none',
        'rounded' => 'lg',
        'shadow' => 'md',
        'hover' => false,
        'glow' => false,
        'className' => trim('doctor-profile-card ' . $extraClass),
    ]);
}

function doctorProfileState(string $title, string $message, bool $retry = false, bool $clinics = false, string $icon = 'inbox'): string
{
    $form = $retry
        ? '<form method="get" action="/doctor/profile.php' . ($clinics ? '#clinics-services' : '') . '" class="doctor-state__action">'
            . ($clinics ? '<input type="hidden" name="clinics" value="1">' : '')
            . renderButton(['type' => 'submit', 'text' => 'Try again', 'variant' => 'primary', 'size' => 'small'])
            . '</form>'
        : '';

    return doctorProfileCard(
        '<div class="doctor-state">'
        . '<span class="doctor-state__icon" aria-hidden="true"><i data-lucide="' . dashboardEscape($icon) . '"></i></span>'
        . '<p class="doctor-state__title">' . dashboardEscape($title) . '</p>'
        . '<p class="doctor-state__desc">' . dashboardEscape($message) . '</p>'
        . $form
        . '</div>',
        'doctor-profile-card--state'
    );
}

function doctorAssignmentError(): string
{
    return doctorProfileState(
        'Could not load clinic assignments',
        'Your other profile information is still available.',
        retry: true,
        clinics: true,
        icon: 'alert-triangle'
    );
}

function renderDoctorAssignments(array $assignments): string
{
    if ($assignments === []) {
        return doctorProfileState(
            'No clinic assignments',
            'Assigned clinics and services will appear here once an administrator links your account.',
            icon: 'building-2'
        );
    }

    $groups = [];
    foreach ($assignments as $assignment) {
        $relation = $assignment['clinic_service'] ?? [];
        $clinic = $relation['clinic'] ?? [];
        $key = $clinic['id'] ?? '';
        $groups[$key]['clinic'] = $clinic;
        $groups[$key]['rows'][] = [
            'service' => $relation['service']['name'] ?? 'Service details unavailable',
            'doctor_fee' => $assignment['doctor_fee'] ?? null,
            'status' => $assignment['status'],
            'assigned_date' => isset($assignment['assigned_at']) ? substr($assignment['assigned_at'], 0, 10) : null,
        ];
    }

    $content = '<div class="doctor-clinic-grid">';
    foreach (array_values($groups) as $index => $group) {
        $name = $group['clinic']['name'] ?? 'Clinic details unavailable';
        $content .= '<article class="doctor-clinic-card">'
            . '<header class="doctor-clinic-card__head">'
            . '<span class="doctor-clinic-card__icon" aria-hidden="true"><i data-lucide="building-2"></i></span>'
            . '<div class="doctor-clinic-card__title">'
            . '<h3>' . dashboardEscape($name) . '</h3>'
            . (!empty($group['clinic']['address'])
                ? '<p class="doctor-clinic-card__meta">' . dashboardEscape($group['clinic']['address']) . '</p>'
                : '')
            . '</div>'
            . '</header>'
            . '<div class="doctor-clinic-card__table">'
            . renderTable([
                'id' => 'doctor-clinic-' . ($index + 1),
                'title' => '',
                'header' => false,
                'footer' => false,
                'columns' => [
                    ['key' => 'service', 'label' => 'Healthcare service'],
                    ['key' => 'doctor_fee', 'label' => 'Doctor consultation fee', 'type' => 'currency', 'currency' => 'LKR', 'precision' => 2],
                    ['key' => 'status', 'label' => 'Assignment status', 'type' => 'badge'],
                    ['key' => 'assigned_date', 'label' => 'Assigned date', 'type' => 'date'],
                ],
                'rows' => $group['rows'],
                'sortable' => false,
                'pagination' => ['enabled' => false],
                'striped' => false,
                'hover' => false,
            ])
            . '</div>'
            . '</article>';
    }

    return $content . '</div>';
}

function doctorProfileList(array $items, string $emptyLabel = 'Not provided'): string
{
    if ($items === []) {
        return '<p class="doctor-profile-muted">' . dashboardEscape($emptyLabel) . '</p>';
    }

    $content = '<ul class="doctor-profile-tags">';
    foreach ($items as $item) {
        $content .= '<li>' . renderBadge(['label' => $item, 'color' => 'primary', 'variant' => 'soft', 'size' => 'small']) . '</li>';
    }
    return $content . '</ul>';
}


function renderDoctorProfileEditor(array $editor): string
{
    $fields = [
        'full_name' => [
            'Full name',
            'Enter your full professional name.',
            'user-round',
        ],
        'contact_number' => [
            'Contact number',
            'Your reachable phone number with country code.',
            'phone',
        ],
        'registration_number' => [
            'Medical registration number',
            'Enter your medical registration number.',
            'badge-check',
        ],
        'designation' => [
            'Professional designation',
            'Enter your current professional designation. Existing designations cannot be cleared.',
            'briefcase-medical',
        ],
        'specialisations' => [
            'Specialisations',
            'One specialisation per line. Leave blank to clear the list.',
            'stethoscope',
        ],
        'languages' => [
            'Languages spoken',
            'One language per line. Leave blank to clear the list.',
            'languages',
        ],
        'qualifications' => [
            'Qualifications',
            'Add your professional qualifications and institutions.',
            'graduation-cap',
        ],
        'biography' => [
            'Professional biography',
            'A short professional summary shown on your public profile.',
            'file-text',
        ],
    ];

    $requiredFields = [
        'full_name',
        'registration_number',
    ];

    $wideFields = [
        'qualifications',
        'biography',
    ];

    // Render an existing or empty qualification row.
    $renderQualificationRow = static function (
        int $index,
        array $qualification
    ): void {
        ?>
        <div class="doctor-info-card"
             data-doctor-qualification-row>

            <div class="doctor-form__actions">

                <strong data-qualification-heading>
                    Qualification <?= $index + 1 ?>
                </strong>

                <button type="button"
                        class="doctor-icon-btn"
                        data-doctor-remove-qualification
                        aria-label="Remove qualification <?= $index + 1 ?>">
                    <i data-lucide="trash-2" aria-hidden="true"></i>
                </button>

            </div>

            <div class="doctor-editor__fields">

                <div class="doctor-field">

                    <label class="doctor-field__label"
                           for="qualification-<?= $index ?>-title"
                           data-qualification-title-label>
                        Qualification title
                    </label>

                    <input type="text"
                           id="qualification-<?= $index ?>-title"
                           name="qualifications[<?= $index ?>][title]"
                           value="<?= dashboardEscape($qualification['title'] ?? '') ?>"
                           placeholder="e.g. MBBS"
                           data-qualification-title>

                </div>

                <div class="doctor-field">

                    <label class="doctor-field__label"
                           for="qualification-<?= $index ?>-institution"
                           data-qualification-institution-label>
                        Institution
                    </label>

                    <input type="text"
                           id="qualification-<?= $index ?>-institution"
                           name="qualifications[<?= $index ?>][institution]"
                           value="<?= dashboardEscape($qualification['institution'] ?? '') ?>"
                           placeholder="e.g. University of Colombo"
                           data-qualification-institution>

                </div>

            </div>

        </div>
        <?php
    };

    ob_start();
    ?>

    <section id="edit-profile"
             class="doctor-profile__panel"
             role="tabpanel"
             aria-labelledby="tab-edit-profile"
             tabindex="-1">

        <form class="doctor-editor"
              method="post"
              action="/doctor/profile.php#edit-profile"
              data-doctor-profile-editor>

            <header class="doctor-editor__head">

                <span class="doctor-editor__icon" aria-hidden="true">
                    <i data-lucide="pencil"></i>
                </span>

                <div>
                    <h2 id="edit-profile-heading"
                        class="doctor-editor__title">
                        Edit profile
                    </h2>

                    <p class="doctor-profile-muted">
                        Update your personal and professional information.
                        Saved changes are applied directly to your profile.
                    </p>
                </div>

            </header>

            <?php if ($editor['message'] !== ''): ?>

                <p class="doctor-profile-error" role="alert">
                    <?= dashboardEscape($editor['message']) ?>
                </p>

            <?php endif; ?>

            <input type="hidden"
                   name="csrf"
                   value="<?= dashboardEscape(AuthService::csrf()) ?>">

            <input type="hidden"
                   name="edit_ticket"
                   value="<?= dashboardEscape($editor['ticket']) ?>">

            <div class="doctor-editor__fields">

                <?php foreach ($fields as $field => [$label, $hint, $icon]): ?>

                    <?php
                    $id = 'edit-' . $field;
                    $error = $editor['errors'][$field] ?? '';
                    $latest = $editor['latest'][$field] ?? null;
                    $required = in_array($field, $requiredFields, true);
                    $wide = in_array($field, $wideFields, true);

                    $value = $editor['values'][$field]
                        ?? ($field === 'qualifications' ? [] : '');

                    $descriptions = array_filter([
                        $hint !== '' ? $id . '-hint' : '',
                        $error !== '' ? $id . '-error' : '',
                        $latest !== null ? $id . '-current' : '',
                    ]);

                    $attributes = ' id="' . $id . '" name="' . $field . '"'
                        . ($required ? ' required' : '')
                        . ($error !== '' ? ' aria-invalid="true"' : '')
                        . ($descriptions !== []
                            ? ' aria-describedby="' . implode(' ', $descriptions) . '"'
                            : '');
                    ?>

                    <div class="doctor-field <?= $wide ? 'doctor-field--wide' : '' ?>">

                        <?php if ($field === 'qualifications'): ?>

                            <span id="<?= $id ?>-label"
                                  class="doctor-field__label">

                                <i data-lucide="<?= dashboardEscape($icon) ?>"
                                   aria-hidden="true"></i>

                                <?= dashboardEscape($label) ?>

                            </span>

                        <?php else: ?>

                            <label for="<?= $id ?>"
                                   class="doctor-field__label">

                                <i data-lucide="<?= dashboardEscape($icon) ?>"
                                   aria-hidden="true"></i>

                                <?= dashboardEscape($label) ?>

                                <?= $required ? ' *' : '' ?>

                            </label>

                        <?php endif; ?>

                        <?php if ($hint !== ''): ?>

                            <p id="<?= $id ?>-hint"
                               class="doctor-field__hint">

                                <?= dashboardEscape($hint) ?>

                            </p>

                        <?php endif; ?>

                        <?php if ($latest !== null): ?>

                            <div id="<?= $id ?>-current"
                                 class="doctor-field__current">

                                <strong>Currently saved</strong>

                                <?php if ($field === 'qualifications'): ?>

                                    <?php if ($latest === []): ?>

                                        <span>Not provided</span>

                                    <?php else: ?>

                                        <ul class="doctor-qualifications">

                                            <?php foreach ($latest as $qualification): ?>

                                                <li class="doctor-qualifications__item">

                                                    <div>

                                                        <strong>
                                                            <?= doctorProfileText($qualification['title']) ?>
                                                        </strong>

                                                        <span>
                                                            <?= doctorProfileText($qualification['institution']) ?>
                                                        </span>

                                                    </div>

                                                </li>

                                            <?php endforeach; ?>

                                        </ul>

                                    <?php endif; ?>

                                <?php else: ?>

                                    <span>
                                        <?= doctorProfileText($latest) ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                        <?php if ($field === 'qualifications'): ?>

                            <?php
                            $rows = $value === []
                                ? [['title' => '', 'institution' => '']]
                                : array_values($value);
                            ?>

                            <div class="doctor-form"
                                 role="group"
                                 aria-labelledby="<?= $id ?>-label"
                                 aria-describedby="<?= implode(' ', $descriptions) ?>"
                                 <?= $error !== '' ? 'aria-invalid="true"' : '' ?>
                                 data-doctor-qualification-list>

                                <?php foreach ($rows as $index => $qualification): ?>

                                    <?php $renderQualificationRow($index, $qualification); ?>

                                <?php endforeach; ?>

                            </div>

                            <template data-doctor-qualification-template>

                                <?php $renderQualificationRow(0, [
                                    'title' => '',
                                    'institution' => '',
                                ]); ?>

                            </template>

                            <div>

                                <button type="button"
                                        class="doctor-link"
                                        data-doctor-add-qualification>

                                    <i data-lucide="plus" aria-hidden="true"></i>
                                    Add qualification

                                </button>

                            </div>

                        <?php elseif ($field === 'contact_number'
                            && !str_contains($value, "\n")
                            && !str_contains($value, "\r")): ?>

                            <input type="tel"
                                   autocomplete="tel"
                                   <?= $attributes ?>
                                   value="<?= dashboardEscape($value) ?>"
                                   placeholder="+94 77 123 4567">

                        <?php elseif ($field === 'contact_number'): ?>

                            <textarea rows="2"
                                      <?= $attributes ?>
                                      placeholder="+94 77 123 4567"><?= dashboardEscape($value) ?></textarea>

                        <?php elseif ($field === 'full_name'): ?>

                            <input type="text"
                                   autocomplete="name"
                                   <?= $attributes ?>
                                   value="<?= dashboardEscape($value) ?>"
                                   placeholder="Dr. Full Name">

                        <?php elseif ($field === 'registration_number'): ?>

                            <input type="text"
                                   <?= $attributes ?>
                                   value="<?= dashboardEscape($value) ?>"
                                   placeholder="Medical registration number">

                        <?php elseif ($field === 'designation'): ?>

                            <input type="text"
                                   <?= $attributes ?>
                                   value="<?= dashboardEscape($value) ?>"
                                   placeholder="e.g. Consultant Physician">

                        <?php elseif ($field === 'specialisations'): ?>

                            <textarea rows="3"
                                      <?= $attributes ?>
                                      placeholder="General Medicine&#10;Cardiology"><?= dashboardEscape($value) ?></textarea>

                        <?php elseif ($field === 'languages'): ?>

                            <textarea rows="3"
                                      <?= $attributes ?>
                                      placeholder="English&#10;Sinhala&#10;Tamil"><?= dashboardEscape($value) ?></textarea>

                        <?php else: ?>

                            <textarea rows="5"
                                      <?= $attributes ?>
                                      placeholder="Write a short professional summary…"><?= dashboardEscape($value) ?></textarea>

                        <?php endif; ?>

                        <?php if ($error !== ''): ?>

                            <p id="<?= $id ?>-error"
                               class="doctor-field__error"
                               role="alert">

                                <?= dashboardEscape($error) ?>

                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

            <footer class="doctor-editor__actions">

                <?= renderButton([
                    'type' => 'submit',
                    'text' => $editor['latest'] === []
                        ? 'Save changes'
                        : 'Save reviewed changes',
                    'variant' => 'primary',
                    'size' => 'large',
                ]) ?>

                <a href="/doctor/profile.php" class="doctor-link">
                    Cancel
                </a>

                <p role="status"
                   class="doctor-editor__status"
                   data-doctor-profile-save-status></p>

            </footer>

        </form>

    </section>

    <?php

    return doctorProfileCard(
        ob_get_clean(),
        'doctor-profile-card--editor'
    );
}

function renderDoctorProfile(
    array $profile,
    array $account,
    string $initials,
    ?string $assignments,
    ?array $editor = null,
    ?string $notice = null,
    bool $noticeIsError = false
): string
{
    $isPublic = $profile['is_public'];
    $specialisations = $profile['specialisations'];
    $qualifications = $profile['qualifications'];
    $hasEditor = $editor !== null;
    $hasPicture = !empty($profile['profile_picture_path']);

    ob_start();
    ?>
    <article class="doctor-profile doctor-profile--tabs" aria-label="Doctor profile" data-doctor-profile-tabs>

        <?php if ($notice !== null): ?>
            <div role="<?= $noticeIsError ? 'alert' : 'status' ?>"
                 class="doctor-toast <?= $noticeIsError ? 'doctor-toast--error' : 'doctor-toast--success' ?>"
                 data-doctor-toast>
                <i data-lucide="<?= $noticeIsError ? 'alert-circle' : 'check-circle-2' ?>" aria-hidden="true"></i>
                <span><?= dashboardEscape($notice) ?></span>
            </div>
        <?php endif; ?>

        <?php /* ---------- Hero ---------- */ ?>
        <section class="doctor-hero" aria-labelledby="doctor-hero-name">
            <div class="doctor-hero__avatar-wrap" data-doctor-avatar>
                <span class="doctor-hero__avatar" aria-hidden="true">
                    <span class="doctor-hero__initials"><?= dashboardEscape($initials) ?></span>
                    <?php if ($hasPicture): ?>
                        <img src="/doctor/profile-media.php?kind=picture" alt=""
                             data-doctor-saved-picture class="doctor-hero__image">
                    <?php endif; ?>
                </span>
                <span class="doctor-hero__online-dot" aria-hidden="true"></span>
            </div>

            <div class="doctor-hero__identity">
                <div class="doctor-hero__badges">
                    <?= renderBadge(['status' => $account['status'], 'label' => ucfirst($account['status']), 'dot' => true, 'size' => 'small']) ?>
                    <?= renderBadge([
                        'label' => $isPublic ? 'Public profile' : 'Private profile',
                        'color' => $isPublic ? 'info' : 'neutral',
                        'variant' => 'soft',
                        'size' => 'small',
                    ]) ?>
                </div>
                <h1 id="doctor-hero-name" class="doctor-hero__name"><?= doctorProfileText($profile['full_name']) ?></h1>
                <p class="doctor-hero__role">
                    <?= doctorProfileText($profile['designation'], 'Doctor') ?>
                    <span class="doctor-hero__sep" aria-hidden="true">·</span>
                    <span class="doctor-hero__code">
                        <i data-lucide="id-card" aria-hidden="true"></i>
                        <?= doctorProfileText($profile['doctor_code']) ?>
                    </span>
                </p>
                <?php if ($specialisations !== []): ?>
                    <?= doctorProfileList($specialisations) ?>
                <?php endif; ?>
            </div>

            <div class="doctor-hero__actions">
                <a href="/doctor/profile-public-preview.php" class="doctor-icon-btn" title="Public profile preview" aria-label="Public profile preview">
                    <i data-lucide="eye" aria-hidden="true"></i>
                </a>
                <a href="/doctor/profile.php?edit=1#edit-profile" class="doctor-hero__cta">
                    <i data-lucide="pencil" aria-hidden="true"></i>
                    <span>Edit profile</span>
                </a>
            </div>
        </section>

        <?php
        /* ---------- Tabs (Picture is now a tab) ---------- */
        $tabs = [
            ['id' => 'personal-information',    'label' => 'Personal',      'icon' => 'user-round'],
            ['id' => 'professional-information','label' => 'Professional',  'icon' => 'briefcase-medical'],
            ['id' => 'clinics-services',        'label' => 'Assigned Clinics & Services', 'icon' => 'building-2'],
            ['id' => 'profile-picture-management','label' => 'Picture',     'icon' => 'image'],
        ];
        if ($hasEditor) {
            $tabs[] = ['id' => 'edit-profile', 'label' => 'Edit', 'icon' => 'pencil'];
        }
        $firstTabId = $tabs[0]['id'];
        $activePanel = $hasEditor ? 'edit-profile' : $firstTabId;
        ?>
        <nav class="doctor-tabs" role="tablist" aria-label="Profile sections" data-doctor-tabs>
            <div class="doctor-tabs__scroll">
                <?php foreach ($tabs as $i => $tab): ?>
                    <button
                        type="button"
                        role="tab"
                        id="tab-<?= dashboardEscape($tab['id']) ?>"
                        class="doctor-tabs__tab"
                        data-doctor-tab="<?= dashboardEscape($tab['id']) ?>"
                        aria-controls="<?= dashboardEscape($tab['id']) ?>"
                        aria-selected="<?= $tab['id'] === $activePanel ? 'true' : 'false' ?>"
                        tabindex="<?= $tab['id'] === $activePanel ? '0' : '-1' ?>">
                        <i data-lucide="<?= dashboardEscape($tab['icon']) ?>" aria-hidden="true"></i>
                        <span><?= dashboardEscape($tab['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </nav>

        <?php
        $panelAttr = static fn (string $id): string => $id === $activePanel ? '' : ' hidden';
        ?>

        <section id="personal-information" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-personal-information" tabindex="-1"<?= $panelAttr('personal-information') ?>>
            <header class="doctor-section-head">
                <span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
                <div>
                    <h2 class="doctor-section-head__title">Personal information</h2>
                    <p class="doctor-section-head__desc">Basic identity and contact details.</p>
                </div>
            </header>
            <div class="doctor-info-grid">
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Full name</span>
                    <span class="doctor-info-card__value"><?= doctorProfileText($profile['full_name']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Registered email</span>
                    <span class="doctor-info-card__value"><?= doctorProfileText($account['email']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Contact number</span>
                    <span class="doctor-info-card__value"><?= doctorProfileText($profile['contact_number']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Languages spoken</span>
                    <div class="doctor-info-card__value"><?= doctorProfileList($profile['languages']) ?></div>
                </div>
            </div>
        </section>

        <section id="professional-information" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-professional-information" tabindex="-1"<?= $panelAttr('professional-information') ?>>
            <header class="doctor-section-head">
                <span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="briefcase-medical"></i></span>
                <div>
                    <h2 class="doctor-section-head__title">Professional information</h2>
                    <p class="doctor-section-head__desc">Self-reported professional details, specialisations, and qualifications.</p>
                </div>
            </header>
            <div class="doctor-info-grid">
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Doctor code</span>
                    <span class="doctor-info-card__value doctor-info-card__value--mono"><?= doctorProfileText($profile['doctor_code']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Medical registration</span>
                    <span class="doctor-info-card__value doctor-info-card__value--mono"><?= doctorProfileText($profile['registration_number']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Designation</span>
                    <span class="doctor-info-card__value"><?= doctorProfileText($profile['designation']) ?></span>
                </div>
                <div class="doctor-info-card">
                    <span class="doctor-info-card__label">Specialisations</span>
                    <div class="doctor-info-card__value"><?= doctorProfileList($specialisations) ?></div>
                </div>
                <div class="doctor-info-card doctor-info-card--wide">
                    <span class="doctor-info-card__label">Qualifications</span>
                    <div class="doctor-info-card__value">
                        <?php if ($qualifications === []): ?>
                            <p class="doctor-profile-muted">Not provided</p>
                        <?php else: ?>
                            <ul class="doctor-qualifications">
                                <?php foreach ($qualifications as $qualification): ?>
                                    <li class="doctor-qualifications__item">
                                        <span class="doctor-qualifications__icon" aria-hidden="true"><i data-lucide="graduation-cap"></i></span>
                                        <div>
                                            <strong><?= doctorProfileText($qualification['title']) ?></strong>
                                            <span><?= doctorProfileText($qualification['institution']) ?></span>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="doctor-info-card doctor-info-card--wide">
                    <span class="doctor-info-card__label">Biography</span>
                    <div class="doctor-info-card__value doctor-info-card__value--prose">
                        <?= doctorProfileText($profile['biography']) ?>
                    </div>
                </div>
            </div>
        </section>

        <section id="clinics-services" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-clinics-services" tabindex="-1"<?= $panelAttr('clinics-services') ?>>
            <header class="doctor-section-head">
                <span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="building-2"></i></span>
                <div>
                    <h2 class="doctor-section-head__title">Assigned Clinics &amp; Services</h2>
                    <p class="doctor-section-head__desc">Clinic assignments and consultation fees are managed by the administrator.</p>
                </div>
            </header>
            <?php if ($assignments !== null): ?>
                <?= $assignments ?>
            <?php else: ?>
                <div class="doctor-state doctor-state--compact">
                    <span class="doctor-state__icon" aria-hidden="true"><i data-lucide="loader-2"></i></span>
                    <p class="doctor-state__title">Loading clinic assignments…</p>
                </div>
            <?php endif; ?>
        </section>

        <section id="profile-picture-management" class="doctor-profile__panel" role="tabpanel"
                 aria-labelledby="tab-profile-picture-management" tabindex="-1"<?= $panelAttr('profile-picture-management') ?>>
            <?= renderDoctorPictureManagement($profile) ?>
        </section>

        <?php if ($hasEditor): ?>
            <?= renderDoctorProfileEditor($editor) ?>
        <?php endif; ?>

    </article>
    <script src="/assets/js/doctor-profile.js" defer></script>
    <?php
    return ob_get_clean();
}
