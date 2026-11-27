<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('doctor');
header('Cache-Control: private, no-store');
require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/views/doctor/appointments.php';

$path = '/doctor/consultations.php';
$id = availabilityUuid(availabilityQuery('appointment'));
$url = $path . ($id ? '?appointment=' . $id : '');
$fields = ['symptoms' => 'Symptoms', 'diagnosis' => 'Diagnosis', 'clinical_notes' => 'Private clinical notes',
    'patient_summary' => 'Patient summary', 'medical_advice' => 'Medical advice'];
$medicine = ['medicine_name' => 'Medicine', 'dosage' => 'Dosage', 'frequency' => 'Frequency',
    'duration' => 'Duration', 'instructions' => 'Instructions'];

$error = availabilityWrite($path, static function (string $action) use ($id, $fields, $medicine): string {
    if ($id === null) {
        throw new SupabaseException('Appointment unavailable.');
    }
    if ($action === 'start') {
        availabilityRpc('start_doctor_consultation', ['appointment' => $id, 'expected_version' => (int) availabilityField('version')]);
        return 'Consultation started.';
    }
    if ($action === 'amend') {
        availabilityRpc('amend_doctor_consultation', ['consultation' => availabilityUuid(availabilityField('consultation')),
            'expected_version' => (int) availabilityField('version'), 'reason' => availabilityField('reason')]);
        return 'Amendment draft created.';
    }
    if (!in_array($action, ['save', 'complete'], true)) {
        throw new SupabaseException('Invalid consultation action.');
    }
    $items = [];
    foreach ((array) ($_POST['items'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $item = [];
        foreach ($medicine as $key => $label) {
            $item[$key] = is_string($row[$key] ?? null) ? trim($row[$key]) : '';
        }
        if (count(array_filter($item, static fn(string $value): bool => $value !== '')) > 0) {
            $items[] = $item;
        }
    }
    $args = ['version_id' => availabilityUuid(availabilityField('draft')),
        'expected_updated_at' => availabilityField('updated_at'),
        'follow_up_date' => availabilityField('follow_up_date') ?: null, 'prescriptions' => $items];
    foreach ($fields as $key => $label) {
        $args[$key] = availabilityField($key);
    }
    if ($action === 'complete' && (availabilityField('publish') !== 'yes'
        || !preg_match('/\S/u', $args['symptoms']) || !preg_match('/\S/u', $args['diagnosis']))) {
        throw new SupabaseException('Publication requirements missing.', apiCode: '22023',
            apiMessage: 'Select the publication confirmation and enter symptoms and diagnosis.');
    }
    availabilityRpc($action === 'complete' ? 'complete_doctor_consultation' : 'save_doctor_consultation_draft', $args);
    return $action === 'complete' ? 'Consultation version published.' : 'Consultation draft saved.';
});

$e = 'dashboardEscape';
ob_start();
try {
    if (!$id) {
        $list = availabilityRows('consultations', ['select' => 'appointment_id,consultation_code,status', 'order' => 'started_at.desc,id']);
        foreach ($list as &$item) {
            $item['details'] = ['label' => 'Open consultation', 'url' => $path . '?appointment=' . $item['appointment_id']];
        }
        unset($item);
        echo renderTable(['caption' => 'Your consultations', 'rows' => $list, 'columns' => [
            ['key' => 'consultation_code', 'label' => 'Consultation'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
            ['key' => 'details', 'label' => 'Details', 'type' => 'link'],
        ]]);
    } else {
        $appointment = availabilityRpc('get_doctor_appointment_details', ['appointment' => $id]);
        $consultation = $appointment ? (availabilityRows('consultations', [
            'appointment_id' => 'eq.' . $id, 'select' => 'id,consultation_code,status',
        ])[0] ?? null) : null;
        if (!$consultation) {
            http_response_code(404);
            echo '<p>Consultation unavailable.</p>';
        } else {
            $versions = availabilityRows('consultation_versions', ['consultation_id' => 'eq.' . $consultation['id'],
                'order' => 'version_number.desc,id']);
            $latest = $versions[0];
            $requested = availabilityUuid(availabilityQuery('version'));
            $version = array_column($versions, null, 'id')[$requested] ?? $latest;
            $items = availabilityRows('prescription_items', ['consultation_version_id' => 'eq.' . $version['id'],
                'order' => 'display_order,id']);
            $formItems = $error && is_array($_POST['items'] ?? null) ? array_filter($_POST['items'], 'is_array') : $items;
            $history = availabilityRpc('list_doctor_care_history', ['appointment' => $id]);
            ?>
            <a href="/doctor/appointments.php?appointment=<?= $e($id) ?>">Back to appointment</a>
            <section class="av-card">
                <h2><?= $e($consultation['consultation_code']) ?></h2>
                <?php renderAppointmentFields(['Patient' => $appointment['patient'], 'Patient ID' => $appointment['patient_code'],
                    'Date of birth' => $appointment['date_of_birth'], 'Appointment' => $appointment['appointment_code'],
                    'Clinic' => $appointment['clinic'], 'Consultation type' => $appointment['consultation_type'],
                    'Scheduled time' => doctorAppointmentTime($appointment)->format('j M Y, H:i T')]); ?>
                <nav aria-label="Consultation versions" class="av-inline">
                    <?php foreach ($versions as $entry): ?>
                        <a href="<?= $e($url . '&version=' . $entry['id']) ?>" <?= $entry['id'] === $version['id'] ? 'aria-current="page"' : '' ?>>
                            Version <?= (int) $entry['version_number'] ?> <?= $e($entry['status']) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </section>
            <section class="av-card">
            <?php if ($version['status'] === 'draft'): ?>
                <h2>Consultation draft</h2>
                <form method="post" action="<?= $e($url) ?>" class="av-card">
                    <?php availabilityForm('', ['draft' => $version['id'], 'updated_at' => $version['updated_at']]); ?>
                    <?php foreach ($fields as $key => $label): ?>
                        <label><?= $label ?> <textarea name="<?= $key ?>" rows="3"><?= $e($error ? availabilityField($key, $version[$key] ?? '') : ($version[$key] ?? '')) ?></textarea></label>
                    <?php endforeach; ?>
                    <label>Follow-up date <input type="date" name="follow_up_date"
                        value="<?= $e($error ? availabilityField('follow_up_date', $version['follow_up_date'] ?? '') : ($version['follow_up_date'] ?? '')) ?>"></label>
                    <h3>Prescriptions</h3>
                    <p>Medicine, dosage and frequency are required for each item. Leave an item blank to omit it.</p>
                    <?php foreach ([...array_values($formItems), []] as $i => $item): ?>
                        <fieldset class="av-inline">
                            <legend>Prescription <?= $i + 1 ?></legend>
                            <?php foreach ($medicine as $key => $label): ?>
                                <label><?= $label ?> <input name="items[<?= $i ?>][<?= $key ?>]"
                                    value="<?= $e(is_string($item[$key] ?? null) ? $item[$key] : '') ?>"></label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                    <p>Symptoms and diagnosis are required to complete a consultation.</p>
                    <label class="av-check"><input type="checkbox" name="publish" value="yes"> Confirm publication of this version</label>
                    <div class="av-inline">
                        <button class="ui-btn ui-btn--outline" name="action" value="save" type="submit">Save draft</button>
                        <button class="ui-btn ui-btn--primary" name="action" value="complete" type="submit">
                            <?= $version['version_number'] === 1 ? 'Complete consultation' : 'Publish amendment' ?>
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <h2>Published consultation</h2>
                <?php renderAppointmentFields(array_combine(array_values($fields), array_map(
                    static fn(string $key) => $version[$key], array_keys($fields))) +
                    ['Follow-up date' => $version['follow_up_date'], 'Amendment reason' => $version['amendment_reason']]);
                foreach ($items as $item) {
                    renderAppointmentFields(array_combine(array_values($medicine), array_map(static fn(string $key) => $item[$key], array_keys($medicine))));
                }
                if ($version['id'] === $latest['id']): ?>
                    <form method="post" action="<?= $e($url) ?>" class="av-inline">
                        <?php availabilityForm('amend', ['consultation' => $consultation['id'], 'version' => $version['version_number']]); ?>
                        <label>Amendment reason <input name="reason" maxlength="500" required></label>
                        <?= availabilityButton('Create amendment draft', 'outline') ?>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
            </section>
            <section class="av-card"><h2>Previous consultations</h2>
                <?php foreach ($history as $visit): if ($visit['consultation_code'] === $consultation['consultation_code']) continue; ?>
                    <details><summary><?= $e($visit['consultation_code']) ?></summary>
                        <?php renderAppointmentFields(['Summary' => $visit['patient_summary'], 'Medical advice' => $visit['medical_advice']]);
                        foreach ($visit['prescriptions'] as $item) {
                            renderAppointmentFields(array_combine(array_values($medicine), array_map(static fn(string $key) => $item[$key], array_keys($medicine))));
                        } ?>
                    </details>
                <?php endforeach; ?>
            </section>
            <?php
        }
    }
} catch (SupabaseException) {
    ob_clean();
    $error = 'Consultation information is currently unavailable.';
}
availabilityShell('doctor', 'consultations', 'Consultations', 'Manage consultation drafts and published records.', ob_get_clean(), $error);
