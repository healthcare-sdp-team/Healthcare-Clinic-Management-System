<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';
require_once __DIR__ . '/../../app/services/doctor-profile-form.php';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/views/doctor/profile.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$fragment = ($_GET['clinics'] ?? null) === 'fragment';

if (
    !in_array($method, ['GET', 'POST'], true)
    || ($fragment && $method !== 'GET')
) {
    header('Allow: ' . ($fragment ? 'GET' : 'GET, POST'));
    http_response_code(405);
    exit;
}

$account = requireAccount('doctor', api: $fragment);

$post = $method === 'POST';

$editor = null;
$notice = null;
$changes = [];
$profile = null;


/* ==========================================================
   CSRF Protection
   ========================================================== */

if ($post) {
    AuthService::verifyCsrf();
}


/* ==========================================================
   Disable Legacy Correction Requests
   ========================================================== */

foreach (['correction', 'correction_field', 'history', 'request'] as $legacyParameter) {
    if (array_key_exists($legacyParameter, $_GET)) {
        http_response_code(410);
        exit('The correction request feature is no longer available. Use Edit profile to update your information.');
    }
}


/* ==========================================================
   Profile Edit Form Validation
   ========================================================== */

if ($post) {

    $ticket = is_string($_POST['edit_ticket'] ?? null)
        ? $_POST['edit_ticket']
        : '';

    $snapshot = $_SESSION['doctor_profile_edits'][$ticket] ?? null;

    if (
        $snapshot === null
        || array_diff(
            DOCTOR_PROFILE_EDIT_FIELDS,
            array_keys($snapshot['values'] ?? [])
        ) !== []
        || array_diff(
            DOCTOR_PROFILE_EDIT_FIELDS,
            array_keys($snapshot['fields'] ?? [])
        ) !== []
    ) {

        unset($_SESSION['doctor_profile_edits'][$ticket]);

        http_response_code(409);

        $notice = 'This edit form has already been used or has expired. Open Edit profile to start again.';

    } else {

        [$values, $errors, $changes] = doctorProfileValidateEdit(
            $_POST,
            $snapshot
        );

        $unexpected = array_diff(
            array_keys($_POST),
            [
                'csrf',
                'edit_ticket',
                ...DOCTOR_PROFILE_EDIT_FIELDS,
            ]
        );

        $editor = [
            'ticket' => $ticket,
            'values' => $values,
            'errors' => $errors,
            'message' => '',
            'latest' => [],
        ];

        if ($errors !== [] || $unexpected !== []) {

            http_response_code(422);

            $editor['message'] = $unexpected === []
                ? 'Check the highlighted fields and try again.'
                : 'The form contained an unsupported field. Review your changes and try again.';
        }
    }
}


/* ==========================================================
   Load Doctor Profile
   ========================================================== */

try {

    $service = new DoctorProfileService(
        SupabaseClient::fromEnvironment(),
        $_SESSION['auth']['access']
    );

    $profile = $service->profile($account['id']);


    /* ---------- Clinic Assignments Fragment ---------- */

    if ($fragment) {

        if ($profile === null) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: text/html; charset=UTF-8');

        echo renderDoctorAssignments(
            $service->assignments($profile['id'])
        );

        exit;
    }


    /* ---------- Profile Availability ---------- */

    $content = $profile === null
        ? doctorProfileState(
            'Profile unavailable',
            'No Doctor profile is linked to this account. Contact your administrator.'
        )
        : '';

} catch (SupabaseException) {

    http_response_code(503);

    if ($fragment) {
        exit;
    }

    $content = doctorProfileState(
        'Could not load your profile',
        'Your profile is temporarily unavailable.',
        retry: true
    );
}


/* ==========================================================
   Save Profile Changes
   ========================================================== */

