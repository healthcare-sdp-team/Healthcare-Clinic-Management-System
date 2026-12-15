<?php

declare(strict_types=1);

namespace PatientBookingTest;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

const ACCOUNT = '10000000-0000-4000-8000-000000000001';
const SERVICE = '10000000-0000-4000-8000-000000000002';
const TYPE = '10000000-0000-4000-8000-000000000003';
const SLOT = '10000000-0000-4000-8000-000000000004';
const REQUEST = '10000000-0000-4000-8000-000000000005';
const PRIVATE_VALUE = 'private-test-payload@example.test';

function requireAccount(string $role): array
{
    if ($role !== 'patient' || $GLOBALS['case'] === 'forbidden') {
        http_response_code(403);
        exit;
    }
    return ['id' => ACCOUNT];
}

final class AuthService
{
    public static function verifyCsrf(): void
    {
        if (($_POST['csrf'] ?? null) !== self::csrf()) {
            http_response_code(403);
            exit;
        }
    }

    public static function csrf(): string
    {
        return 'synthetic-csrf';
    }
}

final class SupabaseException extends RuntimeException
{
    public function __construct(int $status, public readonly ?string $apiCode)
    {
        parent::__construct(PRIVATE_VALUE, $status);
    }
}

final class PatientFlash
{
    public static function push(...$values): void
    {
        $GLOBALS['flash'] = $values[2];
    }
}

final class PatientService
{
    public function prefetch(array $keys): void {}
    public function getProfile(): array { return ['full_name' => 'Synthetic Patient']; }
    public function getClinicAddresses(): array { return []; }

    public function getDoctorByCode(string $code): array
    {
        return [
            'doctor_code' => $code,
            'full_name' => 'Synthetic Doctor',
            'assignments' => [['clinic' => 'Synthetic Clinic', 'service' => 'Synthetic Service']],
        ];
    }

    public function getEligibleClinicServices(): array
    {
        return [[
            'clinic_service_id' => SERVICE,
            'clinic_name' => 'Synthetic Clinic',
            'service_name' => 'Synthetic Service',
        ]];
    }

    public function getConsultationTypes(): array
    {
        return $GLOBALS['case'] === 'legacy' ? [] : ['DOC001' => [SERVICE => [TYPE => 'Synthetic Consultation']]];
    }

    public function getAvailableBookingDates(string $service, string $doctor): array
    {
        $GLOBALS['availability'][] = [$service, $doctor];
        if (in_array($GLOBALS['case'], ['availability_error', 'blocked_retry'], true)) {
            throw new SupabaseException(503, PRIVATE_VALUE);
        }
        if (in_array($GLOBALS['case'], ['unavailable', 'stale_retry'], true)) {
            return [$GLOBALS['date'] => []];
        }
        return [$GLOBALS['date'] => [$GLOBALS['slot'] + ['slot_id' => SLOT]]];
    }

    public function bookAppointment(string $request, string $slot, string $service, string $reason, ?string $type): string
    {
        $GLOBALS['calls'][] = [$request, $slot, $service, $reason, $type];
        if (in_array($GLOBALS['case'], ['retry', 'legacy'], true)) {
            return REQUEST;
        }
        if (in_array($GLOBALS['case'], ['unknown', 'reconciled'], true)) {
            throw new SupabaseException(503, 'PGRST503');
        }
        throw new SupabaseException(409, '40001');
    }

    public function getAppointmentReferenceById(string $id): ?string
    {
        $GLOBALS['lookups'][] = $id;
        return $GLOBALS['case'] === 'reconciled' ? 'APT-TEST' : null;
    }
}

