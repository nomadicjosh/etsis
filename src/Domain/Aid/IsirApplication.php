<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class IsirApplication extends EventSourcedAggregate
{
    public const array FIELDS = ['action', 'data', 'operation_id', 'intent'];

    public static function validate(array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        IsirSchema::action($p['action'], $p['data']);
        new EntityId($p['operation_id']);
        if (!is_string($p['intent']) || preg_match('/^[a-f0-9]{64}$/D', $p['intent']) !== 1) {
            throw new \InvalidArgumentException();
        }
    }
}
