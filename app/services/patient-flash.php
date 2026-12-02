<?php

declare(strict_types=1);

/**
 * Reusable Patient-scoped PRG flash message and UI feedback contract.
 * Messages are bound to the authenticated account ID, consumed once, and escaped before output.
 */
final class PatientFlash
{
    private const SESSION_KEY = 'patient_ui_flash';
    private const ALLOWED_TYPES = ['success', 'error', 'warning', 'info'];
    private const ALLOWED_MODES = ['toast', 'modal'];

    public static function push(
        string $accountId,
        string $type,
        string $title,
        string $message,
        string $mode = 'toast',
        bool $persistent = false
    ): void {
        if ($accountId === '') {
            return;
        }
        $normalizedType = in_array($type, self::ALLOWED_TYPES, true) ? $type : 'info';
        $normalizedMode = in_array($mode, self::ALLOWED_MODES, true) ? $mode : 'toast';

        $queue = $_SESSION[self::SESSION_KEY] ?? [];
        if (!is_array($queue)) {
            $queue = [];
        }

        $queue[] = [
            'account' => $accountId,
            'type' => $normalizedType,
            'mode' => $normalizedMode,
            'title' => trim($title),
            'message' => trim($message),
            'persistent' => $persistent || $normalizedType === 'error',
        ];

        $_SESSION[self::SESSION_KEY] = array_slice($queue, -5);
    }

    /**
     * Consume and return all flash messages belonging to the given account ID once.
     *
     * @return list<array{type: string, mode: string, title: string, message: string, persistent: bool}>
     */
    public static function consume(string $accountId): array
    {
        $queue = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($queue) || $accountId === '') {
            return [];
        }

        $items = [];
        $seen = [];
        foreach ($queue as $entry) {
            if (!is_array($entry) || ($entry['account'] ?? null) !== $accountId) {
                continue;
            }
            $type = in_array($entry['type'] ?? '', self::ALLOWED_TYPES, true) ? (string) $entry['type'] : 'info';
            $mode = in_array($entry['mode'] ?? '', self::ALLOWED_MODES, true) ? (string) $entry['mode'] : 'toast';
            $title = trim((string) ($entry['title'] ?? ''));
            $message = trim((string) ($entry['message'] ?? ''));
            if ($title === '' && $message === '') {
                continue;
            }
            $dedupeKey = $type . '|' . $mode . '|' . $title . '|' . $message;
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;
            $items[] = [
                'type' => $type,
                'mode' => $mode,
                'title' => $title,
                'message' => $message,
                'persistent' => (bool) ($entry['persistent'] ?? ($type === 'error')),
            ];
        }

        return $items;
    }

    /**
     * Render the JSON payload script tag and live toast region for Patient pages.
     *
     * @param list<array{type: string, mode: string, title: string, message: string, persistent: bool}> $extraMessages
     */
    public static function renderContainer(string $accountId, array $extraMessages = []): string
    {
        $messages = array_merge(self::consume($accountId), $extraMessages);
        $json = json_encode($messages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $json = '[]';
        }

        return '<div id="patient-toast-region" class="patient-toast-region" aria-live="polite" aria-atomic="false"></div>'
            . "\n"
            . '<script id="patient-flash-payload" type="application/json">' . $json . '</script>';
    }
}
