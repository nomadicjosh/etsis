<?php

declare(strict_types=1);

namespace Domain\AcademicRecord;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\AcademicRecord\Event\ArchivedCeuAwardWasCorrected;
use Domain\AcademicRecord\ValueObject\EarnedCeus;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\ValueObject\EntityId;

/** Corrections to the historical statement of a previously revoked CEU award. */
final class ArchivedCeuAward extends EventSourcedAggregate
{
    public const string STREAM = 'archived_ceu_award';
    public const array FIELDS = ['decision_id', 'previous_decision_id', 'source', 'before', 'after'];

    private const array SOURCE_IDS = [
        'award_decision_id',
        'student_id',
        'section_id',
        'enrollment_id',
        'credit_id',
        'revocation_decision_id',
        'enrollment_closure_event_id',
        'academic_drop_decision_id',
    ];

    private ?array $source = null;
    private ?string $decision = null;
    private ?array $award = null;

    public static function validate(array $payload): void
    {
        if (
            count($payload) !== count(self::FIELDS) ||
            array_diff(array_keys($payload), self::FIELDS) !== [] ||
            !is_string($payload['decision_id'] ?? null) ||
            ($payload['previous_decision_id'] !== null && !is_string($payload['previous_decision_id'])) ||
            !is_array($payload['source']) || !is_array($payload['before']) || !is_array($payload['after'])
        ) {
            throw new CorruptHistoryException();
        }
        $source = $payload['source'];
        if (
            count($source) !== count(self::SOURCE_IDS) + 2 ||
            !is_array($source['award'] ?? null) ||
            !is_string($source['award_effective_at'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        $effective = \DateTimeImmutable::createFromFormat(DATE_ATOM, $source['award_effective_at']);
        if ($effective === false || $effective->format(DATE_ATOM) !== $source['award_effective_at']) {
            throw new CorruptHistoryException();
        }
        foreach (self::SOURCE_IDS as $field) {
            if (!is_string($source[$field] ?? null)) {
                throw new CorruptHistoryException();
            }
            new EntityId($source[$field]);
        }
        $original = new EarnedCeus($source['award']);
        foreach ([$payload['before'], $payload['after']] as $facts) {
            $corrected = new EarnedCeus($facts);
            if (
                $corrected->facts['earned_milli'] === null ||
                $corrected->facts['offered_milli'] !== $original->facts['offered_milli'] ||
                $corrected->facts['section_version_id'] !== $original->facts['section_version_id'] ||
                $corrected->facts['completed_on'] > $effective->format('Y-m-d')
            ) {
                throw new CorruptHistoryException();
            }
        }
        new EntityId($payload['decision_id']);
        if ($payload['previous_decision_id'] !== null) {
            new EntityId($payload['previous_decision_id']);
        }
        if (
            $original->facts['earned_milli'] === null ||
            $payload['decision_id'] === $payload['previous_decision_id'] ||
            $payload['decision_id'] === $source['award_decision_id'] ||
            $payload['decision_id'] === $source['revocation_decision_id'] ||
            $source['award_decision_id'] === $source['revocation_decision_id'] ||
            EarnedCeus::same($payload['before'], $payload['after'])
        ) {
            throw new CorruptHistoryException();
        }
    }

    public static function validateContext(array $payload, EventContext $context, EntityId $operation): void
    {
        if (
            $context->origin !== 'command' ||
            $context->actor === null ||
            $context->effectiveAt?->format(DATE_ATOM) !== $payload['source']['award_effective_at'] ||
            $context->reason === null ||
            mb_strlen($context->reason) > 1000 ||
            $operation->value !== $payload['decision_id'] ||
            $context->correlation?->value !== $operation->value ||
            $context->causation?->value !== ($payload['previous_decision_id'] ??
                $payload['source']['award_decision_id'])
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function acceptHistorical(ArchivedCeuAwardWasCorrected $event): void
    {
        if (!$event->aggregateId()->equals($this->aggregateId()) || $event->playhead() !== $this->playhead() + 1) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public function whenArchivedCeuAwardWasCorrected(ArchivedCeuAwardWasCorrected $event): void
    {
        $payload = $event->payload();
        self::validate($payload);
        $source = $payload['source'];
        if (
            $source['award_decision_id'] !== (string) $this->aggregateId() ||
            $payload['previous_decision_id'] !== $this->decision ||
            ($this->source !== null && $this->source != $source) ||
            !EarnedCeus::same($payload['before'], $this->award ?? $source['award'])
        ) {
            throw new CorruptHistoryException();
        }
        $this->source = $source;
        $this->decision = $payload['decision_id'];
        $this->award = $payload['after'];
    }

    public function source(): ?array
    {
        return $this->source;
    }

    public function decision(): ?string
    {
        return $this->decision;
    }

    public function award(): ?array
    {
        return $this->award;
    }
}