if ($post && $editor !== null && $editor['message'] === '') {

    if ($profile === null) {

        http_response_code(503);

        $editor['message'] =
            'The saved profile could not be loaded. Your draft is still here. Try saving again.';

    } else {

        $stale = $profile['version'] !== $snapshot['version'];

        if (!$stale) {

            try {

                /* ---------- Update Changed Fields ---------- */

                if ($changes !== []) {

                    $service->update(
                        $snapshot['version'],
                        $changes
                    );
                }


                /* ---------- Remove Used Edit Ticket ---------- */

                unset($_SESSION['doctor_profile_edits'][$ticket]);


                /* ---------- Success Notification ---------- */

                $_SESSION['doctor_profile_notice'] =
                    $changes === []
                        ? 'No changes to save.'
                        : 'Profile changes saved.';


                /* ---------- Redirect After Save ---------- */

                authRedirect('/doctor/profile.php');

            } catch (SupabaseException $error) {

                $stale = $error->apiCode === '40001';


                /* ---------- Profile Version Conflict ---------- */

                if ($stale) {

                    try {

                        $profile = $service->profile(
                            $account['id']
                        ) ?? $profile;

                    } catch (SupabaseException) {

                        // Retain the draft and original edit ticket
                        // until a fresh version can be read.
                    }


                /* ---------- Duplicate Registration Number ---------- */

                } elseif (
                    $error->apiCode === '23505'
                    && isset($changes['registration_number'])
                ) {

                    http_response_code(409);

                    $editor['errors']['registration_number'] =
                        'This medical registration number may already be in use. Enter a different registration number.';

                    $editor['message'] =
                        'Check the highlighted field and try again.';


                /* ---------- Database Validation Errors ---------- */

                } elseif (
                    in_array(
                        $error->apiCode,
                        ['22023', '23514', '23502'],
                        true
                    )
                ) {

                    http_response_code(422);

                    $editor['message'] =
                        'One or more profile values were rejected. Check your changes and try again.';


                /* ---------- Unauthorised Profile Update ---------- */

                } elseif ($error->apiCode === '42501') {

                    http_response_code(403);

                    $editor['message'] =
                        'You are not authorised to make this profile update.';


                /* ---------- Other Database or Server Errors ---------- */

                } else {

                    http_response_code(503);

                    $editor['message'] =
                        'The save could not be confirmed. Your draft is still here. Try again to check the latest profile.';
                }
            }
        }


        /* ==================================================
           Handle Stale Profile Version
           ================================================== */

        if ($stale) {

            http_response_code(409);

            $editor['message'] =
                'Your profile changed while you were editing. Your changes have been kept.';

            if ($profile['version'] !== $snapshot['version']) {

                $latest = doctorProfileFormValues($profile);

                $editor['values'] = array_replace(
                    $latest,
                    array_intersect_key($values, $changes)
                );

                $editor['latest'] = array_intersect_key(
                    $latest,
                    $changes
                );

                $editor['ticket'] = doctorProfileOpenEdit(
                    $profile
                );

                unset($_SESSION['doctor_profile_edits'][$ticket]);

                $editor['message'] .=
                    ' Compare them with the current saved values before saving again.';

            } else {

                $editor['message'] .=
                    ' Try again to load the current saved values.';
            }
        }
    }
}


/* ==========================================================
   Handle GET Requests
   ========================================================== */

if ($method === 'GET') {

    $notice = $_SESSION['doctor_profile_notice'] ?? null;

    unset($_SESSION['doctor_profile_notice']);

    if (
        $profile !== null
        && ($_GET['edit'] ?? null) === '1'
    ) {

        $editor = [

            'ticket' => doctorProfileOpenEdit($profile),

            'values' => doctorProfileFormValues($profile),

            'errors' => [],

            'message' => '',

            'latest' => [],
        ];
    }
}


/* ==========================================================
   Render Doctor Profile
   ========================================================== */

if ($profile !== null) {

    $assignments = null;


    /* ---------- Load Assigned Clinics and Services ---------- */

    try {

        $assignments = renderDoctorAssignments(
            $service->assignments($profile['id'])
        );

    } catch (SupabaseException) {

        $assignments = doctorAssignmentError();
    }


    /* ---------- Doctor Initials ---------- */

    $initials = doctorProfileInitials(
        $profile['full_name']
    );


    /* ---------- Render Complete Profile ---------- */

    $content = renderDoctorProfile(
        $profile,
        $account,
        $initials,
        $assignments,
        $editor,
        $notice,
        $post
    );

} elseif ($editor !== null) {

    $content .= '<div class="doctor-profile">'
        . renderDoctorProfileEditor($editor)
        . '</div>';

} elseif ($notice !== null) {

    $content = '<p role="alert" data-alert-feedback="warning" data-alert-title="Profile edit expired">'
        . dashboardEscape($notice)
        . '</p>'
        . $content;
}


/* ==========================================================
   Render Doctor Dashboard Page
   ========================================================== */

renderDoctorPage(
    'profile',
    'My Profile',
    '',
    '',
    $content,
    $profile
);
