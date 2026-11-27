<?php

declare(strict_types=1);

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
    $cards = [
        'ready' => ['Ready to Start', 'calendar-check', 'ready'],
        'progress' => ['In Progress', 'stethoscope', 'progress'],
        'today' => ['Completed Today', 'calendar-days', 'history'],
        'total' => ['Total Completed', 'clipboard-list', 'history'],
    ];
    ?>
    <div class="av-stats">
        <?php foreach ($cards as $key => [$label, $icon, $target]): ?>
            <?= renderStatCard(['label' => $label, 'icon' => $icon, 'value' => $data['statistics'][$key],
                'href' => doctorConsultationUrl(['tab' => $target])]) ?>
        <?php endforeach; ?>
    </div>
    <nav class="av-tabs" aria-label="Consultation queues">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="<?= $e(doctorConsultationUrl(array_replace($filters, ['tab' => $key, 'date' => null]))) ?>"
                <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= $e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section class="av-card">
        <form method="get" class="av-inline" aria-label="Filter consultations" action="<?= $e(doctorConsultationUrl()) ?>">
            <input type="hidden" name="tab" value="<?= $e($tab) ?>">
            <label>Patient name or reference
                <input type="search" name="q" maxlength="100" value="<?= $e($filters['q']) ?>"
                    placeholder="Patient, appointment or consultation">
            </label>
            <label><?= $tab === 'history' ? 'Completion date' : 'Appointment date' ?>
                <input type="date" name="date" value="<?= $e($filters['date'] ?? '') ?>">
            </label>
            <label>Clinic <select name="clinic"><option value="">All clinics</option>
                <?php availabilityOptions($data['clinics'], $filters['clinic'] ?? ''); ?>
            </select></label>
            <?= availabilityButton('Apply filters') ?>
            <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $e(doctorConsultationUrl(['tab' => $tab])) ?>">Clear</a>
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
                    'scheduled' => doctorAppointmentTime($row)->format('j M Y, H:i T'),
                    'status' => ['ready' => 'Confirmed', 'progress' => 'In Progress', 'history' => 'Completed'][$tab],
                    'details' => ['label' => ['ready' => 'Start Consultation', 'progress' => 'Continue Consultation',
                        'history' => 'View Details'][$tab], 'url' => doctorConsultationUrl([
                            'appointment' => $row['id'], 'view' => $tab === 'history' ? 'published' : null,
                        ])],
                ];
            }
            echo renderTable([
                'caption' => $tabs[$tab], 'rows' => $rows,
                'emptyState' => ['title' => 'No matching consultations', 'description' => 'Try a different date, clinic or search term.'],
                'columns' => [...$columns, ['key' => 'clinic', 'label' => 'Clinic'],
                    ['key' => 'scheduled', 'label' => 'Scheduled time'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
                    ['key' => 'details', 'label' => 'Action', 'type' => 'link']],
            ]);
            ?>
        </div>
        <?php $page = (int) $data['page']; $pages = max(1, (int) ceil($data['total'] / 10)); ?>
        <?php if ($pages > 1): ?>
            <nav class="av-inline" aria-label="Consultation pages">
                <?php if ($page > 1): ?>
                    <a href="<?= $e(doctorConsultationUrl($filters + ['page' => $page - 1])) ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="<?= $e(doctorConsultationUrl($filters + ['page' => $page + 1])) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
    <?php
}

function renderDoctorConsultationStart(array $appointment, string $url, bool $showDialog): void
{
    ?>
    <link rel="stylesheet" href="/assets/css/doctor-consultations.css">
    <script defer src="/assets/js/doctor-consultations.js"></script>
    <?php if ($showDialog): ?>
        <dialog class="consultation-confirmation" aria-labelledby="start-heading" data-start-dialog></dialog>
    <?php endif; ?>
    <section class="av-card" aria-labelledby="start-heading" data-start-panel>
        <h2 id="start-heading">Start this consultation?</h2>
        <?php renderDoctorConsultationPatient($appointment); ?>
        <?php renderAppointmentFields(['Clinic' => $appointment['clinic']]); ?>
        <p>Starting opens a clinical draft and marks the appointment In Progress.</p>
        <form method="post" class="av-inline" action="<?= dashboardEscape($url) ?>">
            <?php availabilityForm('start', ['version' => $appointment['version']]); ?>
            <?= availabilityButton('Confirm start') ?>
            <a class="ui-btn ui-btn--small ui-btn--outline" data-start-cancel href="<?= dashboardEscape(doctorConsultationUrl()) ?>">Cancel</a>
        </form>
    </section>
    <?php
}

