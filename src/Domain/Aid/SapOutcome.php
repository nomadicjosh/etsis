<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\SapOutcomeRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class SapOutcome extends EventSourcedAggregate
{
    public const array FIELDS = ['definition', 'operation_id', 'intent', 'basis_hash', 'input_hash'];

    public static function validate(array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        SapOutcomeRules::validate($p['definition']);
        new EntityId($p['operation_id']);
        if ($p['definition']['kind'] === 'decision' && $p['definition']['notice_id'] !== $p['operation_id']) {
            throw new \InvalidArgumentException();
        }
        if (
            isset($p['definition']['result_notice_id']) &&
            $p['definition']['result_notice_id'] !== $p['operation_id']
        ) {
            throw new \InvalidArgumentException();
        }
        if ($p['definition']['kind'] === 'appeal_submitted' && $p['definition']['appeal_id'] !== $p['operation_id']) {
            throw new \InvalidArgumentException();
        }
        if (
            $p['definition']['kind'] === 'plan_reviewed' &&
            $p['definition']['decision']['notice_id'] !== $p['operation_id']
        ) {
            throw new \InvalidArgumentException();
        }
        foreach (['intent', 'basis_hash', 'input_hash'] as $key) {
            if (!is_string($p[$key]) || preg_match('/^[a-f0-9]{64}$/D', $p[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
