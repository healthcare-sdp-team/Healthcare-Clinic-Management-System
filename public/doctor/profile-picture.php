<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';
require_once __DIR__ . '/../../app/services/doctor-media-gateway.php';

// Allow POST requests only.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Verify Doctor authentication and CSRF token.
requireAccount('doctor');
AuthService::verifyCsrf();

$message = 'Unable to update profile picture.';
$success = false;
$invalidFileType = false;

try {
    // Get the authenticated access token.
    $accessToken = $_SESSION['auth']['access'] ?? null;

    if (!is_string($accessToken) || $accessToken === '') {
        throw new InvalidArgumentException(
            'Authentication required.'
        );
    }

    $client = SupabaseClient::fromEnvironment();

    // Get the authenticated user's account ID.
    $user = $client->request(
        'GET',
        '/auth/v1/user',
        null,
        $accessToken
    );

    $accountId = $user['id'] ?? null;

    if (
        !is_string($accountId) ||
        !preg_match(
            '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',
            $accountId
        )
    ) {
        throw new InvalidArgumentException(
            'Invalid account.'
        );
    }

    $service = new DoctorProfileService(
        $client,
        $accessToken
    );

    // Retrieve the Doctor's own profile.
    $profile = $service->profile($accountId);

    if ($profile === null) {
        throw new InvalidArgumentException(
            'Doctor profile not found.'
        );
    }

    $action = $_POST['picture_action'] ?? '';
    $ticket = $_POST['picture_ticket'] ?? null;

    // Validate the requested action.
    if (!in_array(
        $action,
        ['picture', 'remove_picture'],
        true
    )) {
        throw new InvalidArgumentException(
            'Invalid picture action.'
        );
    }

    // Validate the existing picture intent.
    $intent =
        $_SESSION['doctor_picture_intents'][$action] ?? null;

    if (
        !is_array($intent) ||
        !is_string($ticket) ||
        !is_string($intent['operation'] ?? null) ||
        !hash_equals($intent['operation'], $ticket)
    ) {
        throw new InvalidArgumentException(
            'Please reload the profile page and try again.'
        );
    }

    $version = (int) $profile['version'];

    if ((int) ($intent['version'] ?? 0) !== $version) {
        throw new InvalidArgumentException(
            'Profile has changed. Please reload and try again.'
        );
    }

    $oldPicture = $profile['profile_picture_path'] ?? null;

    // Only manage existing files inside the Doctor's own folder.
    $cleanupPicture = static function (
        ?string $key
    ) use ($service, $accountId): void {
        if (
            $key === null ||
            !preg_match(
                '/^' . preg_quote($accountId, '/') .
                '\/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',
                $key
            )
        ) {
            return;
        }

        try {
            $service->deletePicture($key);
        } catch (SupabaseException $error) {
            error_log(
                'Doctor picture cleanup failed. HTTP: ' .
                $error->getCode()
            );
        }
    };

    // ==========================================
    // Upload or Replace Profile Picture
    // ==========================================

    if ($action === 'picture') {

        $files = DoctorMediaGateway::files(
            $_FILES['media'] ?? [],
            1,
            5242880
        );

        if (count($files) !== 1) {
            throw new InvalidArgumentException(
                'Please select a profile picture.'
            );
        }

        $file = $files[0];
        $filePath = $file['path'];

        // Allowed image formats.
        $allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
        ];

        // Validate the actual file MIME type.
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($filePath);

        if (
            !is_string($mime) ||
            !in_array($mime, $allowedTypes, true)
        ) {
            $invalidFileType = true;
            throw new InvalidArgumentException(
                'Only JPEG, PNG and WebP images are allowed.'
            );
        }

        // Check whether the file is a valid image.
        $imageInfo = @getimagesize($filePath);

        if (
            $imageInfo === false ||
            ($imageInfo['mime'] ?? null) !== $mime
        ) {
            $invalidFileType = true;
            throw new InvalidArgumentException(
                'Invalid image file.'
            );
        }

        $bytes = file_get_contents($filePath);

        if (
            $bytes === false ||
            strlen($bytes) === 0 ||
            strlen($bytes) > 5242880
        ) {
            throw new InvalidArgumentException(
                'Image size must not exceed 5 MB.'
            );
        }

        // Generate a unique Storage object path.
        $newPicture =
            $accountId . '/' .
            DoctorMediaGateway::operationId();

        // Upload the new image.
        $service->uploadPicture(
            $newPicture,
            $bytes,
            $mime
        );

        // Save the new image path in the database.
        try {
            $service->updatePicturePath(
                $version,
                $newPicture
            );
        } catch (SupabaseException $error) {

            // Clean up only after a definite request rejection.
            // Keep the object if the commit outcome is uncertain.
            if (in_array(
                $error->getCode(),
                [400, 401, 403, 404, 409, 422],
                true
            )) {
                $cleanupPicture($newPicture);
            }

            throw $error;
        }

        // Remove the previous image after successful update.
        if (
            is_string($oldPicture) &&
            $oldPicture !== $newPicture
        ) {
            $cleanupPicture($oldPicture);
        }

        $message = $oldPicture
            ? 'Profile picture updated successfully.'
            : 'Profile picture uploaded successfully.';

        $success = true;
    }

    // ==========================================
    // Remove Profile Picture
    // ==========================================

    elseif ($action === 'remove_picture') {

        if (($_POST['confirm_remove'] ?? '') !== '1') {
            throw new InvalidArgumentException(
                'Please confirm picture removal.'
            );
        }

        if (!is_string($oldPicture) || $oldPicture === '') {
            throw new InvalidArgumentException(
                'No profile picture to remove.'
            );
        }

        // Clear the database reference first.
        $service->updatePicturePath(
            $version,
            null
        );

        // Remove the previous image from Storage.
        $cleanupPicture($oldPicture);

        $message = 'Profile picture removed successfully.';
        $success = true;
    }

    // Clear used picture intents.
    unset($_SESSION['doctor_picture_intents']);

} catch (InvalidArgumentException $error) {

    $message = $error->getMessage();

} catch (SupabaseException $error) {

    error_log(
        'Doctor profile picture error. HTTP: ' .
        $error->getCode()
    );

    $message = match ($error->getCode()) {
        401 => 'Your session has expired. Please log in again.',
        403 => 'You do not have permission to manage this picture.',
        409 => 'Profile has changed. Please reload and try again.',
        413 => 'The selected image is too large.',
        default => 'Unable to confirm the profile picture update. Please reload and check.',
    };

}

// Save the result message.
$_SESSION['doctor_picture_notice'] = [
    'message' => $message,
    'success' => $success,
    'invalidFileType' => $invalidFileType,
];

// Return to the profile page.
authRedirect(
    '/doctor/profile.php#profile-picture-management'
);
