<?php

declare(strict_types=1);

function doctorCorrectionValue(mixed $value): string
{
    if (!is_array($value)) {
        return doctorProfileText(is_string($value) ? $value : null);
    }
    if ($value === []) {
        return 'None';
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
    ]);
}

function doctorCorrectionDate(?string $date): string
{
    if ($date === null) {
        return '—';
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
        'emptyState' => ['title' => 'No correction requests', 'description' => 'Submitted requests will appear here.'],
        'noMatchState' => ['title' => 'No matching requests', 'description' => 'Change the search or status filter to see more requests.'],
        'columns' => [
            ['key' => 'field_name', 'label' => 'Requested field', 'sortable' => true,
                'render' => static fn (string $field): string => dashboardEscape(DOCTOR_CORRECTION_FIELDS[$field] ?? $field)],
            ['key' => 'current_value', 'label' => 'Current value snapshot', 'render' => $snapshot],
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

function renderDoctorCorrectionDetail(array $row): string
{
    return doctorProfileCard(
        '<section id="correction-detail" tabindex="-1" aria-labelledby="correction-detail-title" class="doctor-profile-editor">'
        . '<h3 id="correction-detail-title" class="type-card">Correction request details</h3>'
        . '<dl class="doctor-profile-fields">'
        . '<div><dt>Requested field</dt><dd>' . dashboardEscape(DOCTOR_CORRECTION_FIELDS[$row['field_name']] ?? $row['field_name']) . '</dd></div>'
        . '<div><dt>Status</dt><dd>' . doctorCorrectionStatus($row['status']) . '</dd></div>'
        . '<div><dt>Submitted</dt><dd>' . doctorCorrectionDate($row['created_at']) . '</dd></div>'
        . '<div><dt>Reviewed</dt><dd>' . doctorCorrectionDate($row['reviewed_at']) . '</dd></div>'
        . '<div><dt>Current value at submission</dt><dd>' . doctorCorrectionValue($row['current_value']) . '</dd></div>'
        . '<div><dt>Proposed value</dt><dd>' . doctorCorrectionValue($row['proposed_value']) . '</dd></div>'
        . '<div class="doctor-profile-field-wide"><dt>Reason</dt><dd class="doctor-profile-biography">'
        . doctorProfileText($row['reason']) . '</dd></div></dl>'
        . '<a href="/doctor/profile.php?history=1#correction-requests">Back to request history</a></section>'
    );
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
    <section id="correction-form" tabindex="-1" class="doctor-profile-editor" aria-labelledby="correction-form-title">
        <h3 id="correction-form-title" class="type-card"><?= $confirmation === null ? 'Request a correction' : 'Confirm your request' ?></h3>
        <?php if ($message !== ''): ?>
            <p class="doctor-profile-error" role="alert"><?= dashboardEscape($message) ?></p>
        <?php endif; ?>
        <?php if ($field === null): ?>
            <form method="get" action="/doctor/profile.php#correction-form" class="doctor-correction-form">
                <div class="doctor-profile-edit-field">
                    <label for="correction-field">Field to correct</label>
                    <select id="correction-field" name="correction_field" required>
                        <option value="">Select a field</option>
                        <?php foreach (DOCTOR_CORRECTION_FIELDS as $key => $label): ?>
                            <option value="<?= $key ?>"><?= dashboardEscape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="doctor-profile-edit-actions">
                    <?= renderButton(['type' => 'submit', 'text' => 'Continue', 'variant' => 'outline']) ?>
                </div>
            </form>
        <?php else: ?>
            <p><strong><?= dashboardEscape(DOCTOR_CORRECTION_FIELDS[$field]) ?></strong>
                <?php if ($confirmation === null): ?>
                    · <a href="/doctor/profile.php#correction-form">Change field</a>
                <?php endif; ?>
            </p>
            <div class="doctor-correction-snapshot">
                <p><strong>Current saved value</strong></p>
                <div><?= doctorCorrectionValue($form['current']) ?></div>
            </div>
            <form method="post" action="/doctor/profile.php?correction=1#correction-form" class="doctor-correction-form"
                  <?= $confirmation !== null ? 'data-doctor-correction-confirm' : '' ?>>
                <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                <input type="hidden" name="correction_ticket" value="<?= dashboardEscape($form['ticket']) ?>">
                <?php if ($confirmation !== null): ?>
                    <div class="doctor-correction-snapshot">
                        <p><strong>Proposed value</strong></p>
                        <div><?= doctorCorrectionValue($confirmation['proposed']) ?></div>
                        <p><strong>Reason</strong></p>
                        <p class="doctor-profile-biography"><?= doctorProfileText($draft['reason']) ?></p>
                    </div>
                <?php elseif ($field === 'qualifications'): ?>
                    <fieldset class="doctor-correction-qualifications" aria-describedby="correction-proposal-hint<?= $proposalError !== '' ? ' correction-proposal-error' : '' ?>">
                        <legend>Proposed qualifications</legend>
                        <p class="doctor-profile-muted" id="correction-proposal-hint">Enter the full replacement list. Leave both fields blank to omit a row.</p>
                        <?php foreach ($draft['proposal'] ?: [['title' => '', 'institution' => '']] as $index => $item): ?>
                            <div class="doctor-correction-qualification">
                                <?php foreach (['title' => 'Qualification title', 'institution' => 'Institution'] as $key => $label): ?>
                                    <div class="doctor-profile-edit-field">
                                        <label for="qualification-<?= $index ?>-<?= $key ?>"><?= $label ?> <?= $index + 1 ?></label>
                                        <input id="qualification-<?= $index ?>-<?= $key ?>" name="qualifications[<?= $index ?>][<?= $key ?>]"
                                               value="<?= dashboardEscape($item[$key]) ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php else: ?>
                    <?php $proposalAttributes = $proposalError === '' ? '' : ' aria-invalid="true" aria-describedby="correction-proposal-error"'; ?>
                    <div class="doctor-profile-edit-field">
                        <label for="correction-proposal">Proposed value</label>
                        <?php if ($field === 'specialisations'): ?>
                            <p class="doctor-profile-muted" id="correction-proposal-hint">Enter the full replacement list, one specialisation per line. Leave blank to propose clearing the list.</p>
                            <textarea id="correction-proposal" name="proposed" rows="4" aria-describedby="correction-proposal-hint<?= $proposalError !== '' ? ' correction-proposal-error' : '' ?>"<?= $proposalError !== '' ? ' aria-invalid="true"' : '' ?>>
<?= dashboardEscape($draft['proposal']) ?></textarea>
                        <?php else: ?>
                            <input id="correction-proposal" name="proposed" value="<?= dashboardEscape($draft['proposal']) ?>"<?= $proposalAttributes ?>>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($proposalError !== ''): ?>
                    <p class="doctor-profile-error" id="correction-proposal-error"><?= dashboardEscape($proposalError) ?></p>
                <?php endif; ?>
                <?php if ($confirmation === null): ?>
                    <div class="doctor-profile-edit-field">
                        <label for="correction-reason">Reason for the correction (required)</label>
                        <textarea id="correction-reason" name="reason" rows="3"<?= $reasonError !== '' ? ' aria-invalid="true" aria-describedby="correction-reason-error"' : '' ?>>
<?= dashboardEscape($draft['reason']) ?></textarea>
                        <?php if ($reasonError !== ''): ?>
                            <p class="doctor-profile-error" id="correction-reason-error"><?= dashboardEscape($reasonError) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="doctor-profile-edit-actions">
                    <?php if ($confirmation !== null): ?>
                        <input type="hidden" name="stage" value="confirm">
                        <?= renderButton(['type' => 'submit', 'text' => 'Submit request', 'variant' => 'primary']) ?>
                        <?= renderButton(['type' => 'submit', 'name' => 'revise', 'value' => '1', 'text' => 'Edit draft', 'variant' => 'outline']) ?>
                        <p role="status" data-correction-save-status></p>
                    <?php else: ?>
                        <?= renderButton(['type' => 'submit', 'name' => 'stage', 'value' => 'preview', 'text' => 'Review request', 'variant' => 'primary']) ?>
                        <?php if ($field === 'qualifications'): ?>
                            <?= renderButton(['type' => 'submit', 'name' => 'stage', 'value' => 'add', 'text' => 'Add qualification', 'variant' => 'outline']) ?>
                        <?php endif; ?>
                    <?php endif; ?>
                    <a href="/doctor/profile.php#correction-requests">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </section>
    <?php
    return doctorProfileCard(ob_get_clean());
}

function renderDoctorCorrections(?array $form, string $history, string $detail, ?string $notice): string
{
    return '<section id="correction-requests" class="doctor-corrections" tabindex="-1" aria-labelledby="correction-heading">'
        . '<h2 id="correction-heading" class="type-section">Profile correction requests</h2>'
        . '<p class="doctor-profile-muted">Request an administrator review of a saved profile value.</p>'
        . ($notice === null ? '' : '<p role="status" class="doctor-profile-notice">' . dashboardEscape($notice) . '</p>')
        . $detail . renderDoctorCorrectionForm($form) . renderDoctorMediaPreview(false) . $history . '</section>';
}

function renderDoctorCorrectionHistory(DoctorProfileService $service, string $doctorId, array $input): string
{
    $query = doctorCorrectionQuery($input);
    $fallback = '/doctor/profile.php?history=1#correction-requests';
    $error = doctorProfileCard(
        '<div class="doctor-profile-state"><p role="alert">Could not load correction requests.</p>'
        . '<a href="' . $fallback . '">Try again</a></div>'
    );
    if (($input['history'] ?? null) === '1') {
        try {
            return renderDoctorCorrectionTable($query, $service->correctionHistory($doctorId, $query));
        } catch (SupabaseException) {
            return $error;
        }
    }
    return '<p class="doctor-profile-sr-only" role="status" data-correction-history-status></p>'
        . '<div data-doctor-correction-history aria-busy="false">'
        . '<a href="' . $fallback . '" data-correction-history-fallback>Load request history</a>'
        . '<div hidden data-correction-history-loading>'
        . renderDoctorCorrectionTable($query, ['rows' => [], 'total' => 0, 'page' => 1], true) . '</div></div>'
        . '<template data-correction-history-error>' . $error . '</template>';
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
                return renderDoctorCorrectionDetail($row);
            }
        }
        http_response_code(404);
    } catch (SupabaseException) {
        http_response_code(503);
        $message = 'Request details could not be loaded. Try again.';
    }
    return '<section id="correction-detail" tabindex="-1" aria-label="Correction request details">'
        . doctorProfileState('Request details unavailable', $message)
        . ' <a href="/doctor/profile.php?history=1#correction-requests">Back to request history</a></section>';
}
