<?php

declare(strict_types=1);

const DOCTOR_PROFILE_EDIT_FIELDS = [
    'full_name',
    'registration_number',
    'designation',
    'specialisations',
    'qualifications',
    'contact_number',
    'languages',
    'biography',
];

function doctorProfileFormValues(array $profile): array
{
    return [
        'full_name' => (string) $profile['full_name'],
        'registration_number' => (string) $profile['registration_number'],
        'designation' => (string) $profile['designation'],
        'specialisations' => implode("\n", $profile['specialisations']),

        'qualifications' => array_values(array_map(
            static fn (array $item): array => [
                'title' => (string) $item['title'],
                'institution' => (string) $item['institution'],
            ],
            $profile['qualifications']
        )),

        'contact_number' => (string) $profile['contact_number'],
        'languages' => implode("\n", $profile['languages']),
        'biography' => (string) $profile['biography'],
    ];
}

function doctorProfileOpenEdit(array $profile): string
{
    $ticket = bin2hex(random_bytes(24));

    $_SESSION['doctor_profile_edits'] = array_slice(
        $_SESSION['doctor_profile_edits'] ?? [],
        -9,
        null,
        true
    );

    $_SESSION['doctor_profile_edits'][$ticket] = [
        'version' => $profile['version'],
        'values' => doctorProfileFormValues($profile),
        'fields' => array_intersect_key(
            $profile,
            array_flip(DOCTOR_PROFILE_EDIT_FIELDS)
        ),
    ];

    return $ticket;
}

function doctorProfileValidateEdit(array $input, array $snapshot): array
{
    $values = $snapshot['values'];
    $errors = [];
    $changes = [];

    $hasText = static fn (string $value): bool =>
        trim($value) !== ''
        && preg_match('//u', $value) === 1
        && !str_contains($value, "\0");

    foreach (DOCTOR_PROFILE_EDIT_FIELDS as $field) {

        // Reject edit tickets created before the form update.
        if (!array_key_exists($field, $snapshot['values'])
            || !array_key_exists($field, $snapshot['fields'])) {
            $errors[$field] = 'This edit form has expired. Open Edit profile again.';
            continue;
        }

        // Qualifications validation
        if ($field === 'qualifications') {

            $items = $input['qualifications'] ?? null;

            if (!is_array($items)) {
                $errors[$field] = 'Enter valid qualification rows.';
                continue;
            }

            $qualifications = [];
            $keys = [];
            $invalid = false;

            foreach ($items as $item) {

                if (!is_array($item)
                    || !is_string($item['title'] ?? null)
                    || !is_string($item['institution'] ?? null)) {

                    $errors[$field] = 'Enter valid qualification details.';
                    $invalid = true;
                    break;
                }

                $title = trim($item['title']);
                $institution = trim($item['institution']);

                $qualifications[] = [
                    'title' => $title,
                    'institution' => $institution,
                ];
            }

            if ($invalid) {
                continue;
            }

            $values[$field] = $qualifications;

            $qualifications = array_values(array_filter(
                $qualifications,
                static fn (array $item): bool =>
                    $item['title'] !== ''
                    || $item['institution'] !== ''
            ));

            foreach ($qualifications as $item) {

                if (!$hasText($item['title'])
                    || !$hasText($item['institution'])) {

                    $errors[$field] =
                        'Enter both a title and an institution for each qualification.';

                    break;
                }

                $keys[] = serialize($item);
            }

            if (count($keys) !== count(array_unique($keys))) {
                $errors[$field] = 'Enter each qualification only once.';
            }

            if (isset($errors[$field])) {
                continue;
            }

            $current = array_values(array_map(
                static fn (array $item): array => [
                    'title' => $item['title'],
                    'institution' => $item['institution'],
                ],
                $snapshot['fields'][$field]
            ));

            if ($qualifications !== $current) {
                $changes[$field] = $qualifications;
            }

            continue;
        }

        // Text field validation
        if (!is_string($input[$field] ?? null)) {
            $errors[$field] = 'Enter a valid text value.';
            continue;
        }

        $value = str_replace(
            ["\r\n", "\r"],
            "\n",
            $input[$field]
        );

        $values[$field] = $value;

        if ($value === str_replace(
            ["\r\n", "\r"],
            "\n",
            $snapshot['values'][$field]
        )) {
            continue;
        }

        if (!preg_match('//u', $value)
            || str_contains($value, "\0")) {

            $errors[$field] =
                'Remove unsupported characters and try again.';

            continue;
        }

        // Required professional fields
        if (in_array($field, [
            'full_name',
            'registration_number',
            'designation',
        ], true)) {

            if (!$hasText($value)) {
                $errors[$field] = 'This field is required.';
                continue;
            }

            $normalized = trim($value);

        // Languages and specialisations validation
        } elseif (in_array($field, [
            'languages',
            'specialisations',
        ], true)) {

            $items = array_values(array_filter(
                array_map('trim', explode("\n", $value)),
                static fn (string $item): bool => $item !== ''
            ));

            $keys = array_map(
                static fn (string $item): string =>
                    function_exists('mb_strtolower')
                        ? mb_strtolower($item, 'UTF-8')
                        : strtolower($item),
                $items
            );

            if (count($keys) !== count(array_unique($keys))) {

                $errors[$field] = $field === 'languages'
                    ? 'Enter each language only once.'
                    : 'Enter each specialisation only once.';

                continue;
            }

            if (array_filter($items, $hasText) !== $items) {
                $errors[$field] = 'Enter valid text values.';
                continue;
            }

            $normalized = $items;

        // Contact number and biography
        } else {

            $normalized = $value === '' ? null : $value;
        }

        // Only send changed fields to the database
        if ($normalized !== $snapshot['fields'][$field]) {
            $changes[$field] = $normalized;
        }
    }

    return [$values, $errors, $changes];
}
