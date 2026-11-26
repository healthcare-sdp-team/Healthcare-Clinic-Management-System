<?php

declare(strict_types=1);

require_once __DIR__ . '/doctor-media-gateway.php';

const DOCTOR_CORRECTION_FIELDS = [
    'full_name' => 'Full name',
    'registration_number' => 'Medical registration number',
    'designation' => 'Professional designation',
    'specialisations' => 'Specialisations',
    'qualifications' => 'Qualifications',
];

const DOCTOR_CORRECTION_STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

function doctorCorrectionQuery(array $input): array
{
    $status = $input['correction_status'] ?? '';
    $sort = $input['correction_sort'] ?? '';
    $size = filter_var($input['correction_size'] ?? 10, FILTER_VALIDATE_INT);
    $page = filter_var($input['correction_page'] ?? 1, FILTER_VALIDATE_INT);
    return [
        'status' => is_string($status) && isset(DOCTOR_CORRECTION_STATUSES[$status]) ? $status : '',
        'search' => is_string($input['correction_search'] ?? null) ? trim($input['correction_search']) : '',
        'sort' => in_array($sort, ['field_name', 'status', 'created_at', 'reviewed_at'], true) ? $sort : 'created_at',
        'direction' => ($input['correction_direction'] ?? '') === 'asc' ? 'asc' : 'desc',
        'size' => in_array($size, [5, 10, 25, 50], true) ? $size : 10,
        'page' => $page > 0 && $page <= intdiv(PHP_INT_MAX, 50) ? $page : 1,
    ];
}

function doctorCorrectionText(mixed $value): string
{
    return is_string($value) ? $value : '';
}

function doctorCorrectionDraft(string $field, array $input): array
{
    $reason = doctorCorrectionText($input['reason'] ?? null);
    $proposal = doctorCorrectionText($input['proposed'] ?? null);
    if ($field === 'qualifications') {
        $proposal = [];
        foreach (is_array($input['qualifications'] ?? null) ? $input['qualifications'] : [] as $item) {
            $proposal[] = [
                'title' => doctorCorrectionText($item['title'] ?? null),
                'institution' => doctorCorrectionText($item['institution'] ?? null),
            ];
        }
    }
    return ['proposal' => $proposal, 'reason' => $reason];
}

function doctorCorrectionValidate(string $field, array $draft, mixed $current): array
{
    $hasText = static fn (string $value): bool =>
        trim($value) !== '' && preg_match('//u', $value) === 1 && !str_contains($value, "\0");
    $errors = [];
    $proposed = $draft['proposal'];
    if (!$hasText($draft['reason'])) {
        $errors['reason'] = 'Enter a reason for this correction.';
    }

    if ($field === 'specialisations') {
        $proposed = array_values(array_filter(
            array_map('trim', explode("\n", str_replace(["\r\n", "\r"], "\n", $proposed))),
            static fn (string $item): bool => $item !== ''
        ));
        $keys = array_map(static fn (string $item): string =>
            function_exists('mb_strtolower') ? mb_strtolower($item, 'UTF-8') : strtolower($item), $proposed);
        if (count($keys) !== count(array_unique($keys)) || array_filter($proposed, $hasText) !== $proposed) {
            $errors['proposal'] = 'Enter each specialisation once using valid text.';
        }
    } elseif ($field === 'qualifications') {
        $proposed = array_values(array_filter($proposed, static fn (array $item): bool =>
            trim($item['title']) !== '' || trim($item['institution']) !== ''));
        $keys = [];
        foreach ($proposed as $item) {
            if (!$hasText($item['title']) || !$hasText($item['institution'])) {
                $errors['proposal'] = 'Enter both a title and an institution for each qualification.';
                break;
            }
            $keys[] = serialize($item);
        }
        if (count($keys) !== count(array_unique($keys))) {
            $errors['proposal'] = 'Enter each qualification only once.';
        }
        if (is_array($current)) {
            $current = array_map(static fn (array $item): array =>
                ['title' => $item['title'], 'institution' => $item['institution']], $current);
        }
    } elseif (!$hasText($proposed)) {
        $errors['proposal'] = 'Enter a proposed value.';
    }
    if (!isset($errors['proposal']) && $proposed === $current) {
        $errors['proposal'] = 'The proposed value must differ from the current saved value.';
    }
    return [$proposed, $errors];
}

