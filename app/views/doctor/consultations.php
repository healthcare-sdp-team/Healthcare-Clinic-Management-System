<?php

declare(strict_types=1);

function doctorConsultationIcon(string $icon): string
{
    return '<i data-lucide="' . dashboardEscape($icon) . '" aria-hidden="true"></i>';
}

function doctorConsultationLink(string $label, string $url, string $icon, string $variant = 'outline',
    bool $current = false, bool $cancel = false): string
{
    return '<a class="ui-btn ui-btn--' . dashboardEscape($variant) . ' consultation-button" href="'
        . dashboardEscape($url) . '"' . ($current ? ' aria-current="page"' : '') . ($cancel ? ' data-alert-back' : '')
        . '>' . doctorConsultationIcon($icon) . '<span>' . dashboardEscape($label) . '</span></a>';
}

function renderDoctorConsultationBack(string $tab = ''): void
{
    echo '<div class="consultation-actions">'
        . doctorConsultationLink('Back to Consultation Management', doctorConsultationUrl(['tab' => $tab]), 'arrow-left')
        . '</div>';
}

function renderDoctorConsultationManagement(): void
{
    $e = 'dashboardEscape';
    $tabs = ['ready' => 'Ready to Start', 'progress' => 'In Progress', 'history' => 'History'];
    $tab = availabilityQuery('tab');
    $tab = isset($tabs[$tab]) ? $tab : 'ready';
    preg_match('/\A.{0,100}/us', trim(availabilityQuery('q')), $search);
    $filters = [
        'tab' => $tab, 'q' => $search[0] ?? '', 'clinic' => availabilityUuid(availabilityQuery('clinic')),
        'date' => calendarDate(availabilityQuery('date'), true),
    ];
    $data = availabilityRpc('list_doctor_consultations', [
        'queue' => $tab, 'search_text' => $filters['q'], 'clinic_filter' => $filters['clinic'],
        'date_filter' => $filters['date'], 'page_number' => min(2147483647, max(1, (int) availabilityQuery('page'))),
    ]);
    $hasFilters = $filters['q'] !== '' || $filters['clinic'] !== null || $filters['date'] !== null;
    $emptyState = $hasFilters
        ? ['title' => 'No matching consultations', 'description' => 'Try a different date, clinic or search term.']
        : [
            'ready' => ['title' => 'No consultations ready to start', 'description' => 'Eligible appointments will appear here.'],
            'progress' => ['title' => 'No consultations in progress', 'description' => 'Consultation drafts will appear here.'],
            'history' => ['title' => 'No completed consultations', 'description' => 'Published consultations will appear here.'],
        ][$tab];
    $cards = [
        'ready' => ['Ready to Start', 'calendar-check', 'ready'],
        'progress' => ['In Progress', 'stethoscope', 'progress'],
        'today' => ['Completed Today', 'calendar-days', 'history'],
        'total' => ['Total Completed', 'clipboard-list', 'history'],
    ];
    ?>
    <div class="consultation-stats">
        <?php foreach ($cards as $key => [$label, $icon, $target]): ?>
            <?= renderStatCard(['label' => $label, 'icon' => $icon, 'value' => $data['statistics'][$key],
                'color' => ['ready' => 'blue', 'progress' => 'cyan', 'today' => 'green', 'total' => 'purple'][$key],
                'href' => doctorConsultationUrl(['tab' => $target])]) ?>
        <?php endforeach; ?>
    </div>
    <nav class="av-tabs consultation-tabs" aria-label="Consultation queues">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= $e(doctorConsultationUrl(array_replace($filters, ['tab' => $key, 'date' => null]))) ?>"
                <?= $tab === $key ? 'aria-current="page"' : '' ?>>
                <?= doctorConsultationIcon(['ready' => 'calendar-check', 'progress' => 'stethoscope', 'history' => 'history'][$key]) ?>
                <?= $e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <section class="av-card consultation-queue">
        <form method="get" class="consultation-filters" aria-label="Filter consultations" action="<?= $e(doctorConsultationUrl()) ?>">
            <input type="hidden" name="tab" value="<?= $e($tab) ?>">
            <label>Patient name or reference
                <input type="search" name="q" maxlength="100" value="<?= $e($filters['q']) ?>"
                    placeholder="Name or reference">
            </label>
            <label><?= $tab === 'history' ? 'Completion date' : 'Appointment date' ?>
                <input type="date" name="date" value="<?= $e($filters['date'] ?? '') ?>">
            </label>
            <label>Clinic <select name="clinic"><option value="">All clinics</option>
                <?php availabilityOptions($data['clinics'], $filters['clinic'] ?? ''); ?>
            </select></label>
            <div class="consultation-actions">
                <?= renderButton(['text' => 'Apply Filters', 'variant' => 'primary', 'type' => 'submit',
                    'lucideIcon' => 'list-filter', 'className' => 'consultation-button']) ?>
                <?= doctorConsultationLink('Clear', doctorConsultationUrl(['tab' => $tab]), 'rotate-ccw') ?>
            </div>
        </form>
        <div>
            <?php
            $columns = [
                ['key' => 'patient', 'label' => 'Patient'], ['key' => 'patient_code', 'label' => 'Patient ID'],
                ['key' => 'appointment_code', 'label' => 'Appointment'],
            ];
            if ($tab !== 'ready') {
                $columns[] = ['key' => 'consultation_code', 'label' => 'Consultation'];
            }
            $rows = [];
            foreach ($data['rows'] as $row) {
                $rows[] = $row + [
                    'scheduled' => doctorAppointmentTime($row),
                    'status' => ['ready' => 'Confirmed', 'progress' => 'In Progress', 'history' => 'Completed'][$tab],
                    'details' => ['label' => ['ready' => 'Start Consultation', 'progress' => 'Continue Consultation',
                        'history' => 'View Consultation'][$tab], 'url' => doctorConsultationUrl([
                            'appointment' => $row['id'], 'view' => $tab === 'history' ? 'published' : null,
                        ])],
                ];
            }
            echo renderTable([
                'caption' => $tabs[$tab], 'rows' => $rows, 'footer' => false, 'hover' => true,
                'emptyState' => $emptyState,
                'columns' => [...$columns, ['key' => 'clinic', 'label' => 'Clinic'],
                    ['key' => 'scheduled', 'label' => 'Scheduled',
                        'render' => static fn(DateTimeImmutable $time): string => '<time class="consultation-scheduled" datetime="'
                            . $e($time->format(DATE_ATOM)) . '"><strong>' . $e($time->format('j M Y'))
                            . '</strong><small>' . $e($time->format('H:i T')) . '</small></time>'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
                    ['key' => 'details', 'label' => 'Action', 'type' => 'custom',
                        'render' => static fn(array $action): string => doctorConsultationLink($action['label'], $action['url'],
                            ['ready' => 'play', 'progress' => 'arrow-right', 'history' => 'eye'][$tab],
                            $tab === 'history' ? 'outline' : 'primary')]],
            ]);
            ?>
        </div>
        <?php
        $page = (int) $data['page'];
        $total = (int) $data['total'];
        $pages = max(1, (int) ceil($total / 10));
        ?>
        <?php if ($total > 0): ?>
            <footer class="consultation-pagination">
                <span><?= $total ?> <?= $total === 1 ? 'record' : 'records' ?></span>
                <?php if ($pages > 1): ?>
                    <nav class="consultation-actions" aria-label="Consultation pages">
                        <?php if ($page > 1): ?>
                            <?= doctorConsultationLink('Previous', doctorConsultationUrl($filters + ['page' => $page - 1]), 'chevron-left') ?>
                        <?php endif; ?>
                        <span>Page <?= $page ?> of <?= $pages ?></span>
                        <?php if ($page < $pages): ?>
                            <?= doctorConsultationLink('Next', doctorConsultationUrl($filters + ['page' => $page + 1]), 'chevron-right') ?>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </footer>
        <?php endif; ?>
    </section>
    <?php
}

function renderDoctorConsultationStart(array $appointment, string $url, bool $showDialog): void
{
    ?>
    <section class="av-card" aria-labelledby="start-heading" <?= $showDialog ? 'data-alert-panel' : '' ?>>
        <h2 id="start-heading" class="consultation-heading"><?= doctorConsultationIcon('stethoscope') ?> Start this consultation?</h2>
        <div data-alert-description hidden>
            <?= dashboardEscape($appointment['patient'] . ' | ' . $appointment['appointment_code'] . ' | '
                . doctorAppointmentTime($appointment)->format('j M Y, H:i T')) ?>
        </div>
        <?php renderDoctorConsultationPatient($appointment, $appointment['clinic']); ?>
        <p data-alert-description>Starting opens a clinical draft and marks the appointment In Progress.</p>
        <form method="post" class="consultation-actions" action="<?= dashboardEscape($url) ?>"
              data-confirm="Start this consultation?" data-confirm-label="Start consultation" data-alert-loading="Starting consultation…">
            <?php availabilityForm('start', ['version' => $appointment['version']]); ?>
            <?= doctorConsultationLink('Cancel', doctorConsultationUrl(), 'x', cancel: true) ?>
            <?= renderButton(['text' => 'Start consultation', 'variant' => 'primary', 'type' => 'submit',
                'lucideIcon' => 'play', 'className' => 'consultation-button']) ?>
        </form>
    </section>
    <?php
}

function renderDoctorConsultationPatient(array $appointment, ?string $clinic = null): void
{
    renderAppointmentFields([
        'Patient' => $appointment['patient'], 'Patient ID' => $appointment['patient_code'],
        'Date of birth' => $appointment['date_of_birth'], 'Gender' => $appointment['gender'],
        'Appointment' => $appointment['appointment_code'], 'Consultation type' => $appointment['consultation_type'],
        'Scheduled time' => doctorAppointmentTime($appointment)->format('j M Y, H:i T'),
    ] + ($clinic === null ? [] : ['Clinic' => $clinic]));
}

function renderDoctorConsultationMedicine(array $item, string $index, array $errors = []): void
{
    $e = 'dashboardEscape';
    ?>
    <fieldset class="consultation-medicine" data-medicine>
        <legend>Medicine</legend>
        <div class="consultation-medicine-fields">
            <?php foreach (doctorConsultationMedicine() as $key => $label): ?>
                <label class="consultation-field consultation-medicine-<?= $e($key) ?>"><span><?= $e($label) ?>
                    <small><?= in_array($key, ['medicine_name', 'dosage', 'frequency'], true) ? 'Required' : 'Optional' ?></small></span>
                    <input name="items[<?= $e($index) ?>][<?= $e($key) ?>]"
                        maxlength="<?= $key === 'instructions' ? 1000 : 200 ?>"
                        value="<?= $e($item[$key] ?? '') ?>" <?= isset($errors[$key]) ? 'aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors[$key])): ?><small><?= $e($errors[$key]) ?></small><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <button type="button" class="ui-btn ui-btn--outline consultation-button consultation-remove" data-remove-medicine><?= doctorConsultationIcon('trash-2') ?> Remove Medicine</button>
    </fieldset>
    <?php
}

function renderDoctorConsultationField(string $key, array $form, array $errors): void
{
    $e = 'dashboardEscape';
    $required = in_array($key, ['symptoms', 'diagnosis'], true);
    ?>
    <label class="consultation-field">
        <span><?= $e(doctorConsultationFields()[$key]) ?> <small><?= $required ? 'Required to publish' : 'Optional' ?></small></span>
        <textarea name="<?= $e($key) ?>" rows="3" maxlength="8000"
            <?= isset($errors[$key]) ? 'aria-invalid="true"' : '' ?>><?= $e($form[$key] ?? '') ?></textarea>
        <?php if (isset($errors[$key])): ?><small class="consultation-field-error"><?= $e($errors[$key]) ?></small><?php endif; ?>
    </label>
    <?php
}

function renderDoctorConsultationHeader(array $consultation, array $version, bool $published): void
{
    $original = (int) $version['version_number'] === 1;
    ?>
    <section class="av-card consultation-header">
        <div class="consultation-heading">
            <?= doctorConsultationIcon($published ? 'clipboard-check' : 'stethoscope') ?>
            <div>
                <p>Consultation reference</p>
                <h2><?= dashboardEscape($consultation['consultation_code']) ?></h2>
            </div>
        </div>
        <div class="consultation-actions">
            <?= renderBadge(['label' => 'Version ' . (int) $version['version_number'], 'color' => 'neutral']) ?>
            <?php if ($published): ?>
                <?= doctorAppointmentBadge('completed') ?>
                <?php if (!$original): ?><?= renderBadge(['label' => 'Amended', 'color' => 'info']) ?><?php endif; ?>
            <?php elseif ($original): ?>
                <?= doctorAppointmentBadge('in_progress') ?>
            <?php else: ?>
                <?= renderBadge(['label' => 'Amendment draft', 'color' => 'warning']) ?>
            <?php endif; ?>
        </div>
        <?php if (!$original): ?>
            <p class="consultation-amendment-reason"><strong>Amendment reason</strong> <?= dashboardEscape($version['amendment_reason'] ?? '') ?></p>
        <?php endif; ?>
    </section>
    <?php
}

function renderDoctorConsultationWorkspace(array $appointment, array $consultation, array $version, array $versions,
    array $form, array $errors, array $history, bool $historyError): void
{
    $e = 'dashboardEscape';
    $original = (int) $version['version_number'] === 1;
    $url = doctorConsultationUrl(['appointment' => $appointment['id'], 'version' => $version['id']]);
    ?>
    <?php renderDoctorConsultationBack($original ? 'progress' : 'history'); ?>
    <?php renderDoctorConsultationHeader($consultation, $version, false); ?>
    <div class="consultation-workspace">
        <form class="consultation-stack" method="post" action="<?= $e($url) ?>" data-consultation-editor
              <?= isset($form['submitted_updated_at']) ? 'data-unsaved' : '' ?>>
            <?php availabilityForm('', ['draft' => $version['id'],
                'updated_at' => $form['submitted_updated_at'] ?? $version['updated_at']]); ?>
            <section class="av-card">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('clipboard-list') ?> Clinical Assessment</h2>
                <p class="consultation-muted">Enter symptoms and a diagnosis before publishing. You can save an incomplete draft.</p>
                <?php renderDoctorConsultationField('symptoms', $form, $errors); ?>
                <?php renderDoctorConsultationField('diagnosis', $form, $errors); ?>
                <div class="consultation-private">
                    <p><?= doctorConsultationIcon('lock-keyhole') ?> Private to authorised clinical staff</p>
                    <?php renderDoctorConsultationField('clinical_notes', $form, $errors); ?>
                </div>
            </section>
            <section class="av-card">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('file-text') ?> Patient-facing Summary</h2>
                <?php renderDoctorConsultationField('patient_summary', $form, $errors); ?>
            </section>
            <section class="av-card" aria-labelledby="prescriptions-heading">
                <div class="consultation-header-row">
                    <h2 id="prescriptions-heading" class="consultation-heading"><?= doctorConsultationIcon('pill') ?> Prescription</h2>
                    <button type="button" class="ui-btn ui-btn--outline consultation-button" data-add-medicine><?= doctorConsultationIcon('plus') ?> Add Medicine</button>
                </div>
                <p class="consultation-muted">Medicine name, dosage and frequency are required for each listed medicine. Leave the fields blank for a visit without a prescription.</p>
                <?php if (isset($errors['prescriptions'])): ?><p class="consultation-field-error" role="alert"><?= $e($errors['prescriptions']) ?></p><?php endif; ?>
                <div class="consultation-stack" data-medicines>
                    <?php foreach ($form['prescriptions'] ?: [[]] as $i => $item): ?>
                        <?php renderDoctorConsultationMedicine($item, (string) $i, $errors['items'][$i] ?? []); ?>
                    <?php endforeach; ?>
                </div>
                <p class="consultation-empty consultation-medicine-empty">No medicines added.</p>
                <template><?php renderDoctorConsultationMedicine([], 'new'); ?></template>
                <small role="status" data-medicine-status></small>
            </section>
            <section class="av-card">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('calendar-clock') ?> Advice and Follow-up</h2>
                <?php renderDoctorConsultationField('medical_advice', $form, $errors); ?>
                <label class="consultation-field consultation-follow-up">
                    <span>Recommended follow-up date <small>Optional</small></span>
                    <input name="follow_up_date" type="date" value="<?= $e($form['follow_up_date'] ?? '') ?>"
                        <?= isset($errors['follow_up_date']) ? 'aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors['follow_up_date'])): ?><small class="consultation-field-error"><?= $e($errors['follow_up_date']) ?></small><?php endif; ?>
                </label>
            </section>
            <footer class="av-card consultation-form-footer">
                <p class="consultation-muted">Published versions are permanent. Corrections require an amendment.</p>
                <label class="av-check"><input type="checkbox" name="publish" value="yes"
                    <?= isset($errors['publish']) ? 'aria-invalid="true"' : '' ?>>
                    Confirm publication of this version
                </label>
                <?php if (isset($errors['publish'])): ?><small class="consultation-field-error"><?= $e($errors['publish']) ?></small><?php endif; ?>
                <div class="consultation-actions">
                    <?= renderButton(['text' => $original ? 'Save Draft' : 'Save Amendment Draft', 'variant' => 'outline',
                        'type' => 'submit', 'name' => 'action', 'value' => 'save', 'lucideIcon' => 'save', 'className' => 'consultation-button']) ?>
                    <button class="ui-btn ui-btn--primary consultation-button" name="action" value="complete" type="submit"
                        data-confirm="Publish this permanent consultation version?"
                        data-confirm-label="<?= $original ? 'Complete consultation' : 'Publish amendment' ?>"><?= doctorConsultationIcon('circle-check') ?>
                        <?= $original ? 'Complete Consultation' : 'Publish Amendment' ?>
                    </button>
                    <span role="status" data-consultation-status></span>
                </div>
            </footer>
        </form>
        <aside class="consultation-stack" aria-label="Patient context">
            <section class="av-card consultation-context">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('user-round') ?> Patient and appointment</h2>
                <?php renderDoctorConsultationPatient($appointment, $version['clinic_snapshot']['name']); ?>
            </section>
            <?php renderDoctorConsultationVersions($appointment, $version, $versions); ?>
            <details class="av-card consultation-disclosure">
                <summary class="ui-btn ui-btn--outline consultation-button"><?= doctorConsultationIcon('history') ?> Previous consultations <?= doctorConsultationIcon('chevron-down') ?></summary>
                <?php if ($historyError): ?><p class="consultation-empty">Patient history is temporarily unavailable.</p>
                <?php elseif (!$history): ?><p class="consultation-empty">No previous consultations are available.</p><?php endif; ?>
                <?php foreach ($history as $visit): ?>
                    <details class="consultation-visit">
                        <summary class="ui-btn ui-btn--outline consultation-button"><?= doctorConsultationIcon('clipboard-list') ?> <?= $e($visit['consultation_code'] . ' · ' . doctorLocalTime($visit['completed_at'])->format('j M Y')) ?></summary>
                        <?php renderAppointmentFields(array_filter([
                            'Doctor' => $visit['doctor'], 'Clinic' => $visit['clinic'],
                            'Symptoms' => $visit['symptoms'], 'Diagnosis' => $visit['diagnosis'],
                            'Patient summary' => $visit['patient_summary'], 'Medical advice' => $visit['medical_advice'],
                            'Follow-up date' => $visit['follow_up_date'],
                        ], static fn($value): bool => $value !== null && $value !== ''));
                        renderDoctorConsultationPrescription($visit['prescriptions']); ?>
                    </details>
                <?php endforeach; ?>
            </details>
        </aside>
    </div>
    <?php
}

function renderDoctorConsultationVersions(array $appointment, array $version, array $versions): void
{
    if (count($versions) < 2) {
        return;
    }
    $e = 'dashboardEscape';
    $current = current(array_filter($versions, static fn(array $entry): bool => $entry['status'] === 'published'));
    ?>
    <details class="av-card consultation-disclosure">
        <summary class="ui-btn ui-btn--outline consultation-button"><?= doctorConsultationIcon('history') ?> View Version History <?= doctorConsultationIcon('chevron-down') ?></summary>
        <ol class="consultation-versions">
            <?php foreach ($versions as $entry): ?>
                <?php $isCurrent = $entry['id'] === ($current['id'] ?? null); ?>
                <li class="consultation-version<?= $isCurrent ? ' consultation-version-current' : '' ?>">
                    <?= doctorConsultationLink('Version ' . (int) $entry['version_number'] . ' / '
                        . ((int) $entry['version_number'] === 1 ? 'Original' : 'Amendment'),
                        doctorConsultationUrl(['appointment' => $appointment['id'], 'version' => $entry['id']]),
                        'file-text', current: $entry['id'] === $version['id']) ?>
                    <?= renderBadge(['label' => $isCurrent ? 'Current published version' : ucfirst($entry['status']),
                        'color' => $isCurrent ? 'success' : ($entry['status'] === 'draft' ? 'warning' : 'neutral')]) ?>
                    <p class="consultation-muted"><?= $e(doctorLocalTime($entry['published_at'] ?? $entry['created_at'])->format('j M Y, H:i T')) ?>
                        &middot; <?= $e($entry['doctor_snapshot']['name']) ?></p>
                    <?php if ($entry['amendment_reason']): ?><p><?= $e($entry['amendment_reason']) ?></p><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </details>
    <?php
}

function renderDoctorConsultationPrescription(array $items): void
{
    if (!$items) {
        echo '<p class="consultation-empty">' . doctorConsultationIcon('pill') . ' No prescription recorded.</p>';
        return;
    }
    $columns = [];
    foreach (doctorConsultationMedicine() as $key => $label) {
        $columns[] = ['key' => $key, 'label' => $label];
    }
    echo renderTable(['caption' => 'Prescription', 'rows' => $items, 'columns' => $columns, 'footer' => false, 'fallback' => 'Not recorded']);
}

function renderDoctorConsultationRecovery(array $payload): void
{
    $copy = [];
    foreach (doctorConsultationFields() as $key => $label) {
        $copy[] = $label . "\n" . $payload[$key];
    }
    $copy[] = "Recommended follow-up date\n" . $payload['follow_up_date'];
    foreach ($payload['prescriptions'] as $item) {
        $medicine = [];
        foreach (doctorConsultationMedicine() as $key => $label) {
            $medicine[] = $label . ' · ' . $item[$key];
        }
        $copy[] = implode("\n", $medicine);
    }
    ?>
    <details class="av-card consultation-disclosure consultation-recovery" open>
        <summary class="ui-btn ui-btn--outline consultation-button"><?= doctorConsultationIcon('triangle-alert') ?> Recover unsaved entries <?= doctorConsultationIcon('chevron-down') ?></summary>
        <label>Copy your changes before leaving
            <textarea rows="8" readonly><?= dashboardEscape(implode("\n\n", $copy)) ?></textarea>
        </label>
    </details>
    <?php
}

function renderDoctorConsultationDetails(array $appointment, array $consultation, array $version,
    array $versions, array $items, array $errors): void
{
    $e = 'dashboardEscape';
    $query = ['appointment' => $appointment['id'], 'version' => $version['id']];
    $fields = [];
    foreach (doctorConsultationFields() as $key => $label) {
        $fields[$label] = $version[$key];
    }
    ?>
    <?php renderDoctorConsultationBack('history'); ?>
    <?php renderDoctorConsultationHeader($consultation, $version, true); ?>
    <div class="consultation-workspace">
        <div class="consultation-stack">
            <section class="av-card consultation-record">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('clipboard-list') ?> Clinical record</h2>
                <dl class="consultation-record-fields">
                    <?php foreach ($fields + ['Recommended follow-up date' => $version['follow_up_date']] as $label => $value): ?>
                        <div>
                            <dt><?= $e($label) ?></dt>
                            <dd <?= $value === null || trim($value) === '' ? 'class="consultation-muted"' : '' ?>><?= $e($value === null || trim($value) === '' ? 'Not recorded' : $value) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
            <section class="av-card">
                <div class="consultation-header-row">
                    <h2 class="consultation-heading"><?= doctorConsultationIcon('pill') ?> Prescription</h2>
                    <?php if ($items): ?>
                        <?= doctorConsultationLink('Download Prescription PDF',
                            doctorConsultationUrl($query + ['download' => 'prescription']), 'download') ?>
                    <?php endif; ?>
                </div>
                <?php renderDoctorConsultationPrescription($items); ?>
            </section>
            <?php if ($version['id'] === $versions[0]['id'] && $appointment['status'] === 'completed'): ?>
                <details class="av-card consultation-disclosure" <?= isset($errors['reason']) || availabilityField('reason') !== '' ? 'open' : '' ?>>
                    <summary class="ui-btn ui-btn--outline consultation-button"><?= doctorConsultationIcon('file-pen-line') ?> Amend Consultation <?= doctorConsultationIcon('chevron-down') ?></summary>
                    <p class="consultation-muted">The published record stays available while you prepare a new version.</p>
                    <form class="consultation-stack" method="post" action="<?= $e(doctorConsultationUrl($query)) ?>"
                        data-confirm="Create an amendment draft for this consultation?" data-confirm-label="Create amendment">
                        <?php availabilityForm('amend', ['version' => $version['version_number']]); ?>
                        <label class="consultation-field"><span>Amendment reason <small>Required</small></span>
                            <input name="reason" maxlength="500" required value="<?= $e(availabilityField('reason')) ?>"
                                <?= isset($errors['reason']) ? 'aria-invalid="true"' : '' ?>>
                            <?php if (isset($errors['reason'])): ?><small class="consultation-field-error"><?= $e($errors['reason']) ?></small><?php endif; ?>
                        </label>
                        <div class="consultation-actions">
                            <?= renderButton(['text' => 'Create Amendment Draft', 'variant' => 'outline', 'type' => 'submit',
                                'lucideIcon' => 'file-plus', 'className' => 'consultation-button']) ?>
                        </div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
        <aside class="consultation-stack" aria-label="Consultation context">
            <section class="av-card consultation-context">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('user-round') ?> Patient and appointment</h2>
                <?php renderDoctorConsultationPatient($appointment); ?>
            </section>
            <section class="av-card consultation-context">
                <h2 class="consultation-heading"><?= doctorConsultationIcon('calendar-check') ?> Visit and publication</h2>
                <?php renderAppointmentFields([
                    'Doctor' => $version['doctor_snapshot']['name'] . ' (' . $version['doctor_snapshot']['code'] . ')',
                    'Clinic' => $version['clinic_snapshot']['name'] . ' (' . $version['clinic_snapshot']['code'] . ')',
                    'Started' => doctorLocalTime($consultation['started_at'])->format('j M Y, H:i T'),
                    'Completed' => doctorLocalTime($consultation['completed_at'])->format('j M Y, H:i T'),
                    'Version published' => doctorLocalTime($version['published_at'])->format('j M Y, H:i T'),
                ]); ?>
                <?php if ($versions[0]['status'] === 'draft'): ?>
                    <?= doctorConsultationLink('Continue Amendment', doctorConsultationUrl([
                        'appointment' => $appointment['id'], 'version' => $versions[0]['id'],
                    ]), 'arrow-right', 'primary') ?>
                <?php endif; ?>
            </section>
            <?php renderDoctorConsultationVersions($appointment, $version, $versions); ?>
        </aside>
    </div>
    <?php
}
