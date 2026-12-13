<?php

declare(strict_types=1);

namespace Domain\AcademicRecord;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\AcademicRecord\Event\ArchivedRegisteredCreditsWereCorrected;
use Domain\AcademicRecord\ValueObject\RegisteredCreditCorrection;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\ValueObject\EntityId;

/** Reviewed statements about an archived attempt, independent of the awarded credit and registration. */
final class RemovedAttemptArchive extends EventSourcedAggregate
{
    public const string STREAM = 'removed_attempt_archive';

    public const array FIELDS = [
        'decision_id',
        'previous_decision_id',
        'source',
        'previous_registered_milli',
        'registered_milli',
    ];

    private const array SOURCE_IDS = [
        'enrollment_id',
        'student_id',
        'section_id',
        'credit_id',
        'enrollment_closure_event_id',
        'academic_drop_decision_id',
    ];

    private ?array $source = null;
    private ?string $decision = null;
    private ?int $registeredMilli = null;

    public static function validate(array $payload): void
    {
        if (
            count($payload) !== count(self::FIELDS) ||
            array_diff(array_keys($payload), self::FIELDS) !== [] ||
            !array_key_exists('previous_decision_id', $payload) ||
            !is_array($payload['source'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        $source = $payload['source'];
        if (count($source) !== count(self::SOURCE_IDS) + 1) {
            throw new CorruptHistoryException();
        }
        foreach (self::SOURCE_IDS as $key) {
            if (!is_string($source[$key] ?? null)) {
                throw new CorruptHistoryException();
            }
            new EntityId($source[$key]);
        }
        if (
            !is_int($source['registered_milli_at_removal'] ?? null) ||
            $source['registered_milli_at_removal'] < 0 ||
            $source['registered_milli_at_removal'] > 2147483646
        ) {
            throw new CorruptHistoryException();
        }
        $correction = array_intersect_key($payload, array_flip(RegisteredCreditCorrection::FIELDS));
        if ($correction['previous_decision_id'] === null) {
            $correction['previous_decision_id'] = $source['academic_drop_decision_id'];
        }
        RegisteredCreditCorrection::validate($correction);
    }

    public function acceptHistorical(ArchivedRegisteredCreditsWereCorrected $event): void
    {
        if (!$event->aggregateId()->equals($this->aggregateId()) || $event->playhead() !== $this->playhead() + 1) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public static function validateContext(array $payload, EventContext $context, EntityId $operation): void
    {
        if (
            $context->origin !== 'command' ||
            $context->actor === null ||
            $context->effectiveAt === null ||
            $context->reason === null ||
            mb_strlen($context->reason) > 1000 ||
            $operation->value !== $payload['decision_id'] ||
            $context->correlation?->value !== $operation->value ||
            $context->causation?->value !== ($payload['previous_decision_id'] ??
                $payload['source']['academic_drop_decision_id'])
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function whenArchivedRegisteredCreditsWereCorrected(ArchivedRegisteredCreditsWereCorrected $event): void
    {
        $payload = $event->payload();
        self::validate($payload);
        $source = $payload['source'];
        if (
            $source['enrollment_id'] !== (string) $this->aggregateId() ||
            $payload['previous_decision_id'] !== $this->decision ||
            ($this->source !== null && $source != $this->source) ||
            $payload['previous_registered_milli'] !== ($this->registeredMilli ?? $source['registered_milli_at_removal'])
        ) {
            throw new CorruptHistoryException();
        }
        $this->source = $source;
        $this->decision = $payload['decision_id'];
        $this->registeredMilli = $payload['registered_milli'];
    }

    public function source(): ?array
    {
        return $this->source;
    }

    public function decision(): ?string
    {
        return $this->decision;
    }

    public function registeredMilli(): ?int
    {
        return $this->registeredMilli;
    }
}
