<?php

declare(strict_types=1);

// Add or edit a doctor at this clinic.
// Step 1: look up an existing doctor by registration number or email.
// Step 2: link the existing doctor (choose services), or create a new doctor account with a temporary password
// that must be changed at first sign-in. The sign-in identity is created with the admin module's Auth Admin API
// helper (secret key, server-side only); the database function then fixes the role to doctor.

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../services/admin-user-service.php';

/** @return list<string> */
function receptionPostedServices(): array
{
    $ids = [];
    foreach ((array) ($_POST['services'] ?? []) as $value) {
        $ids[] = is_string($value) && availabilityUuid($value) ? strtolower($value) : throw new ReceptionActionError('The request was not valid.');
    }
    return array_values(array_unique($ids));
}

function receptionCreateDoctor(): never
{
    $name = receptionText($_POST, 'full_name', 120);
    $email = mb_strtolower(receptionText($_POST, 'email', 254));
    $registration = receptionText($_POST, 'registration_number', 50);
    $contact = receptionText($_POST, 'contact_number', 30);
    $specialisations = array_values(array_unique(array_filter(array_map('trim', explode(',', receptionText($_POST, 'specialisations', 300))))));
    $services = receptionPostedServices();
    if (mb_strlen($name) < 2 || $registration === '') {
        throw new ReceptionActionError('Enter the doctor\'s full name and registration number.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new ReceptionActionError('Enter a valid email address.');
    }
    if ($contact !== '' && !preg_match('/^\+?[0-9 ()-]{7,20}$/', $contact)) {
        throw new ReceptionActionError('Enter the phone number in a format like +94 77 123 4567.');
    }
    if (!$services) {
        throw new ReceptionActionError('Select at least one service at this clinic.');
    }
    $password = receptionTemporaryPassword();
    $reference = bin2hex(random_bytes(4));
    try {
        [$status, $identity] = adminUsersAuthApi('POST', '/auth/v1/admin/users', [
            'email' => $email, 'password' => $password, 'email_confirm' => true, 'user_metadata' => ['full_name' => $name],
        ]);
    } catch (RuntimeException $error) {
        throw new ReceptionActionError($error->getMessage());
    }
    if ($status === 422 || $status === 409) {
        throw new ReceptionActionError('A sign-in account already exists for this email. Look the doctor up and link them instead.');
    }
    $id = is_array($identity) ? adminUsersUuid((string) ($identity['id'] ?? '')) : null;
    if ($status < 200 || $status >= 300 || $id === null) {
        error_log(sprintf('[reception] reference=%s stage=create_identity http_status=%d', $reference, $status));
        throw new ReceptionActionError('The sign-in account could not be created (reference ' . $reference . '). Nothing was saved.');
    }
    try {
        $doctor = receptionWriteRpc('reception_register_doctor', [
            'p_account' => $id, 'p_full_name' => $name, 'p_registration' => $registration, 'p_contact' => $contact ?: null,
            'p_specialisations' => $specialisations, 'p_services' => $services,
        ]);
    } catch (ReceptionActionError $error) {
        // Remove the half-created identity so no orphan sign-in remains.
        [$cleanup] = adminUsersAuthApi('DELETE', '/auth/v1/admin/users/' . $id);
        error_log(sprintf('[reception] reference=%s stage=register_cleanup http_status=%d', $reference, $cleanup));
        throw $error;
    }
    receptionFlash(['type' => 'success', 'secret' => $password,
        'message' => 'Doctor account created and linked to this clinic. A welcome notification was saved for the doctor.']);
    authRedirect('/receptionist/doctor-form.php?id=' . rawurlencode((string) $doctor));
}

receptionHandlePost('/receptionist/doctor-form.php' . (empty($_GET) ? '' : '?' . http_build_query(array_filter($_GET, 'is_string'))),
    static function (string $action): array|string {
        if ($action === 'create') {
            receptionCreateDoctor();
        }
        if ($action === 'save_services') {
            $doctor = receptionUuidOrNull($_POST, 'doctor') ?? throw new ReceptionActionError('The request was not valid.');
            $changed = (int) receptionWriteRpc('reception_set_doctor_services', ['p_doctor' => $doctor, 'p_services' => receptionPostedServices()]);
            return [$changed ? 'Services at this clinic saved. The doctor was notified.' : 'No changes to save.', '/receptionist/doctors.php'];
        }
        throw new ReceptionActionError('The request was not valid.');
    });

function receptionServicesField(array $services, array $checked): string
{
    $html = '<fieldset class="rc-slots"><legend>Services this doctor offers at this clinic</legend>';
    foreach ($services as $s) {
        $html .= '<label class="av-check"><input type="checkbox" name="services[]" value="' . rcE($s['id']) . '"'
            . (in_array($s['id'], $checked, true) ? ' checked' : '') . '> ' . rcE($s['name']) . '</label>';
    }
    return $html . ($services ? '' : '<p>This clinic has no active services. Ask the system administrator to add them.</p>') . '</fieldset>';
}

receptionPage('doctors', 'Doctor', static function (): void {
    $list = receptionRpc('reception_list_doctors');
    $services = (array) $list['services'];
    $id = availabilityUuid(receptionText($_GET, 'id', 40));
    $query = receptionText($_GET, 'q', 254);

    ob_start();
    if ($id !== null) {
        $doctor = current(array_filter((array) $list['doctors'], static fn(array $d): bool => $d['id'] === strtolower($id)))
            ?: throw new ReceptionActionError('That record was not found at your clinic.', 404);
        ?>
        <form class="av-card" method="post">
            <?= receptionFormFields('save_services', ['doctor' => $doctor['id']]) ?>
            <h2 class="type-card"><?= rcE($doctor['full_name']) ?></h2>
            <p>Registration no. <?= rcE($doctor['registration_number']) ?><?= $doctor['contact_number'] ? ' · ' . rcE($doctor['contact_number']) : '' ?></p>
            <?= receptionServicesField($services, array_column((array) $doctor['services'], 'clinic_service_id')) ?>
            <p class="rc-muted">Clearing every service removes the doctor from this clinic only. The doctor's own profile and availability are managed by the doctor.</p>
            <?= availabilityButton('Save services') ?>
        </form>
        <?php
        $title = 'Edit doctor';
    } else {
        ?>
        <form class="av-card av-toolbar" method="get" action="/receptionist/doctor-form.php">
            <label>Registration number or email
                <input name="q" value="<?= rcE($query) ?>" maxlength="254" required autocomplete="off"></label>
            <?= availabilityButton('Check', 'secondary') ?>
        </form>
        <?php
        if ($query !== '') {
            $found = receptionRpc('reception_find_doctor', ['p_query' => $query]);
            if (is_array($found)) {
                ?>
                <form class="av-card" method="post">
                    <?= receptionFormFields('save_services', ['doctor' => $found['id']]) ?>
                    <h2 class="type-card">Existing doctor: <?= rcE($found['full_name']) ?></h2>
                    <p>Registration no. <?= rcE($found['registration_number']) ?> · <?= rcE(implode(', ', (array) $found['specialisations'])) ?></p>
                    <?php if ($found['linked_here']): ?><p>This doctor already works at your clinic. Saving updates their services.</p><?php endif; ?>
                    <?= receptionServicesField($services, array_column((array) (current(array_filter((array) $list['doctors'],
                        static fn(array $d): bool => $d['id'] === $found['id']))['services'] ?? []), 'clinic_service_id')) ?>
                    <?= availabilityButton($found['linked_here'] ? 'Save services' : 'Link to this clinic') ?>
                </form>
                <?php
            } else {
                $isEmail = filter_var($query, FILTER_VALIDATE_EMAIL) !== false;
                ?>
                <form class="av-card" method="post" data-confirm="Create a new doctor account?">
                    <?= receptionFormFields('create') ?>
                    <h2 class="type-card">New doctor account</h2>
                    <p>No doctor matches "<?= rcE($query) ?>". Create an account; a temporary password is generated and shown once.</p>
                    <div class="av-grid">
                        <label>Full name <input name="full_name" maxlength="120" required></label>
                        <label>Email <input type="email" name="email" maxlength="254" required value="<?= $isEmail ? rcE($query) : '' ?>"></label>
                        <label>Registration (licence) number <input name="registration_number" maxlength="50" required value="<?= $isEmail ? '' : rcE($query) ?>"></label>
                        <label>Phone <input name="contact_number" maxlength="30" placeholder="+94 77 123 4567"></label>
                        <label>Specialisations (comma separated) <input name="specialisations" maxlength="300"></label>
                    </div>
                    <?= receptionServicesField($services, []) ?>
                    <?= availabilityButton('Create doctor account') ?>
                </form>
                <?php
            }
        }
        $title = 'Add doctor';
    }
    renderReceptionistPage('doctors', $title, 'Doctors work at your clinic through the services you assign', (string) ob_get_clean(), '',
        '<a href="/receptionist/doctors.php">Back to doctors</a>');
});
