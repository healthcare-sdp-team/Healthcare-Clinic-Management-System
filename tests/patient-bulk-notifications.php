<?php

declare(strict_types=1);

// Standalone CLI test. Replace only the service's transport dependency.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class SupabaseException extends RuntimeException
{
    public function __construct(public readonly ?string $apiCode = null, int $status = 0)
    {
        parent::__construct('Mock transport error', $status);
    }
}

final class SupabaseClient
{
    public static mixed $response;
    public static int $calls = 0;

    public static function fromEnvironment(): self
    {
        return new self();
    }

    public function request(string $method, string $path, mixed $body, string $token): mixed
    {
        self::$calls++;
        if ($method !== 'POST' || $path !== '/rest/v1/rpc/mark_patient_notifications_read'
            || json_encode($body) !== '{}' || $token !== 'mock-patient-token') {
            throw new LogicException('Unexpected bulk RPC request.');
        }
        if (self::$response instanceof SupabaseException) {
            throw self::$response;
        }
        return self::$response;
    }
}

$source = file_get_contents(__DIR__ . '/../app/services/patient-service.php');
$dependency = "require_once __DIR__ . '/supabase-client.php';";
if ($source === false || !str_starts_with($source, '<?php') || substr_count($source, $dependency) !== 1) {
    throw new RuntimeException('Unable to load PatientService with the mock transport.');
}
eval(str_replace($dependency, '', substr($source, 5)));

$_SESSION['auth'] = ['id' => 'fixture-patient', 'access' => 'mock-patient-token'];
$service = new PatientService([
    'id' => 'fixture-patient',
    'role' => 'patient',
    'status' => 'active',
    'must_change_password' => false,
]);

$cases = [
    'multiple affected' => [3, 3],
    'single affected' => [1, 1],
    'zero affected' => [0, 0],
    'more than the visible limit' => [75, 75],
    'negative affected' => [-1, 'unconfirmed'],
    'fractional affected' => [1.5, 'unconfirmed'],
    'numeric string' => ['3', 'unconfirmed'],
    'boolean' => [true, 'unconfirmed'],
    'array' => [[3], 'unconfirmed'],
    'missing response' => [null, 'unconfirmed'],
    'missing RPC' => [new SupabaseException('PGRST202', 404), 'unavailable'],
    'missing function' => [new SupabaseException('42883'), 'unavailable'],
    'permission denied' => [new SupabaseException('42501', 403), 'unavailable'],
    'session unauthorized' => [new SupabaseException(null, 401), 'unavailable'],
    'network failure' => [new SupabaseException(), 'unconfirmed'],
    'gateway failure' => [new SupabaseException(null, 502), 'unconfirmed'],
];

foreach ($cases as $label => [$response, $expected]) {
    SupabaseClient::$calls = 0;
    SupabaseClient::$response = $response;
    if ($service->markAllNotificationsAsRead() !== $expected || SupabaseClient::$calls !== 1) {
        throw new RuntimeException("Bulk notification case failed: $label");
    }
    echo "PASS $label\n";
}
