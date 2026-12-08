<?php

declare(strict_types=1);

// Review a doctor's profile as patients see it, then publish or unpublish it (G2).

require_once __DIR__ . '/shell.php';

$rcId = availabilityUuid(receptionText($_GET, 'id', 40)) ?? '';
$rcBack = '/receptionist/doctor-review.php?id=' . rawurlencode($rcId);

receptionHandlePost($rcBack, static function (string $action) use ($rcId): string {
    if (!in_array($action, ['publish', 'unpublish'], true) || $rcId === '') {
        throw new ReceptionActionError('The request was not valid.');
    }
    receptionWriteRpc('reception_set_doctor_visibility', [
        'p_doctor' => $rcId, 'p_visible' => $action === 'publish', 'p_version' => (int) receptionText($_POST, 'version', 10),
    ]);
    return $action === 'publish'
        ? 'Profile published. Patients can now find and book this doctor. The doctor was notified.'
        : 'Profile hidden from patients. The doctor was notified.';
});

receptionPage('doctors', 'Review doctor', static function () use ($rcId): void {
    if ($rcId === '') {
        throw new ReceptionActionError('That record was not found at your clinic.', 404);
    }
    $d = (array) receptionRpc('reception_doctor_review', ['p_doctor' => $rcId]);
    $missing = (array) $d['missing'];
    $list = static fn(array $items): string => $items ? rcE(implode(', ', $items)) : '—';
    // Stored as [{title, institution}], checked by doctor_internal.qualifications().
    $qualifications = array_map(static fn(array $q): string => ($q['title'] ?? '') . ' (' . ($q['institution'] ?? '') . ')',
        array_filter((array) $d['qualifications'], 'is_array'));

    ob_start();
    ?>
    <div class="av-grid">
        <section class="av-card">
            <h2 class="type-card">As patients see it</h2>
            <dl class="rc-pairs">
                <dt>Name</dt><dd><?= rcE($d['full_name']) ?> (<?= rcE($d['code']) ?>)</dd>
                <dt>Designation</dt><dd><?= rcE($d['designation'] ?? '') ?: '—' ?></dd>
                <dt>Specialisations</dt><dd><?= $list((array) $d['specialisations']) ?></dd>
                <dt>Qualifications</dt><dd><?= $list($qualifications) ?></dd>
                <dt>Languages</dt><dd><?= $list((array) $d['languages']) ?></dd>
                <dt>Photo</dt><dd><?= $d['has_picture'] ? 'Uploaded' : 'Not uploaded (optional)' ?></dd>
                <dt>Biography</dt><dd><?= rcE($d['biography'] ?? '') ?: '—' ?></dd>
                <dt>Bookable at</dt><dd><?= $list(array_map(static fn(array $a): string => $a['clinic'] . ': ' . $a['service'], (array) $d['assignments'])) ?></dd>
            </dl>
        </section>
        <section class="av-card">
            <h2 class="type-card">Visibility <?= rcVisibilityBadge((string) $d['visibility']) ?></h2>
            <p><?= rcE(match ($d['visibility']) {
                'awaiting_sign_in' => 'The doctor has not signed in and changed the temporary password yet. Patients cannot see them until they do.',
                'incomplete' => 'The doctor must complete their profile before it can be published. Missing: ' . implode(', ', $missing) . '.',
                'ready' => 'The profile is complete. Check it, then publish it so patients can find and book this doctor.',
                default => 'Patients can find and book this doctor.',
            }) ?></p>
            <p class="rc-muted">Visibility applies to this doctor everywhere, not only at this clinic.</p>
            <?php if ($d['is_public']): ?>
                <form method="post" data-confirm="Hide this doctor from patients at every clinic? Existing bookings are kept.">
                    <?= receptionFormFields('unpublish', ['version' => $d['version']]) ?>
                    <?= availabilityButton('Unpublish', 'danger') ?>
                </form>
            <?php elseif ($d['visibility'] === 'ready'): ?>
                <form method="post" data-confirm="Publish this doctor? Patients at every clinic they work at will be able to book them.">
                    <?= receptionFormFields('publish', ['version' => $d['version']]) ?>
                    <?= availabilityButton('Publish') ?>
                </form>
            <?php endif; ?>
        </section>
    </div>
    <?php
    renderReceptionistPage('doctors', 'Review ' . $d['full_name'], 'Doctor profile review', (string) ob_get_clean(), [],
        '<a href="/receptionist/doctors.php">Back to doctors</a>');
});
