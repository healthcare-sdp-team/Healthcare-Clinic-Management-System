<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/auth-service.php';
require_once __DIR__ . '/../app/services/patient-service.php';
require_once __DIR__ . '/../app/views/patient/shell.php';

$passed = 0;
$failed = 0;

function m14Assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}\n";
    }
}

// 1. Verify Patient-scoped design tokens & shared sidebar alignment in patient.css + theme.css
$css = file_get_contents(__DIR__ . '/../public/assets/css/patient.css');
$themeCss = (string) file_get_contents(__DIR__ . '/../public/assets/css/theme.css');
$feedbackCss = (string) file_get_contents(__DIR__ . '/../public/assets/css/patient-feedback.css');
m14Assert(is_string($css) && str_contains($themeCss, '--sidebar-background: var(--surface);') && str_contains($css, '.dashboard.patient-shell'), 'M14-CSS-01: Approved shared sidebar surface token is preserved in patient-shell');
m14Assert(str_contains($css, '--pat-primary: var(--primary);') && str_contains($themeCss, '--primary: #2563EB;'), 'M14-CSS-02: Patient primary resolves to the approved theme blue');
m14Assert(str_contains($css, '--pat-success: var(--success);') && str_contains($themeCss, '--success: #16A34A;') && str_contains($css, 'var(--pat-success)'), 'M14-CSS-03: Patient success styling uses its approved status token');
m14Assert(str_contains($css, '.patient-shell .dashboard-topbar') && preg_match('/^\s*\.dashboard-sidebar\b/m', $css) !== 1, 'M14-CSS-04: Patient layout overrides scoped strictly to .patient-shell');
m14Assert(str_contains($feedbackCss, '.patient-nav-progress.is-active') && str_contains($feedbackCss, '.patient-nav-progress.is-done'), 'M15-CSS-05: Navigation progress has visible active and completion states');
m14Assert(preg_match('/@media \(prefers-reduced-motion: reduce\)\s*\{[^}]*\.patient-nav-progress\.is-active[^}]*transition:\s*none;/s', $feedbackCss) === 1, 'M14-CSS-06: Reduced motion disables navigation feedback transitions');

// 2. Verify PatientService request-scoped deduplication & mutation invalidation via loopback mock HTTP server
$port = 8039;
$countFile = sys_get_temp_dir() . '/m14_perf_count_' . getmypid() . '.txt';
file_put_contents($countFile, '0');
$router = sys_get_temp_dir() . '/m14_perf_router_' . getmypid() . '.php';
file_put_contents($router, <<<PHP
<?php
\$countFile = '{$countFile}';
\$uri = \$_SERVER['REQUEST_URI'] ?? '';
\$c = (int) @file_get_contents(\$countFile);
file_put_contents(\$countFile, (string) (\$c + 1));
header('Content-Type: application/json');
if (str_starts_with(\$uri, '/rest/v1/patient_profiles?')) {
    echo json_encode([['account_id' => '11111111-1111-4111-8111-111111111111', 'full_name' => 'Prefetch Patient', 'email' => 'p@example.com']]);
    exit;
}
if (str_starts_with(\$uri, '/rest/v1/notifications?')) {
    if (str_contains(\$uri, 'limit=1')) {
        header('Content-Range: 0-0/3');
        echo json_encode([['id' => '22222222-2222-4222-8222-222222222222', 'is_read' => false]]);
    } elseif (str_contains(\$uri, 'limit=25')) {
        header('Content-Range: 0-1/2');
        echo json_encode([
            ['id' => '22222222-2222-4222-8222-222222222222', 'is_read' => false],
            ['id' => '33333333-3333-4333-8333-333333333333', 'is_read' => true],
        ]);
    } else {
        header('Content-Range: 0-0/3');
        echo json_encode([['id' => '22222222-2222-4222-8222-222222222222', 'is_read' => false]]);
    }
    exit;
}
if (\$uri === '/rest/v1/rpc/list_public_doctors') {
    echo json_encode([['doctor_code' => 'DOC001', 'full_name' => 'Dr. Test']]);
    exit;
}
if (\$uri === '/rest/v1/rpc/list_eligible_clinic_services') {
    echo json_encode([['service_id' => 'srv-1', 'service_name' => 'General Consultation']]);
    exit;
}
if (\$uri === '/rest/v1/rpc/mark_patient_notifications_read') {
    echo json_encode(3);
    exit;
}
echo json_encode([]);
PHP
);

$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", $router],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes
);
usleep(350000);

