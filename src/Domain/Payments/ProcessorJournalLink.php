<?php

declare(strict_types=1);

namespace Domain\Payments;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

/** Actual journal allocations and releases, never another financial posting. */
final class ProcessorJournalLink extends EventSourcedAggregate
{
    public const array FIELDS = ['definition', 'operation_id', 'intent'];

    public static function validate(#[\SensitiveParameter] array $p): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        LedgerSchema::keys($p['definition'], ['journal_id', 'journal_event_id', 'settlement_id', 'linked',
            ...(isset($p['definition']['allocation']) ? ['allocation'] : [])]);
        if (isset($p['definition']['allocation'])) {
            $a = $p['definition']['allocation'];
            LedgerSchema::keys($a, ['claim_version', 'lines']);
            if (!is_int($a['claim_version']) || $a['claim_version'] < 1 || $a['claim_version'] > 63) {
                throw new \InvalidArgumentException();
            }
            \Domain\Payments\ValueObject\JournalAllocations::lines($a['lines']);
        }
        foreach (['journal_id', 'journal_event_id', 'settlement_id'] as $key) {
            new EntityId($p['definition'][$key]);
        }
        new EntityId($p['operation_id']);
        if (
            !is_bool($p['definition']['linked']) || !is_string($p['intent']) ||
            preg_match('/^[a-f0-9]{64}$/D', $p['intent']) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }
}
