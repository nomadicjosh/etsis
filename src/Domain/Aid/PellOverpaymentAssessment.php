<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class PellOverpaymentAssessment extends EventSourcedAggregate
{
    public const array FIELDS = ['definition', 'operation_id', 'intent', 'basis_hash', 'input_hash'];

    public static function validate(array $payload): void
    {
        LedgerSchema::keys($payload, self::FIELDS);
        PellOverpaymentRules::validate($payload['definition']);
        new EntityId($payload['operation_id']);
        foreach (['intent', 'basis_hash', 'input_hash'] as $key) {
            if (!is_string($payload[$key]) || preg_match('/^[a-f0-9]{64}$/D', $payload[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
