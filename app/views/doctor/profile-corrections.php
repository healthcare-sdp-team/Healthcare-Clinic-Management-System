<?php

declare(strict_types=1);

function doctorCorrectionValue(mixed $value): string
{
    if (!is_array($value)) {
        return doctorProfileText(is_string($value) ? $value : null);
    }
    if ($value === []) {
        return '<span class="doctor-profile-muted">None</span>';
    }
    $html = '<ul class="doctor-correction-values">';
    foreach ($value as $item) {
        $html .= '<li>' . (is_array($item)
            ? doctorProfileText($item['title'] ?? null) . ' — ' . doctorProfileText($item['institution'] ?? null)
            : doctorProfileText($item)) . '</li>';
    }
    return $html . '</ul>';
}

function doctorCorrectionStatus(string $status): string
{
    return renderBadge([
        'status' => $status,
        'color' => match ($status) {
            'approved' => 'success',
            'rejected' => 'danger',
            default => 'warning',
        },
        'variant' => 'soft',
        'dot' => true,
    ]);
}

function doctorCorrectionDate(?string $date): string
{
    if ($date === null) {
        return '<span class="doctor-profile-muted">—</span>';
    }
    $local = (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('Asia/Colombo'));
    return '<time datetime="' . dashboardEscape($date) . '">'
        . dashboardEscape($local->format('d M Y, H:i')) . '</time>';
}

function renderDoctorCorrectionTable(array $query, array $history, bool $loading = false): string
{
    $dates = static fn (?string $value): string => doctorCorrectionDate($value);
    $snapshot = static fn (mixed $value): string => doctorCorrectionValue($value);
    return renderTable([
        'id' => 'doctor-correction-history',
        'mode' => 'server',
        'title' => 'Request history',
        'description' => 'Search by requested field. Dates are shown in Sri Lanka time.',
        'searchable' => !$loading,
        'loading' => $loading,
        'loadingMessage' => 'Loading correction requests…',
        'emptyState' => ['title' => 'No correction requests', 'description' => 'Submitted requests will appear here.', 'icon' => 'inbox'],
        'noMatchState' => ['title' => 'No matching requests', 'description' => 'Change the search or status filter to see more requests.', 'icon' => 'search'],
        'columns' => [
            ['key' => 'field_name', 'label' => 'Requested field', 'sortable' => true,
                'render' => static fn (string $field): string => dashboardEscape(DOCTOR_CORRECTION_FIELDS[$field] ?? $field)],
            ['key' => 'current_value', 'label' => 'Current value', 'render' => $snapshot],
            ['key' => 'proposed_value', 'label' => 'Proposed value', 'render' => $snapshot],
            ['key' => 'created_at', 'label' => 'Submitted', 'render' => $dates, 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'render' => 'doctorCorrectionStatus', 'sortable' => true],
            ['key' => 'reviewed_at', 'label' => 'Reviewed', 'render' => $dates, 'sortable' => true],
        ],
        'rows' => $history['rows'],
        'actions' => static fn (array $row): array => [[
            'label' => 'View details',
            'variant' => 'outline',
            'url' => '/doctor/profile.php?request=' . rawurlencode($row['id']) . '#correction-detail',
        ]],
        'filters' => $loading ? [] : [['key' => 'status', 'name' => 'correction_status', 'label' => 'Status', 'options' => DOCTOR_CORRECTION_STATUSES]],
        'sortable' => !$loading,
        'sortKey' => $query['sort'],
        'sortDirection' => $query['direction'],
        'params' => [
            'search' => 'correction_search', 'page' => 'correction_page', 'pageSize' => 'correction_size',
            'sort' => 'correction_sort', 'direction' => 'correction_direction',
        ],
        'query' => array_filter([
            'history' => '1',
            'correction_status' => $query['status'],
            'correction_search' => $query['search'],
            'correction_sort' => $query['sort'],
            'correction_direction' => $query['direction'],
            'correction_size' => $query['size'],
            'correction_page' => $history['page'],
        ], static fn ($value): bool => $value !== ''),
        'pagination' => [
            'enabled' => !$loading && $history['total'] > 0,
            'totalRecords' => $history['total'],
            'currentPage' => $history['page'],
            'pageSize' => $query['size'],
            'pageSizeOptions' => [5, 10, 25, 50],
        ],
    ]);
}

