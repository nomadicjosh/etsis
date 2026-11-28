<?php

declare(strict_types=1);

namespace Domain\Tuition\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final readonly class RefundCredit
{
    public function __construct(public array $facts)
    {
        LedgerSchema::keys($facts, [
            "bill_id",
            "case_id",
            "event_id",
            "enrollment_id",
            "source_id",
            "minor",
        ]);
        foreach (
            ["bill_id", "case_id", "event_id", "enrollment_id", "source_id"] as $key
        ) {
            new EntityId($facts[$key]);
        }
        if (
            !is_int($facts["minor"]) ||
            $facts["minor"] < 1 ||
            $facts["minor"] > Money::MAX_MINOR
        ) {
            throw new \InvalidArgumentException(
                "Retain the exact positive refund credit.",
            );
        }
    }
}
