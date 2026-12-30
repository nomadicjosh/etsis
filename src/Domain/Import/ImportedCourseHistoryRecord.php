<?php

declare(strict_types=1);

namespace Domain\Import;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Import\Event\CourseHistoryWasImported;
use Domain\Import\Event\ImportedCourseHistoryWasCorrected;
use Domain\Import\Event\ImportedCourseHistoryWasRejected;
use Domain\Import\Event\ImportedCourseHistoryWasVerified;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * One past course grade or transfer credit brought in from another system for a verified student. Its events say
 * what was imported, from which source, by whom and when, recorded when staff confirmed the import and never
 * backdated. Until staff verify it, it counts nowhere. Verification names the academic credit it became.
 */
final class ImportedCourseHistoryRecord extends EventSourcedAggregate
{
    public const string STREAM = 'imported_course_history';
    public const array KINDS = ['course', 'transfer'];
    public const array FACTS = [
        'kind', 'student_id', 'assignment_id', 'term_id', 'course_id', 'attempted_milli', 'grade_code',
        'institution_name', 'institution_code', 'institution_id', 'external_course_code', 'external_course_title',
        'recorded_grade', 'completed_on',
    ];
    public const array FIELDS = [
        CourseHistoryWasImported::class => ['decision_id', 'source', 'source_record', 'job_id', 'facts'],
        ImportedCourseHistoryWasCorrected::class => ['decision_id', 'previous_decision_id', 'before', 'after'],
        ImportedCourseHistoryWasVerified::class => ['decision_id', 'previous_decision_id', 'credit_id', 'facts'],
        ImportedCourseHistoryWasRejected::class => ['decision_id', 'previous_decision_id'],
    ];

    private ?string $decision = null;
    /** @var array<string,mixed>|null */
    private ?array $facts = null;
    private string $state = 'unverified';
    private ?string $credit = null;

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
        if ($class === CourseHistoryWasImported::class) {
            if (
                !is_string($payload['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $payload['source']) !== 1 ||
                !is_string($payload['source_record']) || trim($payload['source_record']) === '' ||
                mb_strlen($payload['source_record']) > 80
            ) {
                throw new CorruptHistoryException();
            }
            self::id($payload['job_id']);
            self::facts($payload['facts']);
        } elseif ($class === ImportedCourseHistoryWasCorrected::class) {
            self::facts($payload['before']);
            self::facts($payload['after']);
            if (
                self::ordered($payload['before']) === self::ordered($payload['after']) ||
                $payload['before']['kind'] !== $payload['after']['kind'] ||
                $payload['before']['student_id'] !== $payload['after']['student_id']
            ) {
                throw new CorruptHistoryException();
            }
        } elseif ($class === ImportedCourseHistoryWasVerified::class) {
            self::id($payload['credit_id']);
            self::facts($payload['facts']);
        }
    }

    /** @param mixed $facts */
    public static function facts(mixed $facts): void
    {
        if (
            !is_array($facts) || count($facts) !== count(self::FACTS) ||
            array_diff(array_keys($facts), self::FACTS) !== [] ||
            !in_array($facts['kind'], self::KINDS, true) ||
            !is_int($facts['attempted_milli']) || $facts['attempted_milli'] < 0 || $facts['attempted_milli'] > 999999 ||
            !is_string($facts['grade_code']) || preg_match('/^[A-Z0-9+.-]{1,12}$/D', $facts['grade_code']) !== 1
        ) {
            throw new CorruptHistoryException();
        }
        foreach (['student_id', 'assignment_id', 'term_id', 'course_id'] as $key) {
            self::id($facts[$key]);
        }
        $transfer = $facts['kind'] === 'transfer';
        $labels = ['institution_name' => 191, 'institution_code' => 96, 'external_course_code' => 96,
            'external_course_title' => 191, 'recorded_grade' => 40];
        foreach ($labels as $key => $max) {
            $value = $facts[$key];
            $required = $transfer && in_array($key, ['institution_name', 'external_course_code'], true);
            if ($value === null && !$required) {
                continue;
            }
            if (
                !$transfer || !is_string($value) || trim($value) === '' || mb_strlen($value) > $max ||
                preg_match('/[\x00-\x1F\x7F]/', $value) === 1
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($facts['institution_id'] !== null) {
            if (!$transfer) {
                throw new CorruptHistoryException();
            }
            self::id($facts['institution_id']);
        }
        if (
            ($transfer && (!is_string($facts['completed_on']) ||
                preg_match('/^\d{4}-\d{2}-\d{2}$/D', $facts['completed_on']) !== 1 ||
                $facts['attempted_milli'] < 1)) ||
            (!$transfer && $facts['completed_on'] !== null)
        ) {
            throw new CorruptHistoryException();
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

    public function whenCourseHistoryWasImported(CourseHistoryWasImported $event): void
    {
        if ($this->decision !== null) {
            throw new CorruptHistoryException();
        }
        $this->decision = $event->payload()['decision_id'];
        $this->facts = self::ordered($event->payload()['facts']);
    }

    public function whenImportedCourseHistoryWasCorrected(ImportedCourseHistoryWasCorrected $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['before']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->facts = self::ordered($payload['after']);
    }

    public function whenImportedCourseHistoryWasVerified(ImportedCourseHistoryWasVerified $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['facts']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->credit = $payload['credit_id'];
        $this->state = 'verified';
    }

    public function whenImportedCourseHistoryWasRejected(ImportedCourseHistoryWasRejected $event): void
    {
        if ($this->state !== 'unverified') {
            throw new CorruptHistoryException();
        }
        $this->decision = $event->payload()['decision_id'];
        $this->state = 'rejected';
    }

    /** @param array<string,mixed> $facts @return array<string,mixed> */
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

    public function state(): string
    {
        return $this->state;
    }

    public function credit(): ?string
    {
        return $this->credit;
    }
}