function renderDoctorCorrectionDetail(array $row, string $id): string
{
    $documents = '';
    foreach (($row['supporting_documents'] ?? []) as $slot => $file) {
        $documents .= '<li class="doctor-doc-list__item">'
            . '<span class="doctor-doc-list__icon" aria-hidden="true"><i data-lucide="file-text"></i></span>'
            . '<div class="doctor-doc-list__body">'
            . '<a href="/doctor/profile-media.php?kind=evidence&amp;request=' . rawurlencode($id)
            . '&amp;document=' . (int) $slot . '" class="doctor-link">Download document ' . ((int) $slot + 1) . '</a>'
            . '<span class="doctor-profile-muted">' . dashboardEscape((string) ($file['mime_type'] ?? '')) . ' · '
            . number_format((int) ($file['size_bytes'] ?? 0)) . ' bytes</span>'
            . '</div></li>';
    }

    ob_start();
    ?>
    <section id="correction-detail" tabindex="-1" class="doctor-correction-detail" aria-labelledby="correction-detail-title">
        <header class="doctor-section-head">
            <span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="file-search"></i></span>
            <div>
                <h3 id="correction-detail-title" class="doctor-section-head__title">Request details</h3>
                <p class="doctor-section-head__desc">Full snapshot of your submitted correction.</p>
            </div>
        </header>
        <div class="doctor-info-grid">
            <div class="doctor-info-card">
                <span class="doctor-info-card__label">Requested field</span>
                <span class="doctor-info-card__value"><?= dashboardEscape(DOCTOR_CORRECTION_FIELDS[$row['field_name']] ?? $row['field_name']) ?></span>
            </div>
            <div class="doctor-info-card">
                <span class="doctor-info-card__label">Status</span>
                <div class="doctor-info-card__value"><?= doctorCorrectionStatus($row['status']) ?></div>
            </div>
            <div class="doctor-info-card">
                <span class="doctor-info-card__label">Submitted</span>
                <span class="doctor-info-card__value"><?= doctorCorrectionDate($row['created_at']) ?></span>
            </div>
            <div class="doctor-info-card">
                <span class="doctor-info-card__label">Reviewed</span>
                <span class="doctor-info-card__value"><?= doctorCorrectionDate($row['reviewed_at']) ?></span>
            </div>
            <div class="doctor-info-card doctor-info-card--wide">
                <span class="doctor-info-card__label">Current value at submission</span>
                <div class="doctor-info-card__value"><?= doctorCorrectionValue($row['current_value']) ?></div>
            </div>
            <div class="doctor-info-card doctor-info-card--wide">
                <span class="doctor-info-card__label">Proposed value</span>
                <div class="doctor-info-card__value"><?= doctorCorrectionValue($row['proposed_value']) ?></div>
            </div>
            <div class="doctor-info-card doctor-info-card--wide">
                <span class="doctor-info-card__label">Reason</span>
                <div class="doctor-info-card__value doctor-info-card__value--prose"><?= doctorProfileText($row['reason']) ?></div>
            </div>
        </div>
        <?php if ($documents !== ''): ?>
            <div class="doctor-doc-list">
                <h4 class="doctor-doc-list__heading">Supporting documents</h4>
                <ul><?= $documents ?></ul>
            </div>
        <?php endif; ?>
        <a href="/doctor/profile.php?history=1#correction-requests" class="doctor-link doctor-link--back">
            <i data-lucide="arrow-left" aria-hidden="true"></i>
            Back to request history
        </a>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean(), 'doctor-profile-card--correction-detail');
}

