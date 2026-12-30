<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Service;

use Domain\AcademicRecord\Event\ImportedAcademicCreditWasCorrected;
use Domain\AcademicRecord\Event\ImportedAcademicCreditWasEstablished;
use Domain\AcademicRecord\ImportedAcademicCredit;
use Domain\AcademicRecord\Repository\ImportedCreditRepository;
use Domain\AcademicRecord\ValueObject\ImportedAcademicCreditId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/**
 * Imported academic credit streams in the one protected event table. Callers authorize, hold the student lock and
 * own the transaction. Reads rebuild the credit from its events and require the current rows to match exactly.
 */
final readonly class ImportedCreditLedger
{
    public function __construct(
        private HistoricalEventStore $history,
        private ImportedCreditRepository $records,
        private Clock $clock,
    ) {
    }

    public function load(EntityId $credit, ?HistoryReadBudget $budget = null): ImportedAcademicCredit
    {
        $budget ??= new HistoryReadBudget();
        $root = ImportedAcademicCredit::root(new ImportedAcademicCreditId($credit->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($credit), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    public function isImported(EntityId $credit): bool
    {
        return $this->records->source($credit) !== null;
    }

    /**
     * Accepts verified imported coursework into the academic record.
     * @param array<string,mixed> $credit
     * @param array<string,mixed> $grade
     * @param array<string,mixed> $provenance
     */
    public function establish(
        array $credit,
        array $grade,
        array $provenance,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): void {
        $id = new EntityId($credit['id']);
        $root = ImportedAcademicCredit::root(new ImportedAcademicCreditId($id->value));
        $event = ImportedAcademicCreditWasEstablished::occur(
            new ImportedAcademicCreditId($id->value),
            ['decision_id' => $operation->value, 'credit' => $credit, 'grade' => $grade, 'provenance' => $provenance],
            ['__aggregate_type' => ImportedAcademicCredit::STREAM],
        )->withPlayhead(1);
        $root->acceptHistorical($event);
        $this->history->append(
            $this->stream($id),
            $operation,
            0,
            new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
            [$event],
        );
        $facts = $root->credit() ?? throw new CorruptHistoryException();
        $this->records->create([
            'id' => $facts['source_id'],
            'student_id' => $facts['student_id'],
            'credit_id' => $facts['id'],
            'term_id' => $facts['term_id'],
        ], $facts);
        $this->records->markStandingRecheck(new EntityId($facts['student_id']));
    }

    /**
     * Corrects the grade or attempted credits of verified imported coursework as a new attributed decision.
     * @param array<string,mixed> $grade
     */
    public function correct(
        EntityId $credit,
        int $expectedVersion,
        int $attemptedMilli,
        array $grade,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): ImportedAcademicCredit {
        $root = $this->load($credit);
        $before = $root->credit() ?? throw new CorruptHistoryException();
        if ($root->playhead() !== $expectedVersion) {
            throw new ConcurrentModificationException('The imported coursework changed. Review it again.');
        }
        $this->assertProjection($root);
        $event = ImportedAcademicCreditWasCorrected::occur(
            new ImportedAcademicCreditId($credit->value),
            ['decision_id' => $operation->value, 'previous_decision_id' => $root->decision(),
                'attempted_milli' => $attemptedMilli, 'grade' => $grade],
            ['__aggregate_type' => ImportedAcademicCredit::STREAM],
        )->withPlayhead($root->playhead() + 1);
        $root->acceptHistorical($event);
        $this->history->append(
            $this->stream($credit),
            $operation,
            $expectedVersion,
            new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                new EntityId($event->payload()['previous_decision_id']),
                $reason,
            ),
            [$event],
        );
        $this->records->project($root->credit() ?? throw new CorruptHistoryException(), $before['version']);
        $this->records->markStandingRecheck(new EntityId($before['student_id']));
        return $root;
    }

    /**
     * Internal audit input, in the same shape the registration-backed ledger gives, after the caller authorizes and
     * locks the student. Imported credit has no section, registration or catalog version.
     * @return array<string,mixed>
     */
    public function auditFacts(EntityId $credit, EntityId $student, ?HistoryReadBudget $budget = null): array
    {
        $root = $this->load($credit, $budget);
        $facts = $this->assertProjection($root);
        if ($facts['student_id'] !== $student->value) {
            throw new CorruptHistoryException();
        }
        $provenance = $root->provenance() ?? throw new CorruptHistoryException();
        return [
            'credit' => $facts,
            'grade' => $root->grade(),
            // The record in this system is complete from verification; the provenance says it was imported.
            'history_recorded' => true,
            'earlier_history_unknown' => false,
            'history_version' => $root->playhead(),
            'section_version_id' => null,
            'earned_ceus' => null,
            'completed_on' => null,
            'academic_on' => null,
            'retained_term_code' => $provenance['term_code'],
            'registration_term_id' => $facts['term_id'],
            'registration_course_id' => $facts['course_id'],
            'registration_course_version_id' => null,
            'imported' => ['source' => $provenance['source'], 'source_record' => $provenance['source_record']],
        ];
    }

    /** The rebuilt credit must equal its current rows, and its source row must name it. @return array<string,mixed> */
    public function assertProjection(ImportedAcademicCredit $root): array
    {
        $facts = $root->credit() ?? throw new CorruptHistoryException();
        $id = new EntityId($facts['id']);
        $source = $this->records->source($id);
        if (
            $source === null || $source['id'] !== $facts['source_id'] ||
            $source['student_id'] !== $facts['student_id'] ||
            $source['term_id'] !== $facts['term_id'] || $this->records->credit($id) !== $facts
        ) {
            throw new CorruptHistoryException();
        }
        return $facts;
    }

    private function stream(EntityId $credit): StreamReference
    {
        return new StreamReference(new ImportedAcademicCreditId($credit->value), ImportedAcademicCredit::STREAM);
    }
}
