<?php

declare(strict_types=1);

namespace Domain\Import;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Import\Event\ImportedStudentRecordWasCorrected;
use Domain\Import\Event\ImportedStudentRecordWasRejected;
use Domain\Import\Event\ImportedStudentRecordWasVerified;
use Domain\Import\Event\StudentRecordWasImported;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * One student record brought in from another system. Its events say what was imported, from which source, by whom
 * and when; they never claim the student was admitted or matriculated in this system, and they are recorded when
 * staff confirmed the import, not backdated. Verification is a separate staff decision that creates the student.
 */
final class ImportedStudentRecord extends EventSourcedAggregate
{
    public const string STREAM = 'imported_student_record';
    public const array STATUSES = ['active', 'inactive', 'withdrawn', 'graduated'];
    public const array FACTS = ['program_id', 'start_term_id', 'status', 'end_term_id'];
    public const array FIELDS = [
        StudentRecordWasImported::class => [
            'decision_id', 'source', 'source_record', 'job_id', 'person_id', 'person_created', 'facts',
        ],
        ImportedStudentRecordWasCorrected::class => ['decision_id', 'previous_decision_id', 'before', 'after'],
        ImportedStudentRecordWasVerified::class => [
            'decision_id', 'previous_decision_id', 'student_id', 'assignment_id', 'facts',
        ],
        ImportedStudentRecordWasRejected::class => ['decision_id', 'previous_decision_id'],
    ];

    private ?string $decision = null;
    private ?array $facts = null;
    private ?string $person = null;
    private string $state = 'unverified';

    /** @param array<string,mixed> $payload */
    public static function validate(string $class, array $payload): void
    {
        $fields = self::FIELDS[$class] ?? throw new CorruptHistoryException();
        if (count($payload) !== count($fields) || array_diff(array_keys($payload), $fields) !== []) {
            throw new CorruptHistoryException();
        }
        self::id($payload['decision_id']);
        if (array_key_exists('previous_decision_id', $payload)) {
            self::id($payload['previous_decision_id']);
        }
        if ($class === StudentRecordWasImported::class) {
            if (
                !is_string($payload['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $payload['source']) !== 1 ||
                !is_string($payload['source_record']) || $payload['source_record'] === '' ||
                mb_strlen($payload['source_record']) > 80 || !is_bool($payload['person_created'])
            ) {
                throw new CorruptHistoryException();
            }
            self::id($payload['job_id']);
            self::id($payload['person_id']);
            self::facts($payload['facts']);
        } elseif ($class === ImportedStudentRecordWasCorrected::class) {
            self::facts($payload['before']);
            self::facts($payload['after']);
            if ($payload['before'] === $payload['after']) {
                throw new CorruptHistoryException();
            }
        } elseif ($class === ImportedStudentRecordWasVerified::class) {
            self::id($payload['student_id']);
            self::id($payload['assignment_id']);
            self::facts($payload['facts']);
        }
    }

    /** @param mixed $facts */
    public static function facts(mixed $facts): void
    {
        if (
            !is_array($facts) || count($facts) !== count(self::FACTS) ||
            array_diff(array_keys($facts), self::FACTS) !== [] ||
            !in_array($facts['status'], self::STATUSES, true)
        ) {
            throw new CorruptHistoryException();
        }
        self::id($facts['program_id']);
        self::id($facts['start_term_id']);
        if ($facts['end_term_id'] !== null) {
            self::id($facts['end_term_id']);
        }
    }

    private static function id(mixed $value): void
    {
        if (!is_string($value)) {
            throw new CorruptHistoryException();
        }
        try {
            new EntityId($value);
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function acceptHistorical(#[\SensitiveParameter] DomainEvent $event): void
    {
        if (!$event->aggregateId()->equals($this->aggregateId()) || $event->playhead() !== $this->playhead() + 1) {
            throw new CorruptHistoryException();
        }
        self::validate($event::class, $event->payload());
        $payload = $event->payload();
        if (($payload['previous_decision_id'] ?? null) !== $this->decision && $this->decision !== null) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public function whenStudentRecordWasImported(StudentRecordWasImported $event): void
    {
        if ($this->decision !== null) {
            throw new CorruptHistoryException();
        }
        $payload = $event->payload();
        $this->decision = $payload['decision_id'];
        $this->person = $payload['person_id'];
        $this->facts = self::ordered($payload['facts']);
    }

    public function whenImportedStudentRecordWasCorrected(ImportedStudentRecordWasCorrected $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['before']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->facts = self::ordered($payload['after']);
    }

    public function whenImportedStudentRecordWasVerified(ImportedStudentRecordWasVerified $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['facts']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->state = 'verified';
    }

    public function whenImportedStudentRecordWasRejected(ImportedStudentRecordWasRejected $event): void
    {
        if ($this->state !== 'unverified') {
            throw new CorruptHistoryException();
        }
        $this->decision = $event->payload()['decision_id'];
        $this->state = 'rejected';
    }

    /** Stored payloads keep their keys in canonical order; compare facts in the declared order.
     * @param array<string,mixed> $facts
     * @return array<string,mixed> */
    public static function ordered(array $facts): array
    {
        return array_merge(array_fill_keys(self::FACTS, null), $facts);
    }

    public function decision(): ?string
    {
        return $this->decision;
    }

    /** @return array<string,mixed>|null */
    public function currentFacts(): ?array
    {
        return $this->facts;
    }

    public function person(): ?string
    {
        return $this->person;
    }

    public function state(): string
    {
        return $this->state;
    }
}
