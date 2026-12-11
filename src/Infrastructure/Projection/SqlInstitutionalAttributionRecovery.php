<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlInstitutionalAttributionRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $credit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget): string {
            $row = $this->evidence->row('sis_academic_credits', $credit->value);
            $route = $this->evidence->row('sis_academic_credit_streams', $credit->value);
            if ($route === null) {
                return $row === null ? 'not_found' : 'unsupported_scope';
            }
            if (
                $row !== null && (
                $row['credit_type'] !== 'institutional' || $row['student_id'] !== $route['student_id'] ||
                $row['source_id'] !== $route['enrollment_id']
                )
            ) {
                throw new CorruptHistoryException();
            }
            $student = new EntityId($route['student_id']);
            $enrollment = new EntityId($route['enrollment_id']);
            if ($apply) {
                $this->sql->lock('sis_students', $student->value, 'id');
            }
            $binding = $this->binding($credit, $enrollment, $student);
            if ($binding['academic_credit'] !== $row || $binding['academic_route'] !== $route) {
                throw new ConcurrentModificationException();
            }

            $streams = [
                new StreamReference(new AcademicCreditId($credit->value), 'academic_credit'),
                new StreamReference(new EnrollmentHistoryId($enrollment->value), 'enrollment'),
            ];
            $anchors = array_map($this->evidence->anchor(...), $streams);
            $receipts = [];
            $academic = $this->credits->recoveryFacts(
                $credit,
                $budget,
                checkCurrent: true,
                observe: static function (StoredEvent $event) use (&$receipts, $anchors): void {
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchors[0]['id']);
                },
            );
            $firstEnrollment = null;
            $registration = $this->enrollments->recoveryFacts(
                $enrollment,
                $budget,
                static function (StoredEvent $event) use (&$firstEnrollment, &$receipts, $anchors): void {
                    $firstEnrollment ??= $event;
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchors[1]['id']);
                },
                checkCurrent: true,
            );

            $facts = $academic->credit() ?? throw new CorruptHistoryException();
            $registered = $registration->facts() ?? throw new CorruptHistoryException();
            if (
                $academic->playhead() !== (int) $anchors[0]['version'] ||
                $registration->playhead() !== (int) $anchors[1]['version'] ||
                $facts['id'] !== $credit->value || $facts['credit_type'] !== 'institutional' ||
                $facts['student_id'] !== $student->value || $facts['source_id'] !== $enrollment->value ||
                $registered['id'] !== $enrollment->value || $registered['student_id'] !== $student->value ||
                $registered['section_id'] !== $academic->section() ||
                $registered['term_id'] !== ($academic->registrationTermId() ?? $facts['term_id']) ||
                $registered['status'] !== $facts['status'] ||
                ($registered['basis'] ?? 'standard') !== ($facts['basis'] ?? 'standard') ||
                $academic->sectionVersion() !== $registration->sectionVersion()
            ) {
                throw new CorruptHistoryException();
            }
            $attribution = new SqlWorkPursuitAttributionRepair($this->sql, $this->history);
            $initial = $firstEnrollment?->event->metaParam('prerequisite_evidence')['assignment_id'] ?? null;
            $prepared = $attribution->prepare(WorkPursuitLedger::source($facts), $budget, $receipts, initial: $initial);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($prepared['plan']);
            if ($this->binding($credit, $enrollment, $student) !== $binding) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $repair->apply($prepared['plan']);
            }
            $attribution->verifyBoundary($prepared, $credit->value, $apply);
            if (
                $this->binding($credit, $enrollment, $student) !== $binding ||
                array_map($this->evidence->anchor(...), $streams) !== $anchors ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            if ($prepared['anchor'] === null) {
                return 'unrecorded';
            }
            return !$changed ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function binding(EntityId $credit, EntityId $enrollment, EntityId $student): array
    {
        if ($this->sql->rows('sis_transfer_credit_streams', ['credit_id' => $credit->value], 1) !== []) {
            throw new CorruptHistoryException();
        }
        $record = $this->evidence->row('sis_students', $student->value) ?? throw new CorruptHistoryException();
        return [
            'student' => $record,
            'person' => $this->sql->fetch(
                'SELECT id, owner_user_id FROM sis_persons WHERE id = ?',
                [$record['person_id']],
                1,
            )[0] ?? throw new CorruptHistoryException(),
            'academic_credit' => $this->evidence->row('sis_academic_credits', $credit->value),
            'academic_route' => $this->evidence->row('sis_academic_credit_streams', $credit->value),
            'course_version' => $this->evidence->row('sis_credit_course_versions', $credit->value),
            'posting_term' => $this->evidence->row('sis_credit_posting_terms', $credit->value),
            'enrollment' => $this->evidence->row('sis_enrollments', $enrollment->value),
            'registration_route' => $this->evidence->row('sis_registration_streams', $enrollment->value),
            'section_version' => $this->evidence->row('sis_enrollment_section_versions', $enrollment->value),
        ];
    }
}
