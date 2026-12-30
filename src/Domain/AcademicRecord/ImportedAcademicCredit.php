<?php

declare(strict_types=1);

namespace Domain\AcademicRecord;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\AcademicRecord\Event\ImportedAcademicCreditWasCorrected;
use Domain\AcademicRecord\Event\ImportedAcademicCreditWasEstablished;
use Domain\AcademicRecord\ValueObject\CreditSnapshot;
use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Coursework taken at this institution and recorded in an earlier system, accepted into the academic record when
 * staff verified the import. It is institutional credit with no registration or section behind it: the event says
 * so, names the source, the import record and job, and is recorded at verification time, never backdated. Later
 * changes are attributed, reasoned corrections; the accepted original stays in the history.
 */
final class ImportedAcademicCredit extends EventSourcedAggregate
{
    public const string STREAM = 'imported_academic_credit';
    public const array PROVENANCE = ['source', 'source_record', 'import_record_id', 'job_id', 'assignment_id',
        'term_code'];
    public const array FIELDS = [
        ImportedAcademicCreditWasEstablished::class => ['decision_id', 'credit', 'grade', 'provenance'],
        ImportedAcademicCreditWasCorrected::class => ['decision_id', 'previous_decision_id', 'attempted_milli',
            'grade'],
    ];

    private ?string $decision = null;
    /** @var array<string,mixed>|null */
    private ?array $credit = null;
    /** @var array<string,mixed>|null */
    private ?array $grade = null;
    /** @var array<string,mixed>|null */
    private ?array $provenance = null;
    /** @var array<string,mixed>|null */
    private ?array $original = null;

    /** @param array<string,mixed> $payload */
    public static function validate(string $class, array $payload): void
    {
        $fields = self::FIELDS[$class] ?? throw new CorruptHistoryException();
        if (count($payload) !== count($fields) || array_diff(array_keys($payload), $fields) !== []) {
            throw new CorruptHistoryException();
        }
        try {
            new EntityId($payload['decision_id']);
            if (!is_array($payload['grade'])) {
                throw new CorruptHistoryException();
            }
            new GradeSnapshot($payload['grade']);
            if ($class === ImportedAcademicCreditWasEstablished::class) {
                if (!is_array($payload['credit']) || !is_array($payload['provenance'])) {
                    throw new CorruptHistoryException();
                }
                $credit = new CreditSnapshot($payload['credit'])->facts;
                if (
                    array_key_exists('basis', $credit) || $credit['status'] !== 'A' || $credit['version'] !== 0 ||
                    $credit['grade_id'] !== $payload['grade']['id'] || $credit['course_version_id'] !== null ||
                    $credit !== array_replace($credit, new GradeSnapshot($payload['grade'])->quantities(
                        $credit['attempted_milli'],
                        'A',
                    ))
                ) {
                    throw new CorruptHistoryException();
                }
                self::checkProvenance($payload['provenance'], $credit);
            } else {
                new EntityId($payload['previous_decision_id']);
                if (
                    !is_int($payload['attempted_milli']) || $payload['attempted_milli'] < 0 ||
                    $payload['attempted_milli'] > 999999
                ) {
                    throw new CorruptHistoryException();
                }
            }
        } catch (CorruptHistoryException $error) {
            throw $error;
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    /** @param array<string,mixed> $p @param array<string,mixed> $credit */
    private static function checkProvenance(array $p, array $credit): void
    {
        if (count($p) !== count(self::PROVENANCE) || array_diff(array_keys($p), self::PROVENANCE) !== []) {
            throw new CorruptHistoryException();
        }
        new EntityId($p['import_record_id']);
        new EntityId($p['job_id']);
        new EntityId($p['assignment_id']);
        if (
            $p['import_record_id'] !== $credit['source_id'] ||
            !is_string($p['source']) || preg_match('/^[a-z0-9._-]{1,80}$/D', $p['source']) !== 1 ||
            !is_string($p['source_record']) || trim($p['source_record']) === '' ||
            mb_strlen($p['source_record']) > 80 ||
            !is_string($p['term_code']) || trim($p['term_code']) === '' || mb_strlen($p['term_code']) > 191 ||
            preg_match('/[\x00-\x1F\x7F]/', $p['source_record'] . $p['term_code']) === 1
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function acceptHistorical(#[\SensitiveParameter] DomainEvent $event): void
    {
        if (!$event->aggregateId()->equals($this->aggregateId()) || $event->playhead() !== $this->playhead() + 1) {
            throw new CorruptHistoryException();
        }
        self::validate($event::class, $event->payload());
        $this->applyThat($event);
        $this->playhead = $event->playhead();
    }

    public function whenImportedAcademicCreditWasEstablished(ImportedAcademicCreditWasEstablished $event): void
    {
        $p = $event->payload();
        if ($this->credit !== null || $p['credit']['id'] !== (string) $this->aggregateId()) {
            throw new CorruptHistoryException();
        }
        $this->decision = $p['decision_id'];
        $this->credit = self::ordered($p['credit']);
        $this->grade = $p['grade'];
        $this->provenance = $p['provenance'];
        $this->original = ['credit' => $this->credit, 'grade' => $this->grade];
    }

    public function whenImportedAcademicCreditWasCorrected(ImportedAcademicCreditWasCorrected $event): void
    {
        $p = $event->payload();
        if ($this->credit === null || $p['previous_decision_id'] !== $this->decision) {
            throw new CorruptHistoryException();
        }
        if ($p['attempted_milli'] === $this->credit['attempted_milli'] && $p['grade'] == $this->grade) {
            throw new CorruptHistoryException();
        }
        $credit = array_replace($this->credit, new GradeSnapshot($p['grade'])->quantities($p['attempted_milli'], 'A'));
        $credit['grade_id'] = $p['grade']['id'];
        $credit['version']++;
        $this->credit = new CreditSnapshot($credit)->facts;
        $this->grade = $p['grade'];
        $this->decision = $p['decision_id'];
    }

    /** @param array<string,mixed> $credit @return array<string,mixed> */
    private static function ordered(array $credit): array
    {
        return array_merge(array_fill_keys(array_diff(CreditSnapshot::FIELDS, ['basis']), null), $credit);
    }

    public function decision(): ?string
    {
        return $this->decision;
    }

    /** @return array<string,mixed>|null */
    public function credit(): ?array
    {
        return $this->credit;
    }

    /** @return array<string,mixed>|null */
    public function grade(): ?array
    {
        return $this->grade;
    }

    /** @return array<string,mixed>|null */
    public function provenance(): ?array
    {
        return $this->provenance;
    }

    /** The facts accepted at verification, before any correction. @return array<string,mixed>|null */
    public function original(): ?array
    {
        return $this->original;
    }
}
