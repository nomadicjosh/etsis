<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/** Actual independent CEU decisions accepted during this withdrawal, preserved rather than re-awarded. */
final readonly class ReinstatementCeuPreservation
{
    public array $facts;

    public function __construct(array $facts)
    {
        if (
            count($facts) !== 4 ||
            array_diff(array_keys($facts), [
                'withdrawal_decision_id', 'ceu_decision_id', 'decision_count', 'award',
            ]) !== [] ||
            !is_string($facts['withdrawal_decision_id'] ?? null) ||
            !is_string($facts['ceu_decision_id'] ?? null) ||
            $facts['withdrawal_decision_id'] === $facts['ceu_decision_id'] ||
            !is_int($facts['decision_count'] ?? null) ||
            $facts['decision_count'] < 1 || $facts['decision_count'] > 2147483646 ||
            !is_array($facts['award'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        new EntityId($facts['withdrawal_decision_id']);
        new EntityId($facts['ceu_decision_id']);
        $award = new EarnedCeus($facts['award'])->facts;
        ksort($award);
        $this->facts = [
            'withdrawal_decision_id' => $facts['withdrawal_decision_id'],
            'ceu_decision_id' => $facts['ceu_decision_id'],
            'decision_count' => $facts['decision_count'],
            'award' => $award,
        ];
    }

    /** Ordinary history/review readers receive quantities and dates, without protected decision identities. */
    public function summary(): array
    {
        return ['decision_count' => $this->facts['decision_count'], 'award' => $this->facts['award']];
    }
}
