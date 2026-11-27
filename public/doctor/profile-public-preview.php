<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/views/doctor/profile.php';
require_once __DIR__ . '/../../app/views/doctor/profile-corrections.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET', true, 405);
    exit;
}

$account = requireAccount('doctor');
$content = '';

try {
    $service = new DoctorProfileService(SupabaseClient::fromEnvironment(), $_SESSION['auth']['access']);
    $profile = $service->profile($account['id']);

    if ($profile === null) {
        $content = doctorProfileState(
            'Profile unavailable',
            'No Doctor profile is linked to this account. Contact your administrator.',
            icon: 'user-x'
        );
    } else {
        // Follow list_public_doctors: all four relationships must be active.
        $clinics = [];
        foreach ($service->assignments() as $assignment) {
            $relation = $assignment['clinic_service'] ?? [];
            $clinic = $relation['clinic'] ?? [];
            $healthcare = $relation['service'] ?? [];
            if (($assignment['status'] ?? null) === 'active'
                && ($relation['status'] ?? null) === 'active'
                && ($clinic['status'] ?? null) === 'active'
                && ($healthcare['status'] ?? null) === 'active') {
                $clinics[] = $clinic['name'] . ' · ' . $healthcare['name'];
            }
        }
        natcasesort($clinics);

        $initials = doctorProfileInitials($profile['full_name']);
        $isPublic = $profile['is_public'];
        $hasPicture = !empty($profile['profile_picture_path'])
            && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/D', $profile['profile_picture_path']);

        $specialisations = $profile['specialisations'] ?? [];
        $qualifications = $profile['qualifications'] ?? [];
        $languages = $profile['languages'] ?? [];

        ob_start();
        ?>
        <article class="doctor-profile doctor-preview-page">

            <?php /* ---------- Preview banner ---------- */ ?>
            <div class="doctor-toast doctor-toast--info" role="note">
                <i data-lucide="eye" aria-hidden="true"></i>
                <span>
                    <strong>Preview only.</strong>
                    This is exactly what patients see in the directory when your profile is public.
                </span>
            </div>

            <?php /* ---------- Hero ---------- */ ?>
            <section class="doctor-hero">
                <div class="doctor-hero__avatar-wrap">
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
                        <?= renderBadge([
                            'label' => $isPublic ? 'Public profile' : 'Private profile',
                            'color' => $isPublic ? 'info' : 'neutral',
                            'variant' => 'soft',
                            'size' => 'small',
                        ]) ?>
                    </div>
                    <h1 class="doctor-hero__name"><?= doctorProfileText($profile['full_name']) ?></h1>
                    <p class="doctor-hero__role">
                        <?= doctorProfileText($profile['designation'], 'Doctor') ?>
                        <?php if (!empty($profile['doctor_code'])): ?>
                            <span class="doctor-hero__sep" aria-hidden="true">·</span>
                            <span class="doctor-hero__code">
                                <i data-lucide="badge-check" aria-hidden="true"></i>
                                <?= doctorProfileText($profile['doctor_code']) ?>
                            </span>
                        <?php endif; ?>
                    </p>
                    <?php if ($specialisations !== []): ?>
                        <?= doctorProfileList($specialisations) ?>
                    <?php endif; ?>
                </div>

                <div class="doctor-hero__actions">
                    <a href="/doctor/profile.php" class="doctor-hero__cta">
                        <i data-lucide="arrow-left" aria-hidden="true"></i>
                        <span>Back to My Profile</span>
                    </a>
                </div>
            </section>

            <?php /* ---------- Professional info ---------- */ ?>
            <section class="doctor-profile__panel" aria-labelledby="preview-professional-title">
                <header class="doctor-section-head">
                    <span class="doctor-section-head__icon" aria-hidden="true">
                        <i data-lucide="briefcase-medical"></i>
                    </span>
                    <div>
                        <h2 id="preview-professional-title" class="doctor-section-head__title">Professional details</h2>
                        <p class="doctor-section-head__desc">Information patients see on your public profile.</p>
                    </div>
                </header>

                <div class="doctor-info-grid">
                    <div class="doctor-info-card">
                        <span class="doctor-info-card__label">Doctor code</span>
                        <span class="doctor-info-card__value doctor-info-card__value--mono">
                            <?= doctorProfileText($profile['doctor_code']) ?>
                        </span>
                    </div>
                    <div class="doctor-info-card">
                        <span class="doctor-info-card__label">Designation</span>
                        <span class="doctor-info-card__value"><?= doctorProfileText($profile['designation']) ?></span>
                    </div>
                    <div class="doctor-info-card">
                        <span class="doctor-info-card__label">Specialisations</span>
                        <div class="doctor-info-card__value">
                            <?= doctorProfileList($specialisations) ?>
                        </div>
                    </div>
                    <div class="doctor-info-card">
                        <span class="doctor-info-card__label">Languages</span>
                        <div class="doctor-info-card__value">
                            <?= doctorProfileList($languages) ?>
                        </div>
                    </div>

                    <div class="doctor-info-card doctor-info-card--wide">
                        <span class="doctor-info-card__label">Qualifications</span>
                        <div class="doctor-info-card__value">
                            <?php if ($qualifications === []): ?>
                                <p class="doctor-profile-muted">Not provided</p>
                            <?php else: ?>
                                <ul class="doctor-qualifications">
                                    <?php foreach ($qualifications as $q): ?>
                                        <li class="doctor-qualifications__item">
                                            <span class="doctor-qualifications__icon" aria-hidden="true">
                                                <i data-lucide="graduation-cap"></i>
                                            </span>
                                            <div>
                                                <strong><?= doctorProfileText($q['title'] ?? null) ?></strong>
                                                <span><?= doctorProfileText($q['institution'] ?? null) ?></span>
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

            <?php /* ---------- Clinics & services ---------- */ ?>
            <section class="doctor-profile__panel" aria-labelledby="preview-clinics-title">
                <header class="doctor-section-head">
                    <span class="doctor-section-head__icon" aria-hidden="true">
                        <i data-lucide="building-2"></i>
                    </span>
                    <div>
                        <h2 id="preview-clinics-title" class="doctor-section-head__title">Clinics &amp; services</h2>
                        <p class="doctor-section-head__desc">Active assignments visible to patients.</p>
                    </div>
                </header>

                <?php if ($clinics === []): ?>
                    <div class="doctor-state doctor-state--compact">
                        <span class="doctor-state__icon" aria-hidden="true">
                            <i data-lucide="building-2"></i>
                        </span>
                        <p class="doctor-state__title">No active clinic assignments</p>
                        <p class="doctor-state__desc">
                            Clinics and services you are assigned to will appear here once they are active.
                        </p>
                    </div>
                <?php else: ?>
                    <ul class="doctor-profile-tags">
                        <?php foreach (array_values($clinics) as $clinic): ?>
                            <li><?= renderBadge([
                                'label' => $clinic,
                                'color' => 'primary',
                                'variant' => 'soft',
                                'size' => 'small',
                            ]) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <?php /* ---------- Back action ---------- */ ?>
            <div class="doctor-preview-page__footer">
                <a href="/doctor/profile.php" class="doctor-link doctor-link--back">
                    <i data-lucide="arrow-left" aria-hidden="true"></i>
                    Back to My Profile
                </a>
            </div>

        </article>
        <script src="/assets/js/doctor-profile.js" defer></script>
        <?php
        $content = ob_get_clean();
    }
} catch (SupabaseException) {
    http_response_code(503);
    $content = doctorProfileState(
        'Preview unavailable',
        'The saved public profile preview could not be loaded.',
        icon: 'alert-triangle'
    );
}

renderDoctorPage(
    'profile',
    'Public profile preview',
    'Private preview of the saved fields used by the Patient directory.',
    '',
    $content,
    $profile ?? null
);