function renderDoctorConsultationPatient(array $appointment): void
{
    renderAppointmentFields([
        'Patient' => $appointment['patient'], 'Patient ID' => $appointment['patient_code'],
        'Date of birth' => $appointment['date_of_birth'], 'Gender' => $appointment['gender'],
        'Appointment' => $appointment['appointment_code'], 'Consultation type' => $appointment['consultation_type'],
        'Scheduled time' => doctorAppointmentTime($appointment)->format('j M Y, H:i T'),
    ]);
}

function renderDoctorConsultationMedicine(array $item, string $index, array $errors = []): void
{
    $e = 'dashboardEscape';
    ?>
    <fieldset class="consultation-medicine" data-medicine>
        <legend>Medicine</legend>
        <div class="av-grid">
            <?php foreach (doctorConsultationMedicine() as $key => $label): ?>
                <label><?= $e($label) ?>
                    <input name="items[<?= $e($index) ?>][<?= $e($key) ?>]"
                        maxlength="<?= $key === 'instructions' ? 1000 : 200 ?>"
                        value="<?= $e($item[$key] ?? '') ?>" <?= isset($errors[$key]) ? 'aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors[$key])): ?><small><?= $e($errors[$key]) ?></small><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <button type="button" class="ui-btn ui-btn--small ui-btn--outline" data-remove-medicine>Remove medicine</button>
    </fieldset>
    <?php
}

