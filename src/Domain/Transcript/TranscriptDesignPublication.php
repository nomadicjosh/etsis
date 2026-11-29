<?php

declare(strict_types=1);

namespace Domain\Transcript;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptDesign;

final class TranscriptDesignPublication extends EventSourcedAggregate
{
    public const array FIELDS = [
        "definition",
        "operation_id",
        "intent",
        "basis_hash",
    ];

    public static function validate(array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        TranscriptDesign::validate($p["definition"]);
        new EntityId($p["operation_id"]);
        if (
            !is_string($p["basis_hash"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["basis_hash"]) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_string($p["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
