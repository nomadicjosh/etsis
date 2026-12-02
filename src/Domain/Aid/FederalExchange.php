<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class FederalExchange extends EventSourcedAggregate
{
    public const array FIELDS = [
        "action",
        "operation_id",
        "basis_hash",
        "input_hash",
        "intent",
    ];

    public static function validate(#[\SensitiveParameter] array $payload): void
    {
        LedgerSchema::keys($payload, self::FIELDS);
        FederalExchangeRules::action($payload["action"]);
        new EntityId($payload["operation_id"]);
        foreach (["basis_hash", "input_hash", "intent"] as $key) {
            if (
                !is_string($payload[$key]) ||
                preg_match('/^[a-f0-9]{64}$/D', $payload[$key]) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
