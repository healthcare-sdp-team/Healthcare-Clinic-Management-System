<?php

require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../components/ui/button.php';

function authEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function authPage(string $title, string $content): void
{
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="data:,">
    <title><?= authEscape($title) ?> | Healthcare Clinic Management System</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/auth.css">
    <script src="/assets/js/button.js" defer></script>
    <script src="/assets/js/auth.js" defer></script>
</head>
<body>
<main class="auth-page">
    <p class="auth-brand">Healthcare Clinic Management System</p>
    <?= renderCard(['content' => '<h1>' . authEscape($title) . '</h1>' . $content]) ?>
</main>
</body>
</html>
    <?php
}

function authLogoutForm(): void
{
    ?>
<form action="/auth/logout.php" method="post">
    <input type="hidden" name="csrf" value="<?= authEscape(AuthService::csrf()) ?>">
    <?= renderButton(['text' => 'Log out', 'type' => 'submit', 'variant' => 'outline']) ?>
</form>
    <?php
}

