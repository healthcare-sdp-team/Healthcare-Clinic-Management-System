<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

AuthService::start();

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}

if (isset($_SESSION['auth'])) {
    authRedirect(
        AuthService::destination(
            requireAccount(allowRestricted: true)
        )
    );
}

$error = '';
$success = '';

$values = [
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'phone' => '',
    'email' => '',
    'address' => ''
];

if ($method === 'POST') {

    AuthService::verifyCsrf();

    foreach ($values as $key => $value) {
        $values[$key] = is_string($_POST[$key] ?? null)
            ? trim($_POST[$key])
            : '';
    }

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    $confirmPassword = is_string($_POST['confirm_password'] ?? null)
        ? $_POST['confirm_password']
        : '';

    $dob = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $values['date_of_birth']
    );

    if (
        $values['full_name'] === '' ||
        mb_strlen($values['full_name']) > 100
    ) {
        $error = 'Enter a valid full name.';

    } elseif (
        !$dob ||
        $dob->format('Y-m-d') !== $values['date_of_birth'] ||
        $dob > new DateTimeImmutable('today') ||
        $dob->format('Y') === '0000'
    ) {
        $error = 'Enter a valid date of birth.';

    } elseif (!in_array(
        $values['gender'],
        ['Male', 'Female', 'Other'],
        true
    )) {
        $error = 'Select your gender.';

    } elseif (!preg_match(
        '/^\+?[0-9]{9,15}$/',
        $values['phone']
    )) {
        $error = 'Enter a valid phone number.';

    } elseif (
        strlen($values['email']) > 254 ||
        !filter_var($values['email'], FILTER_VALIDATE_EMAIL)
    ) {
        $error = 'Enter a valid email address.';

    } elseif (mb_strlen($values['address']) > 500) {
        $error = 'Address must not exceed 500 characters.';

    } elseif (
        !mb_check_encoding($password, 'UTF-8') ||
        mb_strlen($password, 'UTF-8') < 12 ||
        strlen($password) > 72
    ) {
        $error = 'Use at least 12 characters and no more than 72 UTF-8 bytes.';

    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';

    } else {
        $success = 'Validation successful. Account creation is not yet available.';
    }

    if ($error !== '') {
        http_response_code(422);
    }
}

require __DIR__ . '/../../app/views/auth/register.php';