<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';
require_once __DIR__ . '/../../app/services/doctor-profile-form.php';
require_once __DIR__ . '/../../app/services/doctor-profile-corrections.php';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/views/doctor/profile.php';
require_once __DIR__ . '/../../app/views/doctor/profile-corrections.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$fragment = ($_GET['clinics'] ?? null) === 'fragment';
$historyFragment = ($_GET['history'] ?? null) === 'fragment';
if (!in_array($method, ['GET', 'POST'], true) || (($fragment || $historyFragment) && $method !== 'GET')) {
    header('Allow: ' . ($fragment || $historyFragment ? 'GET' : 'GET, POST'));
    http_response_code(405);
    exit;
}

$account = requireAccount('doctor', api: $fragment || $historyFragment);
$correctionPost = $method === 'POST' && ($_GET['correction'] ?? null) === '1';
$post = $method === 'POST' && !$correctionPost;
$editor = null;
$notice = null;
$changes = [];
$profile = null;
$user = [];

if ($method === 'POST') {
    AuthService::verifyCsrf();
}
if ($post) {
    $ticket = is_string($_POST['edit_ticket'] ?? null) ? $_POST['edit_ticket'] : '';
    $snapshot = $_SESSION['doctor_profile_edits'][$ticket] ?? null;
    if ($snapshot === null) {
        http_response_code(409);
        $notice = 'This edit form has already been used or has expired. Open Edit profile to start again.';
    } else {
        [$values, $errors, $changes] = doctorProfileValidateEdit($_POST, $snapshot);
        $unexpected = array_diff(array_keys($_POST), ['csrf', 'edit_ticket', ...DOCTOR_PROFILE_EDIT_FIELDS]);
        $editor = ['ticket' => $ticket, 'values' => $values, 'errors' => $errors, 'message' => '', 'latest' => []];
        if ($errors !== [] || $unexpected !== []) {
            http_response_code(422);
            $editor['message'] = $unexpected === []
                ? 'Check the highlighted fields and try again.'
                : 'The form contained an unsupported field. Review your changes and try again.';
        }
    }
}

try {
    $service = new DoctorProfileService(SupabaseClient::fromEnvironment(), $_SESSION['auth']['access']);
    $profile = $service->profile($account['id']);
    if ($fragment) {
        if ($profile === null) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: text/html; charset=UTF-8');
        echo renderDoctorAssignments($service->assignments($profile['id']));
        exit;
    }
    if ($historyFragment) {
        if ($profile === null) {
            http_response_code(404);
            exit;
        }
        $query = doctorCorrectionQuery($_GET);
        $history = $service->correctionHistory($profile['id'], $query);
        header('Content-Type: text/html; charset=UTF-8');
        echo renderDoctorCorrectionTable($query, $history);
        exit;
    }
    $content = $profile === null
        ? doctorProfileState('Profile unavailable', 'No Doctor profile is linked to this account. Contact your administrator.')
        : '';
} catch (SupabaseException) {
    http_response_code(503);
    if ($fragment || $historyFragment) {
        exit;
    }
    $content = doctorProfileState('Could not load your profile', 'Your profile is temporarily unavailable.', retry: true);
}

if ($post && $editor !== null && $editor['message'] === '') {
    if ($profile === null) {
        http_response_code(503);
        $editor['message'] = 'The saved profile could not be loaded. Your draft is still here. Try saving again.';
    } else {
        $stale = $profile['version'] !== $snapshot['version'];
        if (!$stale) {
            try {
                if ($changes !== []) {
                    $service->update($snapshot['version'], $changes);
                }
                unset($_SESSION['doctor_profile_edits'][$ticket]);
                $_SESSION['doctor_profile_notice'] = $changes === [] ? 'No changes to save.' : 'Profile changes saved.';
                authRedirect('/doctor/profile.php');
            } catch (SupabaseException $error) {
                $stale = $error->apiCode === '40001';
                if ($stale) {
                    try {
                        $profile = $service->profile($account['id']) ?? $profile;
                    } catch (SupabaseException) {
                        // Retain the draft and original edit ticket until a fresh version can be read.
                    }
                } elseif (in_array($error->apiCode, ['22023', '23514'], true) && isset($changes['languages'])) {
                    http_response_code(422);
                    $editor['errors']['languages'] = 'Check that each language is listed once and has a name.';
                    $editor['message'] = 'Check the highlighted field and try again.';
                } else {
                    http_response_code(503);
                    $editor['message'] = 'The save could not be confirmed. Your draft is still here. Try again to check the latest profile.';
                }
            }
        }
        if ($stale) {
            http_response_code(409);
            $editor['message'] = 'Your profile changed while you were editing. Your changes have been kept.';
            if ($profile['version'] !== $snapshot['version']) {
                $latest = doctorProfileFormValues($profile);
                $editor['values'] = array_replace($latest, array_intersect_key($values, $changes));
                $editor['latest'] = array_intersect_key($latest, $changes);
                $editor['ticket'] = doctorProfileOpenEdit($profile);
                unset($_SESSION['doctor_profile_edits'][$ticket]);
                $editor['message'] .= ' Compare them with the current saved values before saving again.';
            } else {
                $editor['message'] .= ' Try again to load the current saved values.';
            }
        }
    }
}

if ($method === 'GET') {
    $notice = $_SESSION['doctor_profile_notice'] ?? null;
    unset($_SESSION['doctor_profile_notice']);
    if ($profile !== null && ($_GET['edit'] ?? null) === '1') {
        $editor = [
            'ticket' => doctorProfileOpenEdit($profile),
            'values' => doctorProfileFormValues($profile),
            'errors' => [],
            'message' => '',
            'latest' => [],
        ];
    }
}

if ($profile !== null) {
    $assignments = null;
    try {
        $assignments = renderDoctorAssignments($service->assignments($profile['id']));
    } catch (SupabaseException) {
        $assignments = doctorAssignmentError();
    }
    $user = ['name' => $profile['full_name'], 'initials' => doctorProfileInitials($profile['full_name'])];
    $form = doctorCorrectionForm($service, $profile, $account['id'], $correctionPost, $correctionPost ? $_POST : $_GET);
    $correctionNotice = $method === 'GET' ? ($_SESSION['doctor_correction_notice'] ?? null) : null;
    if ($method === 'GET') {
        unset($_SESSION['doctor_correction_notice']);
    }
    $history = renderDoctorCorrectionHistory($service, $profile['id'], $_GET);
    $detail = $method === 'GET' ? renderDoctorCorrectionSelected($service, $profile['id'], $_GET) : '';
    $corrections = renderDoctorCorrections($form, $history, $detail, $correctionNotice);
    $content = renderDoctorProfile($profile, $account, $user['initials'], $assignments, $editor, $notice, $post, $corrections);
} elseif ($editor !== null) {
    $content .= '<div class="doctor-profile">' . renderDoctorProfileEditor($editor) . '</div>';
} elseif ($notice !== null) {
    $content = '<p role="status">' . dashboardEscape($notice) . '</p>' . $content;
}

renderDoctorPage('profile', 'My Profile', '', '', $content, $user);
