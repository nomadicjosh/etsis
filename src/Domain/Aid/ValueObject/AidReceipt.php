<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\ValueObject\EntityId;

/** A source-linked grant credit. It is neither external cash receipt nor a student refund authorization. */
final readonly class AidReceipt
{
    public function __construct(public array $facts)
    {
        LedgerSchema::keys($facts, [
            "package_id",
            "event_id",
            "fund_id",
            "minor",
            "currency",
            "liability",
        ]);
        foreach (["package_id", "event_id", "fund_id"] as $key) {
            new EntityId($facts[$key]);
        }
        LedgerSchema::account($facts["liability"]);
        if (!is_int($facts["minor"]) || $facts["minor"] < 1) {
            throw new \InvalidArgumentException();
        }
        new Money($facts["minor"], $facts["currency"]);
    }

    /** The Finance posting source carrying these exact facts. */
    public function accountSource(): \Domain\Finance\ValueObject\AccountSource
    {
        return new \Domain\Finance\ValueObject\AccountSource('aid_receipt', $this->facts);
    }

    public function operation(): EntityId
    {
        return self::forFund(
            new EntityId($this->facts["package_id"]),
            new EntityId($this->facts["fund_id"]),
        );
    }

    public static function forFund(EntityId $package, EntityId $fund): EntityId
    {
        return PublishedGradeId::forVersion(
            $package,
            "institutional-aid:" . $fund->value,
        );
    }
}
