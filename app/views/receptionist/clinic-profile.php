<?php

declare(strict_types=1);

// Clinic details and opening hours. Activating or deactivating the clinic stays with the system administrator.

require_once __DIR__ . '/shell.php';

const RECEPTION_DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

receptionHandlePost('/receptionist/clinic-profile.php', static function (string $action): string {
    if ($action !== 'save') {
        throw new ReceptionActionError('The request was not valid.');
    }
    $current = (array) (receptionRpc('reception_get_clinic')['operating_hours'] ?? []);
    $hours = [];
    foreach (RECEPTION_DAYS as $day => $label) {
        if (receptionText($_POST, 'open_' . $day, 1) !== '1') {
            continue;
        }
        $start = receptionText($_POST, 'start_' . $day, 5);
        $end = receptionText($_POST, 'end_' . $day, 5);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) || $start >= $end) {
            throw new ReceptionActionError('Enter opening and closing times for ' . $label . ', with opening before closing.');
        }
        $existing = (array) ($current[(string) $day] ?? []);
        // A day with several periods (e.g. a lunch break) keeps them all unless its first period was edited.
        $hours[(string) $day] = count($existing) > 1 && ($existing[0]['start'] ?? '') === $start && ($existing[0]['end'] ?? '') === $end
            ? $existing : [['start' => $start, 'end' => $end]];
    }
    $email = receptionText($_POST, 'email', 254);
    $phone = receptionText($_POST, 'contact_number', 30);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new ReceptionActionError('Enter a valid email address.');
    }
    if ($phone !== '' && !preg_match('/^\+?[0-9 ()-]{7,20}$/', $phone)) {
        throw new ReceptionActionError('Enter the phone number in a format like +94 11 234 5678.');
    }
    receptionWriteRpc('reception_update_clinic', [
        'p_name' => receptionText($_POST, 'name', 120), 'p_address' => receptionText($_POST, 'address', 300) ?: null,
        'p_contact' => $phone ?: null, 'p_email' => $email ?: null, 'p_hours' => (object) $hours,
    ]);
    return 'Clinic details saved.';
});

receptionPage('clinic', 'Clinic profile', static function (): void {
    $c = (array) receptionRpc('reception_get_clinic');
    $hours = (array) $c['operating_hours'];

    ob_start();
    ?>
    <form class="av-card" method="post">
        <?= receptionFormFields('save') ?>
        <p class="rc-muted">Clinic ID <?= rcE($c['code']) ?> · Time zone <?= rcE($c['timezone']) ?></p>
        <div class="av-grid">
            <label>Clinic name <input name="name" value="<?= rcE($c['name']) ?>" maxlength="120" required></label>
            <label>Phone <input name="contact_number" value="<?= rcE($c['contact_number'] ?? '') ?>" maxlength="30" placeholder="+94 11 234 5678"></label>
            <label>Email <input type="email" name="email" value="<?= rcE($c['email'] ?? '') ?>" maxlength="254"></label>
        </div>
        <label for="rc-address">Address</label>
        <textarea id="rc-address" name="address" rows="2" maxlength="300"><?= rcE($c['address'] ?? '') ?></textarea>
        <fieldset>
            <legend>Opening hours</legend>
            <p class="rc-muted">Doctors' schedules must fit within these hours. If one does not, saving is refused and the schedule is named.</p>
            <?php foreach (RECEPTION_DAYS as $day => $label):
                $period = $hours[(string) $day][0] ?? null; ?>
                <div class="av-period rc-hour">
                    <label class="av-check rc-day"><input type="checkbox" name="open_<?= $day ?>" value="1"<?= $period ? ' checked' : '' ?>> <?= rcE($label) ?></label>
                    <label>Opens <input type="time" name="start_<?= $day ?>" value="<?= rcE($period['start'] ?? '08:00') ?>"></label>
                    <label>Closes <input type="time" name="end_<?= $day ?>" value="<?= rcE($period['end'] ?? '17:00') ?>"></label>
                    <?php if (count((array) ($hours[(string) $day] ?? [])) > 1): ?>
                        <span class="rc-muted">Has <?= count($hours[(string) $day]) ?> periods; they are kept unless you change these times.</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <?= availabilityButton('Save clinic details') ?>
    </form>
    <?php
    renderReceptionistPage('clinic', 'Clinic profile', 'Details patients see for your clinic', (string) ob_get_clean());
});