function renderDoctorConsultationWorkspace(array $appointment, array $consultation, array $version, array $versions,
    array $form, array $errors, array $history, bool $historyError): void
{
    $e = 'dashboardEscape';
    $original = (int) $version['version_number'] === 1;
    $url = doctorConsultationUrl(['appointment' => $appointment['id'], 'version' => $version['id']]);
    ?>
    <link rel="stylesheet" href="/assets/css/doctor-consultations.css">
    <script defer src="/assets/js/doctor-consultations.js"></script>
    <a href="<?= $e(doctorConsultationUrl(['tab' => $original ? 'progress' : 'history'])) ?>">Back to Consultation Management</a>
    <div class="consultation-workspace">
        <form class="av-card" method="post" action="<?= $e($url) ?>" data-consultation-editor
              <?= isset($form['submitted_updated_at']) ? 'data-unsaved' : '' ?>>
            <?php availabilityForm('', ['draft' => $version['id'],
                'updated_at' => $form['submitted_updated_at'] ?? $version['updated_at']]); ?>
            <div class="appointment-detail-heading">
                <h2><?= $e($consultation['consultation_code']) ?> · Version <?= (int) $version['version_number'] ?></h2>
                <?= $original ? doctorAppointmentBadge('in_progress') : renderBadge(['label' => 'Amendment draft', 'color' => 'warning']) ?>
            </div>
            <?php if (!$original): ?><p>Amendment reason · <?= $e($version['amendment_reason']) ?></p><?php endif; ?>
            <?php foreach (doctorConsultationFields() as $key => $label): ?>
                <label><?= $e($label) ?>
                    <textarea name="<?= $e($key) ?>" rows="4" maxlength="8000"
                        <?= isset($errors[$key]) ? 'aria-invalid="true"' : '' ?>><?= $e($form[$key] ?? '') ?></textarea>
                    <?php if ($key === 'clinical_notes'): ?><small>Visible only within authorised clinical access.</small><?php endif; ?>
                    <?php if (isset($errors[$key])): ?><small><?= $e($errors[$key]) ?></small><?php endif; ?>
                </label>
            <?php endforeach; ?>
            <label>Recommended follow-up date
                <input name="follow_up_date" type="date" value="<?= $e($form['follow_up_date'] ?? '') ?>"
                    <?= isset($errors['follow_up_date']) ? 'aria-invalid="true"' : '' ?>>
                <?php if (isset($errors['follow_up_date'])): ?><small><?= $e($errors['follow_up_date']) ?></small><?php endif; ?>
            </label>
            <section class="consultation-stack" aria-labelledby="prescriptions-heading">
                <h3 id="prescriptions-heading">Prescription</h3>
                <p>Medicine name, dosage and frequency are required for each listed medicine.</p>
                <?php if (isset($errors['prescriptions'])): ?><p role="alert"><?= $e($errors['prescriptions']) ?></p><?php endif; ?>
                <div class="consultation-stack" data-medicines>
                    <?php foreach ($form['prescriptions'] ?: [[]] as $i => $item): ?>
                        <?php renderDoctorConsultationMedicine($item, (string) $i, $errors['items'][$i] ?? []); ?>
                    <?php endforeach; ?>
                </div>
                <template><?php renderDoctorConsultationMedicine([], 'new'); ?></template>
                <button type="button" class="ui-btn ui-btn--small ui-btn--outline" data-add-medicine>Add medicine</button>
                <small role="status" data-medicine-status></small>
            </section>
            <p>Symptoms and diagnosis are required to publish. Published versions are permanent. Corrections require an amendment.</p>
            <label class="av-check"><input type="checkbox" name="publish" value="yes">
                Confirm publication of this version
            </label>
            <?php if (isset($errors['publish'])): ?><small><?= $e($errors['publish']) ?></small><?php endif; ?>
            <div class="av-inline">
                <button class="ui-btn ui-btn--outline" name="action" value="save" type="submit">Save Draft</button>
                <button class="ui-btn ui-btn--primary" name="action" value="complete" type="submit"
                    data-confirm="Publish this permanent consultation version?"><?= $original ? 'Complete Consultation' : 'Publish Amendment' ?></button>
                <span role="status" data-consultation-status></span>
            </div>
        </form>
        <aside class="consultation-stack">
            <section class="av-card">
                <h2>Patient and appointment</h2>
                <?php renderDoctorConsultationPatient($appointment); ?>
                <?php renderAppointmentFields(['Clinic' => $version['clinic_snapshot']['name']]); ?>
            </section>
            <?php renderDoctorConsultationVersions($appointment, $version, $versions); ?>
            <details class="av-card">
                <summary>Previous consultations</summary>
                <?php if ($historyError): ?><p>Patient history is temporarily unavailable.</p>
                <?php elseif (!$history): ?><p>No previous consultations are available.</p><?php endif; ?>
                <?php foreach ($history as $visit): ?>
                    <details class="consultation-visit">
                        <summary><?= $e($visit['consultation_code'] . ' · ' . availabilityLocal($visit['completed_at'])->format('j M Y')) ?></summary>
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
    <details class="av-card">
        <summary>Version history</summary>
        <?php foreach ($versions as $entry): ?>
            <section>
                <a href="<?= $e(doctorConsultationUrl(['appointment' => $appointment['id'], 'version' => $entry['id']])) ?>"
                    <?= $entry['id'] === $version['id'] ? 'aria-current="page"' : '' ?>>
                    Version <?= (int) $entry['version_number'] ?> · <?= (int) $entry['version_number'] === 1 ? 'Original' : 'Amendment' ?>
                </a>
                <p><?= $entry['id'] === ($current['id'] ?? null) ? 'Current published version' : ucfirst($e($entry['status'])) ?>
                    · <?= $e(availabilityLocal($entry['published_at'] ?? $entry['created_at'])->format('j M Y, H:i T')) ?></p>
                <p><?= $e($entry['doctor_snapshot']['name']) ?></p>
                <?php if ($entry['amendment_reason']): ?><p><?= $e($entry['amendment_reason']) ?></p><?php endif; ?>
            </section>
        <?php endforeach; ?>
    </details>
    <?php
}

