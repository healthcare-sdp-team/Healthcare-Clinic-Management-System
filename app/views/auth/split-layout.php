
<?php

/** @var string $pageTitle */
/** @var array<int, string> $brandHeadline */
/** @var string $brandDescription */
/** @var bool $showBrandPoints */
/** @var bool $isRegistrationPage */
/** @var string $authContent */

// Initialize shared layout variables.
$pageTitle = $pageTitle ?? 'Healthcare Clinic';

$brandHeadline = $brandHeadline ?? [
    'Better care,',
    'smarter management.'
];

$brandDescription = $brandDescription ??
    'Connecting patients, doctors, and clinics through one seamless digital healthcare experience.';

$showBrandPoints = $showBrandPoints ?? true;

$isRegistrationPage = $isRegistrationPage ?? false;

$authContent = $authContent ?? '';

?>

<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="color-scheme" content="light">

    <link rel="icon" href="data:,">

    <title>
        <?= authEscape($pageTitle) ?> | Healthcare Clinic Management System
    </title>

    <link rel="stylesheet" href="/assets/css/theme.css">

    <link rel="stylesheet" href="/assets/css/components.css">

    <link rel="stylesheet" href="/assets/css/auth.css">

    <link rel="stylesheet" href="/assets/css/login.css">

    <?php if ($isRegistrationPage): ?>

        <link rel="stylesheet"
              href="/assets/css/register.css">

        <script src="/assets/js/register.js" defer></script>

    <?php endif; ?>

    <script src="/assets/js/button.js" defer></script>

    <script src="/assets/js/auth.js" defer></script>

</head>

<body class="clinic-login">

    <aside class="clinic-login__brand" aria-hidden="false">

        <a class="clinic-login__wordmark"
           href="/"
           aria-label="Healthcare Clinic Management System home">

            <span class="clinic-login__mark">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.7"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <path d="M20.8 4.7a5.5 5.5 0 0 0-7.8 0l-1 1-1-1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.5a5.5 5.5 0 0 0 0-7.8Z"/>

                    <path d="M3.2 12h5l1.4-2.6 2.4 5 1.5-2.4h7.3"/>

                </svg>

            </span>

            <span class="clinic-login__wordmark-text">

                Healthcare Clinic

                <small>Management System</small>

            </span>

        </a>

        <div class="clinic-login__story">

            <p class="type-display clinic-login__headline">

                <?= authEscape($brandHeadline[0] ?? 'Better care,') ?>

                <br>

                <span>
                    <?= authEscape($brandHeadline[1] ?? 'smarter management.') ?>
                </span>

            </p>

            <p>
                <?= authEscape($brandDescription) ?>
            </p>

            <?php if ($showBrandPoints): ?>

                <ul class="clinic-login__points">

                    <li>

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <path d="m5 12 5 5 9-10"/>

                        </svg>

                        Secure, role-based access

                    </li>

                    <li>

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <path d="m5 12 5 5 9-10"/>

                        </svg>

                        Built for clinics and hospitals

                    </li>

                    <li>

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <path d="m5 12 5 5 9-10"/>

                        </svg>

                        Trusted by care teams

                    </li>

                </ul>

            <?php endif; ?>

        </div>

        <figure class="clinic-login__photo">

            <img src="/assets/images/login-doctor.jpg"
                 alt="A doctor in a white coat smiling at a clinic"
                 width="1200"
                 height="800"
                 loading="lazy"
                 decoding="async">

            <figcaption>
                Care starts with the right people, connected.
            </figcaption>

        </figure>

    </aside>

    <main class="clinic-login__main">

        <?= $authContent ?>

        <footer class="clinic-login__footer">

            &copy; <?= date('Y') ?>
            Healthcare Clinic Management System

        </footer>

    </main>

</body>

</html>
