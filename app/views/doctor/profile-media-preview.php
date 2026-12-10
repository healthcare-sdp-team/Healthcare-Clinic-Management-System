<?php

declare(strict_types=1);

require_once __DIR__ . '/../../services/doctor-media-gateway.php';

function renderDoctorPictureManagement(array $profile): string
{
    $notice = $_SESSION['doctor_picture_notice'] ?? null;
    unset($_SESSION['doctor_picture_notice']);
    $supportedFormats = 'Supported formats: JPG (JPEG), PNG, and WebP.';
    $invalidFileToast = [
        'title' => 'Invalid File Type!',
        'message' => 'Please select a supported image file. ' . $supportedFormats,
        'selectionMessage' => 'Only supported image files are allowed. Please select a valid image. ' . $supportedFormats,
        'duration' => 3500,
    ];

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
            <?php $invalidFileType = $notice['invalidFileType'] ?? false; ?>
            <div role="<?= $notice['success'] ? 'status' : 'alert' ?>"
                 data-alert-feedback="<?= $notice['success'] ? 'toast' : 'error' ?>"
                 data-alert-title="<?= dashboardEscape($invalidFileType ? $invalidFileToast['title'] : 'Profile picture update') ?>"
                 <?php if ($invalidFileType): ?>data-alert-duration="<?= $invalidFileToast['duration'] ?>"<?php endif; ?>>
                <span><?= dashboardEscape($invalidFileType ? $invalidFileToast['message'] : $notice['message']) ?></span>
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
                          class="doctor-picture__form" data-doctor-picture-form data-picture-action="upload" data-alert-loading="Uploading profile picture…"
                          <?= $hasPicture ? 'data-confirm="Replace your current profile picture?" data-confirm-label="Replace picture"' : '' ?>>
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="picture_action" value="picture">
                        <input type="hidden" name="picture_ticket" value="<?= dashboardEscape($_SESSION['doctor_picture_intents']['picture']['operation']) ?>">
                        <?= renderDoctorMediaPreview($invalidFileToast) ?>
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
                              data-doctor-picture-form data-picture-action="remove" data-alert-loading="Removing profile picture…"
                              data-confirm="Remove your current profile picture?" data-confirm-label="Remove picture"
                              data-confirm-danger data-alert-check="confirm_remove">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="picture_action" value="remove_picture">
                            <input type="hidden" name="picture_ticket" value="<?= dashboardEscape($_SESSION['doctor_picture_intents']['remove_picture']['operation']) ?>">
                            <label class="doctor-picture__confirm" data-alert-check-wrap>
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

function renderDoctorMediaPreview(array $invalidFileToast): string
{
    ob_start();
    ?>
    <section class="doctor-upload" aria-labelledby="media-picture-title"
             data-doctor-media-preview="picture" data-media-live
             data-invalid-file-title="<?= dashboardEscape($invalidFileToast['title']) ?>"
             data-invalid-file-message="<?= dashboardEscape($invalidFileToast['selectionMessage']) ?>"
             data-invalid-file-duration="<?= (int) $invalidFileToast['duration'] ?>">
        <h3 id="media-picture-title" class="doctor-upload__title">Upload new picture</h3>
        <label for="media-picture-input" class="doctor-upload__dropzone">
            <span class="doctor-upload__icon" aria-hidden="true"><i data-lucide="image"></i></span>
            <span class="doctor-upload__label">Select an image</span>
            <span class="doctor-upload__hint" id="media-picture-hint">
                JPEG, PNG or WebP — max 5 MB
            </span>
            <input type="file" id="media-picture-input" class="doctor-upload__input"
                   name="media[]" required aria-describedby="media-picture-hint"
                   data-allowed-image-types="image/jpeg,image/png,image/webp">
        </label>
        <img class="doctor-upload__preview" alt="Selected profile image preview" hidden>
        <ul class="doctor-upload__list" data-doctor-media-files aria-label="Selected files"></ul>
        <p role="status" class="doctor-upload__status" data-doctor-media-status></p>
        <template data-doctor-media-remove>
            <?= renderButton(['text' => 'Remove', 'variant' => 'outline', 'size' => 'small']) ?>
        </template>
    </section>
    <?php
    return ob_get_clean();
}
