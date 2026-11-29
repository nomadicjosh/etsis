<?php

declare(strict_types=1);

namespace Domain\Shared\Operations;

final readonly class ConsolePolicy
{
    public const array ACTIONS = ['maintenance_down', 'maintenance_up', 'history_verify', 'documents_verify'];

    public function __construct(public bool $enabled = false)
    {
    }

    public static function revision(MaintenanceState $state): string
    {
        return $state->revision();
    }

    /** Only public, bounded summaries. Continuations remain in the encrypted server receipt. */
    public static function describe(array $receipt, ?int $now = null): array
    {
        $result = $receipt['result'];
        $status = $receipt['status'];
        if ($status === 'running' && $now !== null && $now - $receipt['created_at'] >= 30) {
            $status = 'uncertain';
        }
        return [
            'id' => $receipt['id'], 'action' => $receipt['action'], 'reason' => $receipt['reason'],
            'status' => $status, 'created_at' => $receipt['created_at'],
            'result' => $result === null ? null : array_intersect_key($result, array_flip([
                'status', 'streams_completed', 'events_checked', 'inventory_rows_checked',
                'receipts_checked', 'receipt_events_checked', 'retry_after',
            ])),
            'can_continue' => $receipt['status'] === 'completed' && $receipt['action'] === 'history_verify'
                && is_string($result['next_cursor'] ?? null),
        ];
    }
}
