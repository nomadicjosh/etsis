<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Closure;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

/** Shared enrollment/credit validation for repairs to dependent views. */
final readonly class SqlInstitutionalSourceRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function prepare(
        EntityId $credit,
        bool $apply,
        HistoryReadBudget $budget,
        array &$receipts,
        bool $checkingRequests = true,
        ?Closure $observe = null,
        bool $checkingCredit = true,
        bool $checkingPostingTerm = true,
        bool $checkingEarnedCeus = true,
    ): array {
        $row = $this->evidence->row('sis_academic_credits', $credit->value);
        $route = $this->evidence->row('sis_academic_credit_streams', $credit->value);
        if ($route === null) {
            return ['status' => $row === null ? 'not_found' : 'unsupported_scope'];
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
        $record = static function (StoredEvent $event) use (&$receipts, $anchors, $observe): void {
            SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchors[0]['id']);
            $observe?->__invoke($event);
        };
        $academic = $checkingRequests
        ? $this->credits->recoveryFacts(
            $credit,
            $budget,
            checkCurrent: $checkingCredit,
            observe: $record,
            checkPostingTerm: $checkingPostingTerm,
            checkEarnedCeus: $checkingEarnedCeus,
        )
        : $this->credits->gradeChangeRecoveryFacts($credit, $budget, $record);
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
        return [
            'status' => null, 'student' => $student, 'enrollment' => $enrollment, 'binding' => $binding,
            'streams' => $streams, 'anchors' => $anchors, 'academic' => $academic,
            'first_enrollment' => $firstEnrollment,
        ];
    }

    public function verifyBoundary(
        EntityId $credit,
        array $prepared,
        ?array $repairedCredit = null,
    ): void {
        $expected = $prepared['binding'];
        if ($repairedCredit !== null) {
            $expected['academic_credit'] = $repairedCredit;
        }
        if (
            $this->binding($credit, $prepared['enrollment'], $prepared['student']) !== $expected ||
            array_map($this->evidence->anchor(...), $prepared['streams']) !== $prepared['anchors']
        ) {
            throw new ConcurrentModificationException();
        }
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
