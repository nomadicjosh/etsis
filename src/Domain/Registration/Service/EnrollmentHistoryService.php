<?php

declare(strict_types=1);

namespace Domain\Registration\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Repository\EnrollmentHistoryRepository;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Curated registrar history, including restricted records removed during early add/drop. */
final readonly class EnrollmentHistoryService
{
    public function __construct(
        private EnrollmentHistoryRepository $records,
        private RegistrationRepository $registration,
        private EnrollmentLedger $ledger,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }
    /** @return array<string,mixed> */
    public function student(EntityId $student, ?EntityId $after = null, ?EntityId $enrollment = null): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        if ($after !== null && $enrollment !== null) {
            throw new \InvalidArgumentException(trans('Use either an enrollment reference or a history cursor.'));
        }
        return $this->transactions->run(function () use ($student, $after, $enrollment, $actor): array {
            $this->registration->lockStudent($student);
            if ($this->access->requirePermission("sis:registration:manage")->value !== $actor->value) {
                throw new AccessDeniedException(trans('The registration actor changed.'));
            }
            if (
                $after !== null &&
                ($this->records->mapping($after)["student_id"] ?? null) !== $student->value
            ) {
                throw new RecordNotFoundException("Registration history cursor not found.");
            }
            $rows = $this->routes($student, $after, $enrollment);
            $this->audit->record($actor, "registration.history_read", $student);
            if ($this->access->requirePermission('sis:registration:manage')->value !== $actor->value) {
                throw new AccessDeniedException(trans('The registration actor changed.'));
            }
            if ($this->routes($student, $after, $enrollment) !== $rows) {
                throw new ConcurrentModificationException(trans('The registration history changed. Reload the page.'));
            }
            $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget();
            if ($after !== null) {
                $this->summary($student, $after, $budget);
            }
            $items = [];
            foreach ($rows as $r) {
                $items[] = $this->summary($student, new EntityId($r['id']), $budget);
            }
            if ($this->access->requirePermission('sis:registration:manage')->value !== $actor->value) {
                throw new AccessDeniedException(trans('The registration actor changed.'));
            }
            return [
                "student_id" => $student->value,
                "after" => $after?->value,
                "enrollment_id" => $enrollment?->value,
                "items" => array_slice($items, 0, 20),
                "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
            ];
        });
    }

    private function routes(EntityId $student, ?EntityId $after, ?EntityId $enrollment): array
    {
        if ($enrollment === null) {
            return $this->records->forStudent($student, $after, 21);
        }
        $route = $this->records->mapping($enrollment);
        return ($route['student_id'] ?? null) === $student->value ? [$route] : [];
    }

    private function summary(
        EntityId $student,
        EntityId $enrollment,
        \Domain\Shared\EventSourcing\HistoryReadBudget $budget,
    ): array {
        $summary = $this->ledger->summary($enrollment, $budget);
        if ($summary['student_id'] !== $student->value) {
            throw new CorruptHistoryException();
        }
        return $summary;
    }
}
