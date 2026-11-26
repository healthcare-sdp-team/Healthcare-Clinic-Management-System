<?php

declare(strict_types=1);

const DOCTOR_PROFILE_EDIT_FIELDS = ['contact_number', 'languages', 'biography'];

function doctorProfileFormValues(array $profile): array
{
    return [
        'contact_number' => (string) $profile['contact_number'],
        'languages' => implode("\n", $profile['languages']),
        'biography' => (string) $profile['biography'],
    ];
}

function doctorProfileOpenEdit(array $profile): string
{
    $ticket = bin2hex(random_bytes(24));
    $_SESSION['doctor_profile_edits'] = array_slice($_SESSION['doctor_profile_edits'] ?? [], -9, null, true);
    $_SESSION['doctor_profile_edits'][$ticket] = [
        'version' => $profile['version'],
        'values' => doctorProfileFormValues($profile),
        'fields' => array_intersect_key($profile, array_flip(DOCTOR_PROFILE_EDIT_FIELDS)),
    ];
    return $ticket;
}

function doctorProfileValidateEdit(array $input, array $snapshot): array
{
    $values = $snapshot['values'];
    $errors = [];
    $changes = [];
    foreach (DOCTOR_PROFILE_EDIT_FIELDS as $field) {
        if (!is_string($input[$field] ?? null)) {
            $errors[$field] = 'Enter a valid text value.';
            continue;
        }
        $value = str_replace(["\r\n", "\r"], "\n", $input[$field]);
        $values[$field] = $value;
        if ($value === str_replace(["\r\n", "\r"], "\n", $snapshot['values'][$field])) {
            continue;
        }
        if (!preg_match('//u', $value) || str_contains($value, "\0")) {
            $errors[$field] = 'Remove unsupported characters and try again.';
            continue;
        }
        if ($field === 'languages') {
            $languages = array_values(array_filter(
                array_map('trim', explode("\n", $value)),
                static fn (string $language): bool => $language !== ''
            ));
            $keys = array_map(function (string $language): string {
                return function_exists('mb_strtolower') ? mb_strtolower($language, 'UTF-8') : strtolower($language);
            }, $languages);
            if (count($keys) !== count(array_unique($keys))) {
                $errors[$field] = 'Enter each language only once.';
                continue;
            }
            $normalized = $languages;
        } else {
            $normalized = $value === '' ? null : $value;
        }
        if ($normalized !== $snapshot['fields'][$field]) {
            $changes[$field] = $normalized;
        }
    }
    return [$values, $errors, $changes];
}