function renderPatientLayout(array $account, array $page): string { return $page['content']; }
function renderPatientDocument(string $title, string $body): string { return $body; }
function dashboardEscape(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function renderButton(array $props): string
{
    return '<button value="' . dashboardEscape($props['value'] ?? '') . '">' . dashboardEscape($props['text']) . '</button>';
}

function header(string $header, bool $replace = true, int $status = 0): void
{
    http_response_code($status);
    $GLOBALS['redirect'] = $header;
}

function error_log(string $line): bool
{
    $GLOBALS['logs'][] = $line;
    if ($GLOBALS['case'] === 'log_failure') {
        throw new RuntimeException('Synthetic logging failure');
    }
    return true;
}

function runHandler(string $case): void
{
    $date = (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
    $slot = ['start_at' => $date . 'T08:00:00+05:30', 'end_at' => $date . 'T08:30:00+05:30'];
    foreach (['case', 'date', 'slot'] as $name) {
        $GLOBALS[$name] = ${$name};
    }
    $GLOBALS['calls'] = $GLOBALS['availability'] = $GLOBALS['lookups'] = $GLOBALS['logs'] = [];
    $data = [
        'account_id' => ACCOUNT, 'code' => 'DOC001', 'clinic_service' => SERVICE,
        'appointment_date' => $date, 'slot_id' => SLOT, 'reason' => PRIVATE_VALUE, 'request_id' => REQUEST,
    ];
    if ($case !== 'legacy') {
        $data['consultation_type'] = TYPE;
    }
    $_SESSION['patient_booking_preview'] = [
        'data' => $data, 'expires_at' => time() + 900, 'slot_times' => $slot,
        'labels' => ['Doctor' => 'Synthetic Doctor', 'Clinic' => 'Synthetic Clinic'],
    ];
    if (in_array($case, ['retry', 'blocked_retry', 'stale_retry', 'recheck'], true)) {
        $_SESSION['patient_booking_preview']['recheck_required'] = true;
    }
    if ($case === 'unknown_repost') {
        $_SESSION['patient_booking_preview']['outcome_unknown'] = true;
        $_SESSION['patient_booking_preview']['expires_at'] = time() - 1;
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $data + [
        'csrf' => $case === 'bad_csrf' ? 'invalid' : AuthService::csrf(),
        'action' => match ($case) { 'preview', 'unknown_repost' => 'preview', 'recheck' => 'recheck', default => 'confirm' },
        'previous_clinic_service' => SERVICE,
        'previous_appointment_date' => $date,
        'slot_label' => 'Forged time',
    ];
    if ($case === 'tampered') {
        $_POST['reason'] = 'Altered reason';
    }
    if ($case === 'unknown_repost') {
        $_POST['code'] = 'DOC002';
    }

    $source = file_get_contents(__DIR__ . '/../public/patient/book-appointment.php');
    if (!is_string($source) || $source === '') {
        throw new RuntimeException('Booking handler source unavailable.');
    }
    $source = preg_replace('/^require_once .*;\R/m', '', $source);
    $source = str_replace(
        'declare(strict_types=1);',
        'declare(strict_types=1); namespace PatientBookingTest; use \DateTimeImmutable; use \DateTimeZone; use \Throwable; use \InvalidArgumentException;',
        $source
    );

    ob_start();
    register_shutdown_function(static function (): void {
        $html = ob_get_clean();
        echo json_encode([
            'html' => $html, 'status' => http_response_code(),
            'preview' => $_SESSION['patient_booking_preview'] ?? null,
            'calls' => $GLOBALS['calls'], 'availability' => $GLOBALS['availability'],
            'lookups' => $GLOBALS['lookups'], 'logs' => $GLOBALS['logs'],
            'redirect' => $GLOBALS['redirect'] ?? null, 'flash' => $GLOBALS['flash'] ?? null,
        ], JSON_THROW_ON_ERROR);
    });
    eval(substr($source, strlen('<?php')));
}

if (($argv[1] ?? '') === '--child') {
    runHandler($argv[2]);
    exit;
}

function scenario(string $name): array
{
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--child', $name],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        __DIR__ . '/..'
    );
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0 || $errors !== '') {
        throw new RuntimeException($name . ': mock handler execution failed: ' . $errors);
    }
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

$preview = scenario('preview');
$failure = scenario('available');
$unavailable = scenario('unavailable');
$blocked = scenario('availability_error');
$retry = scenario('retry');
$unknown = scenario('unknown');
$unknownRepost = scenario('unknown_repost');
$reconciled = scenario('reconciled');
$legacy = scenario('legacy');
$logFailure = scenario('log_failure');
$staleRetry = scenario('stale_retry');
$blockedRetry = scenario('blocked_retry');
$recheck = scenario('recheck');
$diagnostics = implode("\n", array_merge($failure['logs'], $blocked['logs'], $unknown['logs']));
$checks = [
    'T01 preview shows the actual time' => str_contains($preview['html'], '08:00 AM - 08:30 AM'),
    'T02 rejection preserves the selection and reason' => $failure['preview']['data']['slot_id'] === SLOT
        && $failure['preview']['data']['reason'] === PRIVATE_VALUE,
    'T03 time comes from the server' => str_contains($failure['html'], '08:00 AM - 08:30 AM')
        && !str_contains($failure['html'], 'Forged time'),
    'T04 unavailable slot clears the preview and requires selection' => $unavailable['preview'] === null
        && !str_contains($unavailable['html'], 'Confirm Appointment')
        && $staleRetry['calls'] === [],
    'T05 failed availability shows historical time and only permits recheck' => str_contains($blocked['html'], 'Check Availability')
        && str_contains($blocked['html'], '08:00 AM - 08:30 AM') && !str_contains($blocked['html'], 'Confirm Appointment')
        && $blockedRetry['calls'] === [] && $recheck['calls'] === []
        && str_contains($recheck['html'], 'Confirm Appointment'),
    'T06 doctor, offering and type remain consistent' => $failure['availability'] === [[SERVICE, 'DOC001']]
        && $failure['preview']['data']['consultation_type'] === TYPE
        && str_contains($failure['html'], 'Synthetic Clinic') && str_contains($failure['html'], 'Synthetic Service')
        && str_contains($failure['html'], 'Synthetic Consultation'),
    'T07 valid retry uses the original request and fresh availability' => $retry['calls'][0] === [REQUEST, SLOT, SERVICE, PRIVATE_VALUE, TYPE]
        && $retry['availability'] === [[SERVICE, 'DOC001']],
    'T08 uncertain outcome persists across expiry and blocks cross-doctor submission' => $unknown['preview']['outcome_unknown']
        && $unknown['lookups'] === [REQUEST] && $unknownRepost['calls'] === [] && $unknownRepost['lookups'] === [REQUEST]
        && $unknownRepost['preview']['data']['request_id'] === REQUEST,
    'T09 success redirects, and an owned appointment reconciles correctly' => $retry['status'] === 303
        && $retry['flash'] === 'Appointment Booked' && $retry['preview'] === null
        && $reconciled['preview'] === null && str_contains($reconciled['html'], 'Appointment Created Successfully'),
    'T10 failed or unresolved bookings show no success' => !str_contains($failure['html'], 'Appointment Created Successfully')
        && !str_contains($unknown['html'], 'Appointment Created Successfully') && !str_contains($unknown['html'], 'Confirm Appointment'),
    'T11 diagnostics identify submission, RPC, status, code and availability stage' => str_contains($diagnostics, 'stage=booking_submission')
        && str_contains($diagnostics, 'rpc=book_doctor_appointment_with_type http=409 code=40001')
        && str_contains($diagnostics, 'stage=retry_availability'),
    'T12 diagnostics omit raw exceptions, identifiers and clinical input' => !str_contains($diagnostics, PRIVATE_VALUE)
        && !str_contains($diagnostics, REQUEST) && !str_contains($diagnostics, SLOT)
        && !str_contains($diagnostics, 'Synthetic Patient'),
    'T13 logger failure does not interrupt recovery' => str_contains($logFailure['html'], '08:00 AM - 08:30 AM')
        && str_contains($logFailure['html'], 'Confirm Appointment'),
    'T14 typed and legacy paths pass the appropriate argument' => $retry['calls'][0][4] === TYPE
        && $legacy['calls'][0][4] === null && $legacy['status'] === 303,
    'T15 CSRF, patient scope and preview validation prevent mutation' => scenario('bad_csrf')['calls'] === []
        && scenario('bad_csrf')['status'] === 403 && scenario('forbidden')['status'] === 403
        && scenario('tampered')['calls'] === [],
    'T16 one booking dispatch and no additional notification call in the handler' => count($retry['calls']) === 1
        && count($unknown['calls']) === 1 && $unknown['flash'] === null,
];

foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
}
$passes = count(array_filter($checks));
echo "$passes/", count($checks), " checks passed\n";
exit($passes === count($checks) ? 0 : 1);
