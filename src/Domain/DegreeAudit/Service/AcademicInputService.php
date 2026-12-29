<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\DegreeAudit\ValueObject\AcademicInputSet;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use InvalidArgumentException;

/** Checks surviving routing sources under a student lock. It neither evaluates nor repairs records. */
final readonly class AcademicInputService
{
    public function __construct(
        private AcademicInputVerifier $verifier,
        private StudentRecordRepository $students,
        private StudentRequirementsService $requirements,
        private UnitOfWork $transactions,
        private \Domain\AcademicRecord\Service\WorkPursuitService $pursuits,
    ) {
    }

    /** The optional budget is an internal shared work allowance, never an HTTP parameter. */
    public function collect(
        EntityId $student,
        EntityId $assignment,
        ?HistoryReadBudget $budget = null,
    ): AcademicInputSet {
        $reader = $this->requirements->authorizeRead($student, $assignment);
        try {
            return $this->transactions->run(function () use (
                $student,
                $assignment,
                $budget,
                $reader,
            ): AcademicInputSet {
                $this->students->lock($student);
                $this->authorizeReader($student, $assignment, $reader);
                $budget ??= new HistoryReadBudget();
                $result = $this->pursuits->forPursuit(
                    $this->verifier->verify($student, $budget),
                    $student,
                    $assignment,
                    $budget
                );
                $this->authorizeReader($student, $assignment, $reader);
                return $result;
            });
        } catch (HistoryReadLimitException) {
            $status = AcademicInputStatus::Limited;
        } catch (CorruptHistoryException | RecordNotFoundException | InvalidArgumentException) {
            $status = AcademicInputStatus::Inconsistent;
        }
        // A failed nested history read rolls back its transaction; no partial snapshot escapes it.
        $this->authorizeReader($student, $assignment, $reader);
        return new AcademicInputSet($status);
    }
    /**
     * Internal background read for the standing correction review. The caller holds the student lock in its own
     * transaction and has no signed-in reader; the result must never be returned to a person directly.
     */
    public function collectForStandingReview(
        EntityId $student,
        EntityId $assignment,
        HistoryReadBudget $budget,
    ): AcademicInputSet {
        try {
            return $this->transactions->run(function () use ($student, $assignment, $budget): AcademicInputSet {
                $this->students->lock($student);
                return $this->pursuits->forPursuit(
                    $this->verifier->verify($student, $budget),
                    $student,
                    $assignment,
                    $budget
                );
            });
        } catch (HistoryReadLimitException) {
            return new AcademicInputSet(AcademicInputStatus::Limited);
        } catch (CorruptHistoryException | RecordNotFoundException | InvalidArgumentException) {
            return new AcademicInputSet(AcademicInputStatus::Inconsistent);
        }
    }
    private function authorizeReader(EntityId $student, EntityId $assignment, EntityId $reader): void
    {
        if ($this->requirements->authorizeRead($student, $assignment)->value !== $reader->value) {
            throw new AccessDeniedException('The academic reader changed.');
        }
    }
}
