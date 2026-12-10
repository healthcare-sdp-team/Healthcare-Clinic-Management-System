<?php

declare(strict_types=1);

// Admin notifications: mirrors the notification methods of PatientService for the 'admin' role.
// Reads are limited to recipient_id = the signed-in administrator (also enforced by RLS); mark-read reuses the
// existing mark_doctor_module_notification_read RPC (recipient = auth.uid()); mark-all uses mark_admin_notifications_read.

class AdminNotificationService
{
    private SupabaseClient $client;
    private string $accessToken;
    private string $accountId;
    private ?int $cachedUnreadCount = null;
    private array $cachedNotificationsByLimit = [];

    public function __construct(array $account, ?SupabaseClient $client = null)
    {
        $session = $_SESSION['auth'] ?? [];
        if (
            ($account['role'] ?? null) !== 'admin' ||
            ($account['status'] ?? null) !== 'active' ||
            ($account['must_change_password'] ?? true) !== false ||
            empty($account['id']) ||
            !is_string($session['access'] ?? null) ||
            $session['access'] === '' ||
            ($session['id'] ?? null) !== $account['id']
        ) {
            throw new RuntimeException('Administrator authentication required.');
        }
        $this->client = $client ?? (function_exists('authGuardClient') ? authGuardClient() : null) ?? SupabaseClient::fromEnvironment();
        $this->accessToken = $session['access'];
        $this->accountId = $account['id'];
    }

    private function mutationClient(): SupabaseClient
    {
        // Fresh un-pooled client so libcurl never retries a mutation on a closed keep-alive socket.
        return SupabaseClient::fromEnvironment();
    }

    public static function isNotificationId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) === 1;
    }

    /** @return array{name:string,level:?string} */
    public function getIdentity(): array
    {
        $identity = $this->client->request('POST', '/rest/v1/rpc/admin_my_identity', new stdClass(), $this->accessToken);
        return ['name' => is_array($identity) ? (string) ($identity['name'] ?? 'Administrator') : 'Administrator',
            'level' => is_array($identity) ? ($identity['level'] ?? null) : null];
    }

    public function getNotifications(int $limit = 5): array
    {
        $limit = max(1, min($limit, 50));
        if (isset($this->cachedNotificationsByLimit[$limit])) {
            return $this->cachedNotificationsByLimit[$limit];
        }
        $query = http_build_query([
            'select' => 'id,type,title,message,reference_type,reference_id,is_read,created_at',
            'recipient_id' => 'eq.' . $this->accountId,
            'order' => 'created_at.desc,id.asc',
            'limit' => $limit,
        ], '', '&', PHP_QUERY_RFC3986);
        $notifications = $this->client->request('GET', '/rest/v1/notifications?' . $query, null, $this->accessToken);
        if (!is_array($notifications)) {
            throw new SupabaseException('Invalid notification response.');
        }
        return $this->cachedNotificationsByLimit[$limit] = $notifications;
    }

    public function getUnreadNotificationCount(): int
    {
        if ($this->cachedUnreadCount !== null) {
            return $this->cachedUnreadCount;
        }
        $query = http_build_query(['select' => 'id', 'recipient_id' => 'eq.' . $this->accountId, 'is_read' => 'eq.false', 'limit' => 1], '', '&', PHP_QUERY_RFC3986);
        $range = null;
        $this->client->request('GET', '/rest/v1/notifications?' . $query, null, $this->accessToken, 'count=exact', $range);
        if (!preg_match('~/([0-9]+)$~D', $range ?? '', $matches)) {
            throw new SupabaseException('Unread notification count unavailable.');
        }
        return $this->cachedUnreadCount = (int) $matches[1];
    }

    private function getOwnedNotificationReadStatus(string $id): ?bool
    {
        $query = http_build_query(['select' => 'id,recipient_id,is_read', 'id' => 'eq.' . $id, 'recipient_id' => 'eq.' . $this->accountId, 'limit' => 1], '', '&', PHP_QUERY_RFC3986);
        $rows = $this->client->request('GET', '/rest/v1/notifications?' . $query, null, $this->accessToken);
        if ($rows === []) {
            return null;
        }
        if (!is_array($rows) || !array_is_list($rows) || count($rows) !== 1 || ($rows[0]['id'] ?? null) !== $id
            || ($rows[0]['recipient_id'] ?? null) !== $this->accountId || !is_bool($rows[0]['is_read'] ?? null)) {
            throw new SupabaseException('Invalid notification status response.');
        }
        return $rows[0]['is_read'];
    }

    public function markNotificationAsRead(string $id): string
    {
        if (!self::isNotificationId($id)) {
            return 'invalid';
        }
        $id = strtolower($id);
        try {
            $isRead = $this->getOwnedNotificationReadStatus($id);
            if ($isRead === null) {
                return 'unavailable';
            }
            if ($isRead) {
                return 'already_read';
            }
            $result = $this->mutationClient()->request('POST', '/rest/v1/rpc/mark_doctor_module_notification_read', ['notification' => $id], $this->accessToken);
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return $result === null && $this->getOwnedNotificationReadStatus($id) === true ? 'read' : 'unconfirmed';
        } catch (SupabaseException $error) {
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return $error->apiCode === '42501' ? 'unavailable' : 'unconfirmed';
        }
    }

    public function markAllNotificationsAsRead(): int|string
    {
        try {
            $count = $this->mutationClient()->request('POST', '/rest/v1/rpc/mark_admin_notifications_read', new stdClass(), $this->accessToken);
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return is_int($count) && $count >= 0 ? $count : 'unconfirmed';
        } catch (SupabaseException $error) {
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return in_array($error->apiCode, ['42501', '42883', 'PGRST202'], true) || in_array($error->getCode(), [401, 403], true) ? 'unavailable' : 'unconfirmed';
        }
    }
}
