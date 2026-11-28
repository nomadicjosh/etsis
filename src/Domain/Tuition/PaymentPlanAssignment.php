<?php

declare(strict_types=1);

namespace Domain\Tuition;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\ValueObject\PaymentPlanSchema;

final class PaymentPlanAssignment extends EventSourcedAggregate
{
    public const array FIELDS = ["definition", "operation_id", "intent"];
    public static function validate(array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        new EntityId($p["operation_id"]);
        PaymentPlanSchema::assignment($p["definition"]);
        if (
            !is_string($p["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) !== 1
        ) {
            throw new \InvalidArgumentException(
                "Retain the exact payment-plan decision.",
            );
        }
    }
}
