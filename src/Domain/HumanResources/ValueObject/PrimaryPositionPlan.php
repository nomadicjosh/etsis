<?php

declare(strict_types=1);

namespace Domain\HumanResources\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\HumanResources\EmployeePosition;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/** A present scheduling/cancellation decision with a separate intended calendar date. */
final class PrimaryPositionPlan
{
    public const array FIELDS = ['operation_id', 'previous_operation_id', 'employee_id', 'version', 'action',
        'recorded_on', 'effective_on', 'selection', 'replaces_operation_id',
        'source_revision', 'review_revision', 'intent'];

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            LedgerSchema::keys($data, self::FIELDS);
            foreach (['operation_id', 'employee_id'] as $key) {
                new EntityId($data[$key]);
            }
            foreach (['previous_operation_id', 'replaces_operation_id'] as $key) {
                if ($data[$key] !== null) {
                    new EntityId($data[$key]);
                }
            }
            if (
                !in_array($data['action'], ['scheduled', 'cancelled'], true)
                || !is_int($data['version']) || $data['version'] < 1 || $data['version'] > 2000
                || ($data['action'] === 'cancelled' && $data['replaces_operation_id'] === null)
            ) {
                throw new CorruptHistoryException();
            }
            EmployeePosition::date($data['recorded_on'], 'recorded_on');
            EmployeePosition::date($data['effective_on'], 'effective_on');
            if ($data['effective_on'] <= $data['recorded_on']) {
                throw new CorruptHistoryException();
            }
            $designation = new PrimaryPosition(
                new EntityId($data['employee_id']),
                $data['selection'],
                $data['version'],
            );
            if (
                $designation->selection !== null && ($designation->selection['from'] > $data['effective_on']
                || ($designation->selection['through'] !== null
                    && $designation->selection['through'] < $data['effective_on']))
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['source_revision', 'review_revision', 'intent'] as $key) {
                if (!is_string($data[$key]) || preg_match('/^[a-f0-9]{64}$/D', $data[$key]) !== 1) {
                    throw new CorruptHistoryException();
                }
            }
            if ($data['review_revision'] !== hash('sha256', $data['intent'] . ':' . $data['source_revision'])) {
                throw new CorruptHistoryException();
            }
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public static function intent(
        EntityId $employee,
        EntityId $actor,
        int $version,
        string $action,
        ?EntityId $position,
        ?int $positionVersion,
        ?string $effectiveOn,
        #[\SensitiveParameter] string $reason,
    ): string {
        return hash('sha256', json_encode([$employee->value, $actor->value, $version, $action,
            $position?->value, $positionVersion, $effectiveOn, DefinitionRules::reason($reason)], JSON_THROW_ON_ERROR));
    }
}
