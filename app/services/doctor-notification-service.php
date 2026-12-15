<?php

declare(strict_types=1);

require_once __DIR__ . '/../views/availability-shared.php';
require_once __DIR__ . '/doctor-dashboard-service.php';

final class DoctorNotificationService
{
    public const PAGE_SIZE = 25;
    private const REMINDERS = 'appointment_reminder,upcoming_appointment_reminder,appointment_confirmation_reminder';
    private const APPOINTMENTS = 'appointment_created,appointment_confirmed,appointment_cancelled,appointment_rescheduled,reschedule_requested,reschedule_approved,reschedule_rejected,reschedule_expired,reschedule_withdrawn';

    private array $scope;

    public function __construct(string $accountId)
    {
        $this->scope = ['recipient_id' => 'eq.' . $accountId];
    }

    private function rows(array $query): array
    {
        $rows = availabilityRequest('GET', 'notifications?' . http_build_query($this->scope + $query));
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SupabaseException('Invalid doctor notification response');
        }
        return $rows;
    }

    public function list(string $filter, int $page): array
    {
        $conditions = match ($filter) {
            'unread' => ['is_read' => 'eq.false'],
            'read' => ['is_read' => 'eq.true'],
            'reminders' => ['type' => 'in.(' . self::REMINDERS . ')'],
            'appointments' => [
                'type' => 'not.in.(' . self::REMINDERS . ')',
                'or' => '(reference_type.eq.appointment,type.in.(' . self::APPOINTMENTS . '))',
            ],
            'system' => [
                'type' => 'not.in.(' . self::APPOINTMENTS . ',' . self::REMINDERS . ')',
                'or' => '(reference_type.is.null,reference_type.neq.appointment)',
            ],
            default => [],
        };

        return $this->rows($conditions + [
            'select' => 'id,type,title,message,created_at,is_read,reference_type,reference_id',
            'order' => 'created_at.desc,id.desc',
            'limit' => self::PAGE_SIZE + 1,
            'offset' => ($page - 1) * self::PAGE_SIZE,
        ]);
    }

    public function counts(): array
    {
        $unread = doctorDashboardUnread($this->scope);
        $read = doctorNotificationCount($this->scope + ['is_read' => 'eq.true']);
        return ['total' => $read + $unread, 'unread' => $unread, 'read' => $read];
    }

    public function appointmentCodes(array $notifications, string $accountId): array
    {
        $ids = [];
        foreach ($notifications as $row) {
            if ($row['reference_type'] === 'appointment' && availabilityUuid($row['reference_id'] ?? '') !== null) {
                $ids[$row['reference_id']] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        $profile = doctorDashboardProfile($accountId);
        if ($profile === null) {
            return [];
        }
        $rows = availabilityRequest('GET', 'appointments?' . http_build_query([
            'select' => 'id,appointment_code',
            'doctor_id' => 'eq.' . $profile['id'],
            'id' => 'in.(' . implode(',', array_keys($ids)) . ')',
        ]));
        return array_column($rows, 'appointment_code', 'id');
    }

    public function markRead(string $id): void
    {
        $query = ['select' => 'is_read', 'id' => 'eq.' . $id, 'limit' => 1];
        $row = $this->rows($query)[0] ?? null;
        if ($row === null) {
            throw new SupabaseException('Doctor notification unavailable');
        }
        if (!$row['is_read']) {
            availabilityRpc('mark_doctor_module_notification_read', ['notification' => $id]);
            if (($this->rows($query)[0]['is_read'] ?? false) !== true) {
                throw new SupabaseException('Doctor notification update could not be confirmed');
            }
        }
    }

    public function markAllRead(): void
    {
        // A fixed cutoff keeps later arrivals unread. Advance by ID without offsetting a changing unread list.
        $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $unread = ['is_read' => 'eq.false', 'created_at' => 'lte.' . $cutoff->format('Y-m-d\TH:i:s.u\Z')];
        $cursor = [];
        do {
            $rows = $this->rows($unread + $cursor + ['select' => 'id', 'order' => 'id.asc', 'limit' => 100]);
            foreach ($rows as $row) {
                availabilityRpc('mark_doctor_module_notification_read', ['notification' => $row['id']]);
                $cursor = ['id' => 'gt.' . $row['id']];
            }
        } while (count($rows) === 100);

        if ($this->rows($unread + ['select' => 'id', 'limit' => 1]) !== []) {
            throw new SupabaseException('Doctor notification updates could not be confirmed');
        }
    }
}
