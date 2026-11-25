<?php

declare(strict_types=1);

function renderDoctorMediaPreview(bool $picture): string
{
    if (PHP_SAPI !== 'cli-server' || getenv('DOCTOR_MEDIA_LOCAL_PREVIEW') !== '1'
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        || !preg_match('/\A(?:127\.0\.0\.1|localhost)(?::[0-9]+)?\z/', $_SERVER['HTTP_HOST'] ?? '')) {
        return '';
    }
    $kind = $picture ? 'picture' : 'evidence';
    $title = $picture ? 'Profile picture preview' : 'Supporting document selection preview';
    $label = $picture ? 'Select a profile image' : 'Select up to three documents';

    ob_start();
    ?>
    <section class="doctor-profile-editor" aria-labelledby="media-<?= $kind ?>-title" data-doctor-media-preview="<?= $kind ?>">
        <h3 id="media-<?= $kind ?>-title" class="type-card"><?= $title ?></h3>
        <p class="doctor-profile-muted">Local preview only. Selected files stay in this browser.</p>
        <div class="doctor-profile-edit-field">
            <label for="media-<?= $kind ?>-input"><?= $label ?></label>
            <p class="doctor-profile-muted" id="media-<?= $kind ?>-hint"><?= $picture
                ? 'JPEG, PNG or WebP, up to 5 MiB.'
                : 'PDF, JPEG or PNG, up to 10 MiB per file.' ?></p>
            <input type="file" id="media-<?= $kind ?>-input" aria-describedby="media-<?= $kind ?>-hint"
                   accept="<?= $picture ? 'image/jpeg,image/png,image/webp' : 'application/pdf,image/jpeg,image/png' ?>"<?= $picture ? '' : ' multiple' ?>>
        </div>
        <?php if ($picture): ?>
            <img class="doctor-media-selected-image" alt="Selected profile image preview" hidden>
        <?php endif; ?>
        <ul data-doctor-media-files aria-label="Selected files"></ul>
        <p role="status" data-doctor-media-status></p>
        <template data-doctor-media-remove>
            <?= renderButton(['text' => 'Remove', 'variant' => 'outline', 'size' => 'small']) ?>
        </template>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean());
}
