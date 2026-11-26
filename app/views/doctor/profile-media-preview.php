<?php

declare(strict_types=1);

require_once __DIR__ . '/../../services/doctor-media-gateway.php';

function renderDoctorPictureManagement(array $profile): string
{
    $notice = $_SESSION['doctor_picture_notice'] ?? null;
    unset($_SESSION['doctor_picture_notice']);

    $csrf = dashboardEscape(AuthService::csrf());
    $hasPicture = !empty($profile['profile_picture_path']);
    $enabled = DoctorMediaGateway::uploadLimitsReady(false);
    if ($enabled) {
        foreach (['picture', 'remove_picture'] as $kind) {
            if (($_SESSION['doctor_picture_intents'][$kind]['version'] ?? null) !== $profile['version']) {
                $_SESSION['doctor_picture_intents'][$kind] = [
                    'kind' => $kind,
                    'operation' => DoctorMediaGateway::operationId(),
                    'version' => $profile['version'],
                ];
            }
        }
    }

    ob_start();
    ?>
    <section id="profile-picture-management" class="doctor-picture" aria-labelledby="picture-management-title">
        <header class="doctor-picture__head">
            <div>
                <h2 id="picture-management-title" class="doctor-section-head__title">Profile picture</h2>
                <p class="doctor-section-head__desc">
                    <?= $hasPicture
                        ? 'This picture appears on your profile and the patient directory (when public).'
                        : 'Upload a clear, professional photo. JPEG, PNG or WebP up to 5 MB.' ?>
                </p>
            </div>
        </header>

        <?php if ($notice !== null): ?>
            <div role="<?= $notice['success'] ? 'status' : 'alert' ?>"
                 class="doctor-toast <?= $notice['success'] ? 'doctor-toast--success' : 'doctor-toast--error' ?>">
                <i data-lucide="<?= $notice['success'] ? 'check-circle-2' : 'alert-circle' ?>" aria-hidden="true"></i>
                <span><?= dashboardEscape($notice['message']) ?></span>
            </div>
        <?php endif; ?>

        <div class="doctor-picture__body">
            <div class="doctor-picture__preview">
                <div class="doctor-picture__frame">
                    <?php if ($hasPicture): ?>
                        <img src="/doctor/profile-media.php?kind=picture&amp;v=<?= (int) ($profile['version'] ?? 0) ?>"
                             alt="Current profile picture" class="doctor-picture__img" loading="lazy">
                    <?php else: ?>
                        <span class="doctor-picture__placeholder" aria-hidden="true">
                            <i data-lucide="user-round"></i>
                        </span>
                    <?php endif; ?>
                </div>
                <span class="doctor-picture__status">
                    <?= $hasPicture ? 'Current picture' : 'No picture yet' ?>
                </span>
            </div>

            <div class="doctor-picture__forms">
                <?php if (!$enabled): ?>
                    <div class="doctor-state doctor-state--compact">
                        <span class="doctor-state__icon" aria-hidden="true"><i data-lucide="cloud-off"></i></span>
                        <p class="doctor-state__title">Picture changes unavailable</p>
                        <p class="doctor-state__desc">Please try again later or contact your administrator.</p>
                    </div>
                <?php else: ?>
                    <form action="/doctor/profile-picture.php" method="post" enctype="multipart/form-data"
                          class="doctor-picture__form" data-doctor-picture-form data-picture-action="upload">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="picture_action" value="picture">
                        <input type="hidden" name="picture_ticket" value="<?= dashboardEscape($_SESSION['doctor_picture_intents']['picture']['operation']) ?>">
                        <?= renderDoctorMediaPreview(true, true) ?>
                        <div class="doctor-picture__actions">
                            <?= renderButton([
                                'type' => 'submit',
                                'text' => $hasPicture ? 'Replace picture' : 'Upload picture',
                                'variant' => 'primary',
                                'size' => 'medium',
                            ]) ?>
                            <p role="status" class="doctor-picture__status-text" data-doctor-picture-status></p>
                        </div>
                    </form>

                    <?php if ($hasPicture): ?>
                        <form action="/doctor/profile-picture.php" method="post"
                              class="doctor-picture__form doctor-picture__form--danger"
                              data-doctor-picture-form data-picture-action="remove">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="picture_action" value="remove_picture">
                            <input type="hidden" name="picture_ticket" value="<?= dashboardEscape($_SESSION['doctor_picture_intents']['remove_picture']['operation']) ?>">
                            <label class="doctor-picture__confirm">
                                <input type="checkbox" name="confirm_remove" value="1" required>
                                <span>I confirm I want to remove my current picture</span>
                            </label>
                            <div class="doctor-picture__actions">
                                <?= renderButton([
                                    'type' => 'submit',
                                    'text' => 'Remove picture',
                                    'variant' => 'danger',
                                    'size' => 'medium',
                                ]) ?>
                                <p role="status" class="doctor-picture__status-text" data-doctor-picture-status></p>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean(), 'doctor-profile-card--picture');
}

function renderDoctorMediaPreview(bool $picture, bool $live = false): string
{
    $kind = $picture ? 'picture' : 'evidence';
    $title = $picture ? 'Upload new picture' : 'Supporting documents (optional)';
    $label = $picture ? 'Select an image' : 'Select up to three documents';

    ob_start();
    ?>
    <section class="doctor-upload" aria-labelledby="media-<?= $kind ?>-title"
             data-doctor-media-preview="<?= $kind ?>"<?= $live ? ' data-media-live' : '' ?>>
        <h3 id="media-<?= $kind ?>-title" class="doctor-upload__title"><?= $title ?></h3>
        <label for="media-<?= $kind ?>-input" class="doctor-upload__dropzone">
            <span class="doctor-upload__icon" aria-hidden="true"><i data-lucide="<?= $picture ? 'image' : 'file-text' ?>"></i></span>
            <span class="doctor-upload__label"><?= $label ?></span>
            <span class="doctor-upload__hint" id="media-<?= $kind ?>-hint">
                <?= $picture ? 'JPEG, PNG or WebP — max 5 MB' : 'PDF, JPEG or PNG — max 10 MB each' ?>
            </span>
            <input type="file" id="media-<?= $kind ?>-input" class="doctor-upload__input"
                   <?= $live ? ' name="media[]"' : '' ?>
                   <?= $live && $picture ? ' required' : '' ?>
                   aria-describedby="media-<?= $kind ?>-hint"
                   accept="<?= $picture ? 'image/jpeg,image/png,image/webp' : 'application/pdf,image/jpeg,image/png' ?>"
                   <?= $picture ? '' : ' multiple' ?>>
        </label>
        <?php if ($picture): ?>
            <img class="doctor-upload__preview" alt="Selected profile image preview" hidden>
        <?php endif; ?>
        <ul class="doctor-upload__list" data-doctor-media-files aria-label="Selected files"></ul>
        <p role="status" class="doctor-upload__status" data-doctor-media-status></p>
        <template data-doctor-media-remove>
            <?= renderButton(['text' => 'Remove', 'variant' => 'outline', 'size' => 'small']) ?>
        </template>
    </section>
    <?php
    return ob_get_clean();
}