<?php
/**
 * Shared optional appointment preference fields for Patient self-registration.
 *
 * @var array<string, string> $values
 * @var array{available: bool, clinics: array<string, string>, services: array<string, string>} $preferenceCatalog
 * @var string $preferenceNotice
 */

$preferenceCatalog = $preferenceCatalog ?? ['available' => false, 'clinics' => [], 'services' => []];
$preferenceNotice = $preferenceNotice ?? '';
$remindersEnabled = ($values['appointment_reminders_enabled'] ?? '1') === '1';
$selectedLead = (string) ($values['reminder_lead_hours'] ?? (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS);
?>
<fieldset class="registration-preferences">
    <legend class="registration-preferences__legend">Appointment Preferences (Optional)</legend>
    <p class="registration-hint">These preferences do not limit which clinics or services you can book later.</p>

    <?php if ($preferenceNotice !== ''): ?>
        <p class="registration-preferences__notice" role="status"><?= authEscape($preferenceNotice) ?></p>
    <?php endif; ?>

    <input type="hidden" name="preferences_submitted" value="1">

    <?php if (!($preferenceCatalog['available'] ?? false)): ?>
        <p class="registration-hint">Clinic and consultation type options are currently unavailable. You can set them later in My Profile.</p>
    <?php else: ?>
        <div class="registration-row">
            <div class="clinic-login__field">
                <label for="preferred_clinic_id">Preferred Clinic</label>
                <select id="preferred_clinic_id" name="preferred_clinic_id">
                    <option value="">No preference</option>
                    <?php foreach ($preferenceCatalog['clinics'] as $clinicId => $clinicName): ?>
                        <option value="<?= authEscape($clinicId) ?>" <?= ($values['preferred_clinic_id'] ?? '') === $clinicId ? 'selected' : '' ?>>
                            <?= authEscape($clinicName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="clinic-login__field">
                <label for="preferred_service_id">Preferred Consultation Type</label>
                <select id="preferred_service_id" name="preferred_service_id">
                    <option value="">No preference</option>
                    <?php foreach ($preferenceCatalog['services'] as $serviceId => $serviceName): ?>
                        <option value="<?= authEscape($serviceId) ?>" <?= ($values['preferred_service_id'] ?? '') === $serviceId ? 'selected' : '' ?>>
                            <?= authEscape($serviceName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    <?php endif; ?>

    <div class="registration-row registration-preferences__reminders">
        <div class="clinic-login__field registration-preferences__checkbox-field">
            <label class="registration-checkbox" for="appointment_reminders_enabled">
                <input type="checkbox"
                       id="appointment_reminders_enabled"
                       name="appointment_reminders_enabled"
                       value="1"
                       data-reminder-toggle
                       <?= $remindersEnabled ? 'checked' : '' ?>>
                <span>Enable appointment reminders</span>
            </label>
        </div>

        <div class="clinic-login__field" data-reminder-lead-group>
            <label for="reminder_lead_hours">Reminder Lead Time</label>
            <select id="reminder_lead_hours"
                    name="reminder_lead_hours"
                    data-reminder-lead
                    <?= !$remindersEnabled ? 'aria-disabled="true"' : '' ?>>
                <?php foreach (RegistrationService::REMINDER_LEAD_HOURS as $hours): ?>
                    <option value="<?= (int) $hours ?>" <?= $selectedLead === (string) $hours ? 'selected' : '' ?>>
                        <?= (int) $hours ?> <?= $hours === 1 ? 'hour' : 'hours' ?> before
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</fieldset>
