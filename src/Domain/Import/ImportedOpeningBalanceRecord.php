<?php

declare(strict_types=1);

namespace Domain\Import;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Import\Event\ImportedOpeningBalanceWasCorrected;
use Domain\Import\Event\ImportedOpeningBalanceWasRejected;
use Domain\Import\Event\ImportedOpeningBalanceWasVerified;
use Domain\Import\Event\OpeningBalanceWasImported;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * One student's balance brought forward from another system, for one term and currency. Its events say what was
 * imported, from which source and worksheet, by whom and when, recorded when staff confirmed the import and never
 * backdated; the other system's cutover date is a fact. Until staff verify it, it is on no student account.
 * Verification names the one account posting it became (none for a zero balance).
 */
final class ImportedOpeningBalanceRecord extends EventSourcedAggregate
{
    public const string STREAM = 'imported_opening_balance';
    public const array FACTS = [
        'student_id', 'term_id', 'currency', 'amount_minor', 'as_of', 'memo', 'counterpart_id', 'worksheet',
    ];
    public const array FIELDS = [
        OpeningBalanceWasImported::class => ['decision_id', 'source', 'source_record', 'job_id', 'facts'],
        ImportedOpeningBalanceWasCorrected::class => ['decision_id', 'previous_decision_id', 'before', 'after'],
        ImportedOpeningBalanceWasVerified::class => ['decision_id', 'previous_decision_id', 'account_id',
            'operation_id', 'facts'],
        ImportedOpeningBalanceWasRejected::class => ['decision_id', 'previous_decision_id'],
    ];
    /** Money's supported range in minor units. */
    public const int MAX_MINOR = 2_000_000_000;

    private ?string $decision = null;
    /** @var array<string,mixed>|null */
    private ?array $facts = null;
    private string $state = 'unverified';
    private ?string $operation = null;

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
        if ($class === OpeningBalanceWasImported::class) {
            if (
                !is_string($payload['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $payload['source']) !== 1 ||
                !is_string($payload['source_record']) || trim($payload['source_record']) === '' ||
                mb_strlen($payload['source_record']) > 80
            ) {
                throw new CorruptHistoryException();
            }
            self::id($payload['job_id']);
            self::facts($payload['facts']);
        } elseif ($class === ImportedOpeningBalanceWasCorrected::class) {
            self::facts($payload['before']);
            self::facts($payload['after']);
            if (
                self::ordered($payload['before']) === self::ordered($payload['after']) ||
                $payload['before']['student_id'] !== $payload['after']['student_id']
            ) {
                throw new CorruptHistoryException();
            }
        } elseif ($class === ImportedOpeningBalanceWasVerified::class) {
            self::facts($payload['facts']);
            // A zero balance is verified as a fact with no account posting.
            if (($payload['facts']['amount_minor'] === 0) !== ($payload['account_id'] === null)) {
                throw new CorruptHistoryException();
            }
            if ($payload['account_id'] !== null) {
                self::id($payload['account_id']);
                self::id($payload['operation_id']);
            } elseif ($payload['operation_id'] !== null) {
                throw new CorruptHistoryException();
            }
        }
    }

    public static function facts(mixed $facts): void
    {
        if (
            !is_array($facts) ||
            count($facts) !== count(self::FACTS) ||
            array_diff(array_keys($facts), self::FACTS) !== [] ||
            !is_string($facts['currency']) ||
            preg_match('/^[A-Z]{3}$/D', $facts['currency']) !== 1 ||
            !is_int($facts['amount_minor']) ||
            abs($facts['amount_minor']) > self::MAX_MINOR ||
            !is_string($facts['as_of']) ||
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $facts['as_of']) !== 1 ||
            !is_string($facts['worksheet']) ||
            trim($facts['worksheet']) === '' ||
            mb_strlen($facts['worksheet']) > 80 ||
            preg_match('/[\x00-\x1F\x7F]/', $facts['worksheet']) === 1
        ) {
            throw new CorruptHistoryException();
        }
        self::id($facts['student_id']);
        self::id($facts['term_id']);
        if ($facts['counterpart_id'] !== null) {
            self::id($facts['counterpart_id']);
        }
        if (
            $facts['memo'] !== null && (!is_string($facts['memo']) || trim($facts['memo']) === '' ||
                mb_strlen($facts['memo']) > 191 || preg_match('/[\x00-\x1F\x7F]/', $facts['memo']) === 1)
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

    public function whenOpeningBalanceWasImported(OpeningBalanceWasImported $event): void
    {
        if ($this->decision !== null) {
            throw new CorruptHistoryException();
        }
        $this->decision = $event->payload()['decision_id'];
        $this->facts = self::ordered($event->payload()['facts']);
    }

    public function whenImportedOpeningBalanceWasCorrected(ImportedOpeningBalanceWasCorrected $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['before']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->facts = self::ordered($payload['after']);
    }

    public function whenImportedOpeningBalanceWasVerified(ImportedOpeningBalanceWasVerified $event): void
    {
        $payload = $event->payload();
        if ($this->state !== 'unverified' || self::ordered($payload['facts']) !== $this->facts) {
            throw new CorruptHistoryException();
        }
        $this->decision = $payload['decision_id'];
        $this->operation = $payload['operation_id'];
        $this->state = 'verified';
    }

    public function whenImportedOpeningBalanceWasRejected(ImportedOpeningBalanceWasRejected $event): void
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

    public function operation(): ?string
    {
        return $this->operation;
    }
}
