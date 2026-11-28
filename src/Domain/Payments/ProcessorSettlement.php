<?php

declare(strict_types=1);

namespace Domain\Payments;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\ValueObject\EntityId;

final class ProcessorSettlement extends EventSourcedAggregate
{
    public const array FIELDS = ["definition", "operation_id", "intent"];

    public static function validate(array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        SettlementSchema::definition($p["definition"]);
        new EntityId($p["operation_id"]);
        if (
            !is_string($p["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