try {
    $account = [
        'id' => '11111111-1111-4111-8111-111111111111',
        'role' => 'patient',
        'status' => 'active',
        'must_change_password' => false,
    ];
    $jwtHeader = rtrim(strtr(base64_encode('{"alg":"HS256","typ":"JWT"}'), '+/', '-_'), '=');
    $jwtPayload = rtrim(strtr(base64_encode('{"sub":"11111111-1111-4111-8111-111111111111","role":"authenticated"}'), '+/', '-_'), '=');
    $_SESSION['auth'] = [
        'id' => $account['id'],
        'access' => $jwtHeader . '.' . $jwtPayload . '.sig',
        'refresh' => 'refresh-tok',
        'last' => time(),
        'expires' => time() + 3600,
        'restricted' => false,
    ];

    putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
    putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_test_dummy_key');

    $service = new PatientService($account);

    $c1 = $service->getUnreadNotificationCount();
    $c2 = $service->getUnreadNotificationCount();
    $callsAfterUnread = (int) file_get_contents($countFile);
    m14Assert($c1 === 3 && $c2 === 3 && $callsAfterUnread === 1, 'M15-PERF-01: getUnreadNotificationCount deduplicated within request');

    $service->markAllNotificationsAsRead();
    $c3 = $service->getUnreadNotificationCount();
    $callsAfterInvalidate = (int) file_get_contents($countFile);
    m14Assert($c3 === 3 && $callsAfterInvalidate === 3, 'M15-PERF-02: markAllNotificationsAsRead invalidates cachedUnreadCount');

    $docs = $service->getDoctors();
    $doc = $service->getDoctorByCode('DOC001');
    $callsAfterDoctors = (int) file_get_contents($countFile);
    m14Assert(count($docs) === 1 && $doc !== null && $callsAfterDoctors === 4, 'M15-PERF-03: getDoctors + getDoctorByCode share request-scoped cache');

    $s1 = $service->getEligibleClinicServices();
    $s2 = $service->getEligibleClinicServices();
    $callsAfterServices = (int) file_get_contents($countFile);
    m14Assert(count($s1) === 1 && count($s2) === 1 && $callsAfterServices === 5, 'M15-PERF-04: getEligibleClinicServices deduplicated within request');

    $_SESSION['csrf'] = 'test-csrf-token';
    // 3. Verify shell renders progress bar and patient-shell
    $html = renderPatientLayout($account, [
        'activePage' => 'dashboard',
        'pageTitle' => 'Patient Dashboard',
        'unreadNotifications' => 3,
        'content' => '<p>Body</p>',
    ], 'Test Patient', $service);
    m14Assert(str_contains($html, 'id="patient-nav-progress"'), 'M15-SHELL-01: Shell renders navigation progress bar');
    m14Assert(str_contains($html, 'patient-shell'), 'M14-SHELL-02: Shell applies .patient-shell scope');
    m14Assert(substr_count($html, 'id="patient-nav-progress"') === 1, 'M15-SHELL-03: Single progress bar instance');

    // 4. Verify prefetch() populates profile, doctors, services, unread_count with 0 follow-up calls
    $service2 = new PatientService($account);
    $beforePrefetch = (int) file_get_contents($countFile);
    $service2->prefetch(['profile', 'doctors', 'services', 'unread_count']);
    $afterPrefetch = (int) file_get_contents($countFile);
    $p2 = $service2->getProfile();
    $d2 = $service2->getDoctors();
    $sv2 = $service2->getEligibleClinicServices();
    $u2 = $service2->getUnreadNotificationCount();
    $afterReads = (int) file_get_contents($countFile);
    m14Assert(
        $afterPrefetch === $beforePrefetch + 4 && $afterReads === $afterPrefetch && ($p2['full_name'] ?? '') === 'Prefetch Patient' && count($d2) === 1 && count($sv2) === 1 && $u2 === 3,
        'M16-PERF-05: prefetch() batch loads profile, doctors, services, unread_count with 0 duplicate calls'
    );

    // 5. Fetch the exact global count independently of the display list, then reuse it.
    $service3 = new PatientService($account);
    $beforeNotif = (int) file_get_contents($countFile);
    $list = $service3->getNotifications(25);
    $unreadExact = $service3->getUnreadNotificationCount();
    $listAgain = $service3->getNotifications(25);
    $unreadAgain = $service3->getUnreadNotificationCount();
    $afterNotif = (int) file_get_contents($countFile);
    m14Assert(
        count($list) === 2 && $listAgain === $list && $unreadExact === 3 && $unreadAgain === $unreadExact && $afterNotif === $beforeNotif + 2,
        'M16-PERF-06: Inbox list and exact global count each require one request and are cached'
    );

    // 6. Verify instant client-side UI enhancements & PJAX-lite shell presence
    $bookPhp = (string) file_get_contents(__DIR__ . '/../public/patient/book-appointment.php');
    $docsPhp = (string) file_get_contents(__DIR__ . '/../public/patient/doctors.php');
    $apptsPhp = (string) file_get_contents(__DIR__ . '/../public/patient/appointments.php');
    $shellPhp = (string) file_get_contents(__DIR__ . '/../app/views/patient/shell.php');
    m14Assert(str_contains($bookPhp, 'booking-slots-data'), 'M16-UI-01: Instant date-to-slot JSON map present in book-appointment.php');
    m14Assert(str_contains($docsPhp, 'data-doctor-name') && str_contains($apptsPhp, 'data-search'), 'M16-UI-02: Instant client-side filter attributes present in doctors.php and appointments.php');
    m14Assert(str_contains($shellPhp, 'navigatePjax'), 'M16-UI-03: Patient-scoped PJAX navigation present in shell.php');
    m14Assert(
        str_contains($shellPhp, 'activeNavUrl === targetUrl.href')
        && str_contains($shellPhp, 'mySeq !== navSeq')
        && str_contains($shellPhp, 'patient-pjax-skeleton')
        && str_contains($shellPhp, 'dirtyForms.isDirty()')
        && str_contains($shellPhp, 'confirmLeave(() => navigatePjax')
        && str_contains($shellPhp, 'previousFragment'),
        'M16-UI-04: PJAX includes same-URL coalescing, latest-navigation-wins, skeleton, unsaved form guard, and error recovery'
    );

    // 7. Verify book-appointment.php and appointments.php release session lock on pure GETs safely
    m14Assert(
        str_contains($apptsPhp, 'session_write_close()') && str_contains($bookPhp, 'session_write_close()'),
        'M16-PERF-07: appointments.php and book-appointment.php release session lock on safe GETs'
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($router);
    @unlink($countFile);
}

echo "\n=== M14/M15 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