function renderDoctorConsultationPrescription(array $items): void
{
    if (!$items) {
        echo '<p>No prescription recorded.</p>';
        return;
    }
    $columns = [];
    foreach (doctorConsultationMedicine() as $key => $label) {
        $columns[] = ['key' => $key, 'label' => $label];
    }
    echo renderTable(['caption' => 'Prescription', 'rows' => $items, 'columns' => $columns]);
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
    <details class="av-card" open>
        <summary>Recover unsaved entries</summary>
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
    <link rel="stylesheet" href="/assets/css/doctor-consultations.css">
    <a href="<?= $e(doctorConsultationUrl(['tab' => 'history'])) ?>">Back to Consultation Management</a>
    <section class="av-card">
        <div class="appointment-detail-heading">
            <h2><?= $e($consultation['consultation_code']) ?> · Version <?= (int) $version['version_number'] ?></h2>
            <?= doctorAppointmentBadge('completed') ?>
        </div>
        <?php if ($versions[0]['status'] === 'draft'): ?>
            <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $e(doctorConsultationUrl([
                'appointment' => $appointment['id'], 'version' => $versions[0]['id'],
            ])) ?>">Continue Amendment</a>
        <?php endif; ?>
        <?php renderDoctorConsultationPatient($appointment); ?>
        <?php renderAppointmentFields([
            'Doctor' => $version['doctor_snapshot']['name'] . ' (' . $version['doctor_snapshot']['code'] . ')',
            'Clinic' => $version['clinic_snapshot']['name'] . ' (' . $version['clinic_snapshot']['code'] . ')',
            'Started' => availabilityLocal($consultation['started_at'])->format('j M Y, H:i T'),
            'Completed' => availabilityLocal($consultation['completed_at'])->format('j M Y, H:i T'),
            'Version published' => availabilityLocal($version['published_at'])->format('j M Y, H:i T'),
        ]); ?>
        <?php if ($version['amendment_reason']): ?><p>Amendment reason · <?= $e($version['amendment_reason']) ?></p><?php endif; ?>
    </section>
    <section class="av-card consultation-record">
        <h2>Clinical record</h2>
        <?php renderAppointmentFields($fields + ['Recommended follow-up date' => $version['follow_up_date']]); ?>
    </section>
    <section class="av-card">
        <div class="av-toolbar">
            <h2>Prescription</h2>
            <?php if ($items): ?>
                <a class="ui-btn ui-btn--small ui-btn--outline" href="<?= $e(doctorConsultationUrl($query + ['download' => 'prescription'])) ?>">
                    Download Prescription PDF
                </a>
            <?php endif; ?>
        </div>
        <?php renderDoctorConsultationPrescription($items); ?>
    </section>
    <?php renderDoctorConsultationVersions($appointment, $version, $versions); ?>
    <?php if ($version['id'] === $versions[0]['id'] && $appointment['status'] === 'completed'): ?>
        <details class="av-card" <?= isset($errors['reason']) || availabilityField('reason') !== '' ? 'open' : '' ?>>
            <summary>Amend Consultation</summary>
            <p>The published record stays available while you prepare a new version.</p>
            <form class="av-inline" method="post" action="<?= $e(doctorConsultationUrl($query)) ?>"
                data-confirm="Create an amendment draft for this consultation?">
                <?php availabilityForm('amend', ['version' => $version['version_number']]); ?>
                <label>Amendment reason <input name="reason" maxlength="500" required
                    value="<?= $e(availabilityField('reason')) ?>" <?= isset($errors['reason']) ? 'aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors['reason'])): ?><small><?= $e($errors['reason']) ?></small><?php endif; ?>
                </label>
                <?= availabilityButton('Create Amendment Draft', 'outline') ?>
            </form>
        </details>
    <?php endif; ?>
    <?php
}
