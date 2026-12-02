<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

/** A private discovery view; recorded outcomes never grant payment or establish bank settlement. */
final class FederalExchangeQueue
{
    public const array DUTIES = [
        'sis:aid:exchange:read', 'sis:aid:read', 'sis:aid:eligibility:read', 'sis:student:read',
        'sis:isir:read', 'sis:aid:sap:read', 'sis:aid:costs:read', 'sis:finance:read',
    ];
    public const array FILTERS = [
        'pending', 'handoff', 'dispatch', 'transfer', 'response', 'review', 'recorded', 'all',
    ];

    public static function kind(#[\SensitiveParameter] array $item): string
    {
        foreach (['rejection', 'retry', 'correction_reconciliation', 'web_reconciliation'] as $kind) {
            $key = in_array($kind, ['rejection', 'retry'], true)
            ? $kind . '_resolution_current' : $kind . '_current';
            if ($item[$key] === false) {
                return 'review';
            }
        }
        return match ($item['status']) {
            'prepared' => $item['transport'] === 'saig' ? 'handoff' : 'dispatch',
            'handed_off' => 'transfer',
            'transferred', 'received' => 'response',
            'review_required', 'web_review_required' => 'review',
            'accepted', 'released', 'resolved_rejection', 'resolved_retry',
            'corrected_reconciled', 'web_reconciled' => 'recorded',
            default => throw new \Domain\Shared\EventSourcing\CorruptHistoryException(),
        };
    }

    public static function item(#[\SensitiveParameter] array $item, #[\SensitiveParameter] array $scope): array
    {
        return array_intersect_key($item, array_flip([
            'id', 'version', 'student_id', 'year', 'status', 'purpose', 'transport', 'prepared_on',
        ])) + [
            'queue_kind' => self::kind($item), 'document_id' => $item['file']['external_id'],
            'student' => ['institutional_id' => $scope['identity'][1],
                'name' => trim($scope['identity'][2] . ' ' . $scope['identity'][3])],
        ];
    }
}
