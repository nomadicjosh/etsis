<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class PellAward extends EventSourcedAggregate
{
    public const array FIELDS = [
        "definition",
        "kind",
        "operation_id",
        "intent",
        "basis_hash",
        "input_hash",
    ];

    public static function validate(#[\SensitiveParameter] array $payload): void
    {
        LedgerSchema::keys($payload, self::FIELDS);
        PellAwardRules::validate($payload["definition"]);
        if (
            !in_array($payload['kind'], [
            'authorize', 'cancel', 'link_exchange', 'disburse', 'link_cash', 'revise_paid', 'allocate_paid',
            ], true)
        ) {
            throw new \InvalidArgumentException();
        }
        new EntityId($payload["operation_id"]);
        foreach (["intent", "basis_hash", "input_hash"] as $key) {
            if (
                !is_string($payload[$key]) ||
                preg_match('/^[a-f0-9]{64}$/D', $payload[$key]) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