function doctorCorrectionTicket(string $field, int $version): string
{
    $ticket = bin2hex(random_bytes(24));
    $_SESSION['doctor_correction_tickets'] = array_slice($_SESSION['doctor_correction_tickets'] ?? [], -9, null, true);
    $_SESSION['doctor_correction_tickets'][$ticket] = ['field' => $field, 'version' => $version];
    return $ticket;
}

function doctorCorrectionForm(DoctorProfileService $service, array $profile, string $accountId, bool $post, array $input): ?array
{
    if (!$post && !array_key_exists('correction_field', $input)) {
        return null;
    }
    $ticket = doctorCorrectionText($input['correction_ticket'] ?? null);
    $snapshot = $_SESSION['doctor_correction_tickets'][$ticket] ?? null;
    $field = $post ? ($snapshot['field'] ?? '') : doctorCorrectionText($input['correction_field'] ?? null);
    if (!isset(DOCTOR_CORRECTION_FIELDS[$field])) {
        http_response_code($post ? 409 : 422);
        return ['message' => $post ? 'This request form has expired or was already used.' : 'Select a supported correction field.'];
    }

    $stage = $post ? doctorCorrectionText($input['stage'] ?? null) : '';
    if ($stage === 'confirm' && ($input['revise'] ?? null) === '1') {
        $stage = 'revise';
    }
    $saved = $snapshot['confirmation'] ?? null;
    if (in_array($stage, ['confirm', 'revise'], true) && $saved === null) {
        http_response_code(409);
        return ['message' => 'Open a new correction form to review and confirm your request.'];
    }
    $draft = in_array($stage, ['confirm', 'revise'], true) ? $saved['draft'] : doctorCorrectionDraft($field, $input);
    $form = ['field' => $field, 'current' => $profile[$field], 'draft' => $draft, 'message' => '', 'errors' => []];
    $form['ticket'] = $post ? $ticket : doctorCorrectionTicket($field, $profile['version']);
    if (!$post) {
        return $form;
    }
    if ($profile['version'] !== $snapshot['version']) {
        http_response_code(409);
        $form['message'] = 'Your profile changed. Review the current saved value before continuing. Your draft is still here.';
        unset($_SESSION['doctor_correction_tickets'][$ticket]);
        $form['ticket'] = doctorCorrectionTicket($field, $profile['version']);
        return $form;
    }
    if ($stage === 'revise') {
        if (isset($snapshot['media_operation'])) {
            http_response_code(409);
            $form['confirmation'] = $saved;
            $form['message'] = 'Retry the evidence submission or check request history before starting a different draft.';
            return $form;
        }
        unset($_SESSION['doctor_correction_tickets'][$ticket]['confirmation']);
        return $form;
    }
    if ($stage === 'add' && $field === 'qualifications') {
        $form['draft']['proposal'][] = ['title' => '', 'institution' => ''];
        return $form;
    }
    if ($stage === 'preview') {
        [$proposed, $form['errors']] = doctorCorrectionValidate($field, $draft, $form['current']);
        if ($field === 'qualifications') {
            $items = $input['qualifications'] ?? null;
            if (!is_array($items) || array_filter($items, static fn ($item): bool =>
                !is_array($item) || !is_string($item['title'] ?? null) || !is_string($item['institution'] ?? null)) !== []) {
                $form['errors']['proposal'] = 'Enter valid qualification rows.';
            }
        } elseif (!is_string($input['proposed'] ?? null)) {
            $form['errors']['proposal'] = 'Enter a valid proposed value.';
        }
        if ($form['errors'] !== []) {
            http_response_code(422);
            return $form;
        }
        $saved = ['draft' => $draft, 'proposed' => $proposed];
        unset($_SESSION['doctor_correction_tickets'][$ticket]);
        $form['ticket'] = doctorCorrectionTicket($field, $profile['version']);
        $_SESSION['doctor_correction_tickets'][$form['ticket']]['confirmation'] = $saved;
        $form['confirmation'] = $saved;
        return $form;
    }
    if ($stage !== 'confirm') {
        http_response_code(422);
        $form['message'] = 'Review the request before submitting.';
        return $form;
    }

    $mediaOperation = $snapshot['media_operation'] ?? null;
    try {
        $files = DoctorMediaGateway::files($_FILES['media'] ?? [], 3, 10485760);
        if ($files !== [] || $mediaOperation !== null) {
            if (!DoctorMediaGateway::enabled(true)) {
                throw new SupabaseException('Evidence unavailable.', 503);
            }
            $token = $_SESSION['auth']['access'];
            if ($files === []) {
                // A retry without re-selected files must never create an evidence-free request.
                $result = DoctorMediaGateway::send($token, ['kind' => 'result', 'operation' => $mediaOperation]);
            } else {
                $mediaOperation ??= DoctorMediaGateway::operationId();
                $_SESSION['doctor_correction_tickets'][$ticket]['media_operation'] = $mediaOperation;
                try {
                    $result = DoctorMediaGateway::send($token, [
                        'kind' => 'correction', 'operation' => $mediaOperation, 'version' => $snapshot['version'],
                        'correction' => ['field' => $field, 'proposed' => $saved['proposed'], 'reason' => $draft['reason']],
                    ], $files);
                } catch (SupabaseException $error) {
                    if ($error->getCode() !== 503) throw $error;
                    $result = DoctorMediaGateway::send($token, ['kind' => 'result', 'operation' => $mediaOperation]);
                }
            }
            if (($result['state'] ?? '') !== 'committed') {
                throw new SupabaseException('Evidence submission could not be confirmed.', 503);
            }
        } else {
            $service->submitCorrection($field, $saved['proposed'], $draft['reason'], $snapshot['version']);
        }
        unset($_SESSION['doctor_correction_tickets'][$ticket]);
        $_SESSION['doctor_correction_notice'] = 'Correction request submitted. Its status is Pending.';
        authRedirect('/doctor/profile.php?history=1#correction-requests');
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        $form['confirmation'] = $saved;
        $form['message'] = $error->getMessage();
        return $form;
    } catch (SupabaseException $error) {
        if ($mediaOperation !== null || !empty($_FILES['media']['name'][0])) {
            http_response_code(in_array($error->getCode(), [403, 409, 422], true) ? $error->getCode() : 503);
            $form['confirmation'] = $saved;
            $form['message'] = match ($error->getCode()) {
                422 => 'Evidence was rejected. Check the selected files before retrying or start a new request.',
                409 => 'A conflicting request or profile version was found. Check request history before retrying.',
                default => 'Evidence submission could not be confirmed. Check history or retry with the same files.',
            };
            return $form;
        }
        [$status, $message] = match ($error->apiCode) {
            '23505' => [409, 'A pending request already exists for this field. Check your request history.'],
            '40001' => [409, 'Your profile changed before submission. Review the current saved value and confirm again.'],
            '22023', '23514' => [422, 'Check the proposed value and reason, then review the request again.'],
            '42501' => [403, 'This correction request could not be authorised.'],
            default => [503, 'Submission could not be confirmed. Your draft is still here. Check your history before retrying.'],
        };
        http_response_code($status);
        $form['message'] = $message;
        unset($_SESSION['doctor_correction_tickets'][$ticket]['confirmation']);
        if ($error->apiCode === '40001') {
            try {
                $latest = $service->profile($accountId);
                if ($latest !== null) {
                    $form['current'] = $latest[$field];
                    unset($_SESSION['doctor_correction_tickets'][$ticket]);
                    $form['ticket'] = doctorCorrectionTicket($field, $latest['version']);
                }
            } catch (SupabaseException) {
                $form['message'] = 'Your profile changed before submission. Try again to load the current saved value.';
            }
        }
        return $form;
    }
}
