<?php

declare(strict_types=1);

namespace Domain\Payments;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\ValueObject\StatementCloseRules;
use Domain\Shared\ValueObject\EntityId;

final class StatementCertification extends EventSourcedAggregate
{
    public const array FIELDS = ['definition', 'operation_id', 'intent', 'input_hash'];

    public static function validate(#[\SensitiveParameter] array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        StatementCloseRules::definition($p['definition']);
        new EntityId($p['operation_id']);
        if (
            !is_string($p['intent']) || preg_match('/^[a-f0-9]{64}$/D', $p['intent']) !== 1 ||
            !is_string($p['input_hash']) || preg_match('/^[a-f0-9]{64}$/D', $p['input_hash']) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
