<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\DegreeAudit\Repository\AcademicWorkRepository;
use Domain\DegreeAudit\ValueObject\AcademicWorkView;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Transfer\Service\TransferCreditLedger;

/** Authorized current academic inputs. This neither allocates courses nor calculates completion. */
final readonly class AcademicWorkService
{
    public function __construct(
        private AcademicWorkRepository $work,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private InstitutionalCreditLedger $institutional,
        private TransferCreditLedger $transfers,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private \Domain\AcademicRecord\Service\WorkPursuitService $pursuits,
        private \Domain\AcademicRecord\Service\ImportedCreditLedger $imported,
    ) {
    }

    /** @return array<string,mixed> */
    public function page(
        EntityId $student,
        EntityId $assignment,
        ?EntityId $after = null,
        ?HistoryReadBudget $budget = null,
    ): array {
        $reader = $this->access->authenticatedUserId();
        $this->authorize($student, $assignment);
        return $this->transactions->run(function () use ($student, $assignment, $after, $budget, $reader): array {
            $this->students->lock($student);
            $this->authorize($student, $assignment);
            $rows = $this->work->page($student, $after);
            $items = [];
            $budget ??= new HistoryReadBudget();
            foreach (array_slice($rows, 0, 20) as $row) {
                $id = new EntityId($row["id"]);
                $input = match ($row["credit_type"]) {
                    "institutional" => $this->imported->isImported($id)
                        ? $this->imported->auditFacts($id, $student, $budget)
                        : $this->institutional->auditFacts($id, $student, $budget),
                    "transfer" => $this->transfers->auditFacts($id, $student, $budget),
                    default => throw new CorruptHistoryException(),
                };
                $facts = $input["credit"];
                if ($facts["id"] !== $id->value || $facts["source_id"] !== $row["source_id"]) {
                    throw new CorruptHistoryException();
                }
                if (!$this->pursuits->applies($facts, $assignment, $budget)) {
                    continue;
                }
                $items[] = AcademicWorkView::fromLedger($id->value, $input, $row["term_code"]);
            }
            $this->authorize($student, $assignment);
            if ($this->access->authenticatedUserId()->value !== $reader->value) {
                throw new AccessDeniedException('The academic-work reader changed.');
            }
            return [
                "student_id" => $student->value,
                "assignment_id" => $assignment->value,
                "items" => $items,
                "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
            ];
        });
    }

    private function authorize(EntityId $student, EntityId $assignment): void
    {
        $this->access->authenticatedUserId();
        $record = $this->admissions->student($student);
        $this->access->requireOwnerOrPermission(
            $this->admissions->person($record->personId)->ownerUserId,
            "sis:student:read",
        );
        if ($this->students->assignment($assignment)->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Student program not found.");
        }
    }
}