function renderDoctorCorrectionForm(?array $form): string
{
    $field = $form['field'] ?? null;
    $draft = $form['draft'] ?? null;
    $message = $form['message'] ?? '';
    $confirmation = $form['confirmation'] ?? null;
    $proposalError = $form['errors']['proposal'] ?? '';
    $reasonError = $form['errors']['reason'] ?? '';
    ob_start();
    ?>
    <section id="correction-form" tabindex="-1" class="doctor-correction-form" aria-labelledby="correction-form-title">
        <header class="doctor-section-head">
            <span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="edit-3"></i></span>
            <div>
                <h3 id="correction-form-title" class="doctor-section-head__title">
                    <?= $confirmation === null ? 'Request a correction' : 'Confirm your request' ?>
                </h3>
                <p class="doctor-section-head__desc">
                    <?= $confirmation === null
                        ? 'Propose a new value and give a reason for the change.'
                        : 'Review your proposed change before submitting to an administrator.' ?>
                </p>
            </div>
        </header>

        <div class="doctor-correction-form__body">
            <?php if ($message !== ''): ?>
                <p class="doctor-profile-error" role="alert"><?= dashboardEscape($message) ?></p>
            <?php endif; ?>

            <?php if ($field === null): ?>
                <form method="get" action="/doctor/profile.php#correction-form" class="doctor-form">
                    <div class="doctor-field">
                        <label for="correction-field" class="doctor-field__label">
                            <i data-lucide="list" aria-hidden="true"></i>
                            Which field needs correction?
                        </label>
                        <select id="correction-field" name="correction_field" required class="doctor-select">
                            <option value="">Select a field…</option>
                            <?php foreach (DOCTOR_CORRECTION_FIELDS as $key => $label): ?>
                                <option value="<?= $key ?>"><?= dashboardEscape($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="doctor-form__actions">
                        <?= renderButton(['type' => 'submit', 'text' => 'Continue', 'variant' => 'primary']) ?>
                    </div>
                </form>
            <?php else: ?>
                <div class="doctor-correction-pill-row">
                    <div class="doctor-correction-field-pill">
                        <span class="doctor-correction-field-pill__label">Editing</span>
                        <span class="doctor-correction-field-pill__value"><?= dashboardEscape(DOCTOR_CORRECTION_FIELDS[$field]) ?></span>
                    </div>
                    <?php if ($confirmation === null): ?>
                        <a href="/doctor/profile.php#correction-form" class="doctor-link doctor-link--compact">
                            <i data-lucide="repeat" aria-hidden="true"></i>
                            Change field
                        </a>
                    <?php endif; ?>
                </div>

                <div class="doctor-correction-snapshot">
                    <span class="doctor-correction-snapshot__label">Current saved value</span>
                    <div class="doctor-correction-snapshot__value"><?= doctorCorrectionValue($form['current']) ?></div>
                </div>

                <form method="post" action="/doctor/profile.php?correction=1#correction-form" class="doctor-form doctor-form--correction"
                      <?= $confirmation !== null ? 'data-doctor-correction-confirm' : '' ?>>
                    <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                    <input type="hidden" name="correction_ticket" value="<?= dashboardEscape($form['ticket']) ?>">

                    <?php if ($confirmation !== null): ?>
                        <div class="doctor-correction-snapshot doctor-correction-snapshot--proposed">
                            <span class="doctor-correction-snapshot__label">Proposed value</span>
                            <div class="doctor-correction-snapshot__value"><?= doctorCorrectionValue($confirmation['proposed']) ?></div>
                            <span class="doctor-correction-snapshot__label">Reason</span>
                            <p class="doctor-correction-snapshot__reason"><?= doctorProfileText($draft['reason']) ?></p>
                        </div>
                    <?php elseif ($field === 'qualifications'): ?>
                        <fieldset class="doctor-correction-qualifications" aria-describedby="correction-proposal-hint<?= $proposalError !== '' ? ' correction-proposal-error' : '' ?>">
                            <legend class="doctor-field__label">
                                <i data-lucide="graduation-cap" aria-hidden="true"></i>
                                Proposed qualifications
                            </legend>
                            <p class="doctor-field__hint" id="correction-proposal-hint">Enter the full replacement list. Leave both fields blank to omit a row.</p>
                            <?php foreach ($draft['proposal'] ?: [['title' => '', 'institution' => '']] as $index => $item): ?>
                                <div class="doctor-correction-qualification">
                                    <?php foreach (['title' => 'Qualification title', 'institution' => 'Institution'] as $key => $label): ?>
                                        <div class="doctor-field">
                                            <label for="qualification-<?= $index ?>-<?= $key ?>" class="doctor-field__label"><?= $label ?> <?= $index + 1 ?></label>
                                            <input id="qualification-<?= $index ?>-<?= $key ?>" name="qualifications[<?= $index ?>][<?= $key ?>]"
                                                   value="<?= dashboardEscape($item[$key]) ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php else: ?>
                        <?php $proposalAttributes = $proposalError === '' ? '' : ' aria-invalid="true" aria-describedby="correction-proposal-error"'; ?>
                        <div class="doctor-field">
                            <label for="correction-proposal" class="doctor-field__label">
                                <i data-lucide="edit" aria-hidden="true"></i>
                                Proposed value
                            </label>
                            <?php if ($field === 'specialisations'): ?>
                                <p class="doctor-field__hint" id="correction-proposal-hint">Enter the full replacement list, one per line. Leave blank to propose clearing the list.</p>
                                <textarea id="correction-proposal" name="proposed" rows="4" aria-describedby="correction-proposal-hint<?= $proposalError !== '' ? ' correction-proposal-error' : '' ?>"<?= $proposalError !== '' ? ' aria-invalid="true"' : '' ?>><?= dashboardEscape($draft['proposal']) ?></textarea>
                            <?php else: ?>
                                <input id="correction-proposal" name="proposed" value="<?= dashboardEscape($draft['proposal']) ?>"<?= $proposalAttributes ?>>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($proposalError !== ''): ?>
                        <p class="doctor-profile-error" id="correction-proposal-error" role="alert"><?= dashboardEscape($proposalError) ?></p>
                    <?php endif; ?>

                    <?php if ($confirmation === null): ?>
                        <div class="doctor-field">
                            <label for="correction-reason" class="doctor-field__label">
                                <i data-lucide="message-circle" aria-hidden="true"></i>
                                Reason for the correction
                            </label>
                            <textarea id="correction-reason" name="reason" rows="3" placeholder="Explain briefly why this change is needed…"<?= $reasonError !== '' ? ' aria-invalid="true" aria-describedby="correction-reason-error"' : '' ?>><?= dashboardEscape($draft['reason']) ?></textarea>
                            <?php if ($reasonError !== ''): ?>
                                <p class="doctor-profile-error" id="correction-reason-error" role="alert"><?= dashboardEscape($reasonError) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="doctor-form__actions doctor-form__actions--correction">
                        <?php if ($confirmation !== null): ?>
                            <input type="hidden" name="stage" value="confirm">
                            <?= renderButton(['type' => 'submit', 'text' => 'Submit request', 'variant' => 'primary', 'size' => 'large']) ?>
                            <?= renderButton(['type' => 'submit', 'name' => 'revise', 'value' => '1', 'text' => 'Edit draft', 'variant' => 'outline']) ?>
                            <p role="status" class="doctor-form__status" data-correction-save-status></p>
                        <?php else: ?>
                            <?= renderButton(['type' => 'submit', 'name' => 'stage', 'value' => 'preview', 'text' => 'Review request', 'variant' => 'primary', 'size' => 'large']) ?>
                            <?php if ($field === 'qualifications'): ?>
                                <?= renderButton(['type' => 'submit', 'name' => 'stage', 'value' => 'add', 'text' => 'Add row', 'variant' => 'outline']) ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <a href="/doctor/profile.php#correction-requests" class="doctor-link doctor-link--cancel">Cancel</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean(), 'doctor-profile-card--correction-form');
}

