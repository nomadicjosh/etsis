<?php

declare(strict_types=1);

namespace Domain\Transcript;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptCalculationDefinition;

final class TranscriptCalculationPublication extends EventSourcedAggregate
{
    public const string ID = '01K00000000000000000000TC0';

    public const array FIELDS = ['definition', 'operation_id', 'previous_operation_id', 'basis_hash', 'intent'];

    public static function validate(array $payload): void
    {
        LedgerSchema::keys($payload, self::FIELDS);
        if (!is_array($payload['definition']) || !is_string($payload['operation_id'])) {
            throw new \InvalidArgumentException();
        }
        TranscriptCalculationDefinition::validate($payload['definition']);
        new EntityId($payload['operation_id']);
        if ($payload['previous_operation_id'] !== null) {
            if (!is_string($payload['previous_operation_id'])) {
                throw new \InvalidArgumentException();
            }
            new EntityId($payload['previous_operation_id']);
        }
        foreach (['basis_hash', 'intent'] as $key) {
            if (!is_string($payload[$key]) || preg_match('/^[a-f0-9]{64}$/D', $payload[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