function renderDoctorCorrections(?array $form, string $history, string $detail, ?string $notice): string
{
    return '<div class="doctor-corrections">'
        . '<header class="doctor-section-head">'
        . '<span class="doctor-section-head__icon" aria-hidden="true"><i data-lucide="message-square-warning"></i></span>'
        . '<div><h2 id="correction-heading" class="doctor-section-head__title">Profile corrections</h2>'
        . '<p class="doctor-section-head__desc">Request an administrator review of a saved profile value.</p></div>'
        . '</header>'
        . ($notice === null ? '' : '<div role="status" class="doctor-toast doctor-toast--success"><i data-lucide="check-circle-2" aria-hidden="true"></i><span>' . dashboardEscape($notice) . '</span></div>')
        . $detail
        . renderDoctorCorrectionForm($form)
        . $history
        . '</div>';
}

/**
 * Render correction history INLINE (server-side).
 * No async fetch — table appears immediately on tab open.
 */
function renderDoctorCorrectionHistory(DoctorProfileService $service, string $doctorId, array $input): string
{
    $query = doctorCorrectionQuery($input);

    try {
        $history = $service->correctionHistory($doctorId, $query);
        return '<div class="doctor-correction-history">' . renderDoctorCorrectionTable($query, $history) . '</div>';
    } catch (SupabaseException) {
        return doctorProfileCard(
            '<div class="doctor-state">'
            . '<span class="doctor-state__icon" aria-hidden="true"><i data-lucide="alert-triangle"></i></span>'
            . '<p class="doctor-state__title" role="alert">Could not load correction requests</p>'
            . '<p class="doctor-state__desc">Please try again in a moment.</p>'
            . '<a href="/doctor/profile.php#correction-requests" class="doctor-link">Retry</a>'
            . '</div>',
            'doctor-profile-card--state'
        );
    }
}

function renderDoctorCorrectionSelected(DoctorProfileService $service, string $doctorId, array $input): string
{
    if (!array_key_exists('request', $input)) {
        return '';
    }
    $id = $input['request'];
    $message = 'This correction request is unavailable.';
    try {
        if (is_string($id) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id)) {
            $row = $service->correctionDetail($doctorId, $id);
            if ($row !== null) {
                return renderDoctorCorrectionDetail($row, $id);
            }
        }
        http_response_code(404);
    } catch (SupabaseException) {
        http_response_code(503);
        $message = 'Request details could not be loaded. Try again.';
    }
    return '<section id="correction-detail" tabindex="-1" aria-label="Correction request details">'
        . doctorProfileState('Request details unavailable', $message, icon: 'alert-triangle')
        . '<a href="/doctor/profile.php?history=1#correction-requests" class="doctor-link doctor-link--back">'
        . '<i data-lucide="arrow-left" aria-hidden="true"></i> Back to request history</a></section>';
}

