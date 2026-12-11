<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Gradebook\Service\AcademicGradeCatalog;
use Domain\Gradebook\ValueObject\GradingScaleId;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Rebuild only the recorded grade and explicitly corrected awarded units on an otherwise verified institutional credit. */
final readonly class SqlInstitutionalGradeRecovery
{
    private const string TABLE = 'sis_academic_credits';
    private const array FIELDS = ['grade_id' => true, 'completed_milli' => true, 'grade_points_milli' => true];

    private SqlProjectionRecoveryEvidence $evidence;
    private SqlInstitutionalSourceRecovery $source;
    private SqlProjectionRowRepair $comparison;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
        InstitutionalCreditLedger $credits,
        EnrollmentLedger $enrollments,
        private AcademicGradeCatalog $grades,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
        $this->comparison = new SqlProjectionRowRepair($sql, $this->evidence);
        $this->source = new SqlInstitutionalSourceRecovery($sql, $history, $credits, $enrollments);
    }

    public function run(EntityId $credit, bool $apply, int $limit, bool $creditUnits = false): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget, $creditUnits): string {
            $receipts = [];
            $input = $this->source->prepare($credit, $apply, $budget, $receipts, checkingCredit: false);
            if ($input['status'] !== null) {
                return $input['status'];
            }
            $root = $input['academic'];
            $facts = $root->credit();
            $grade = $root->grade();
            $binding = $input['binding'];
            $before = $binding['academic_credit'];
            if ($before === null || $facts['status'] === 'D' || $grade === null || $grade['scale_id'] === null) {
                return 'unsupported_scope';
            }
            if ($creditUnits && !$root->hasRecordedAwardedUnitCorrection()) {
                return 'unsupported_scope';
            }
            $writable = self::FIELDS + ($creditUnits ? ['attempted_milli' => true] : []);
            $expected = array_diff_key($facts, ['course_version_id' => true]) + ['basis' => 'standard'];
            $fields = array_intersect_key($expected, $writable);
            if (
                $grade['id'] !== $fields['grade_id'] ||
                ($binding['course_version']['course_version_id'] ?? null) !== $facts['course_version_id'] ||
                ($binding['posting_term'] === null) !== ($root->postingTerm() === null) ||
                $this->differs(array_diff_key($before, $writable), array_diff_key($expected, $writable))
            ) {
                throw new CorruptHistoryException();
            }

            $published = new StreamReference(new GradingScaleId($grade['scale_id']), 'grading_scale');
            $anchor = $this->evidence->anchor($published);
            $gradeId = new EntityId($grade['id']);
            $gradeRow = $this->evidence->row('sis_grades', $gradeId->value) ?? throw new CorruptHistoryException();
            $verifiedGrade = GradeSnapshot::fromRow($this->grades->snapshot($gradeId, $budget));
            if ($verifiedGrade->facts !== GradeSnapshot::fromRow($grade)->facts) {
                throw new CorruptHistoryException();
            }
            $version = $grade['scale_version_id'];
            if (isset($receipts[$version])) {
                throw new CorruptHistoryException();
            }
            $receipts[$version] = ['stream' => $anchor['id'], 'count' => 1];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);

            $changed = $this->differs($before, $expected);
            $this->source->verifyBoundary($credit, $input);
            if ($apply && $changed && $this->sql->update(self::TABLE, $fields, ['id' => $credit->value]) !== 1) {
                throw new ConcurrentModificationException();
            }
            $after = $this->evidence->row(self::TABLE, $credit->value) ?? throw new ConcurrentModificationException();
            $this->source->verifyBoundary($credit, $input, $apply ? $after : null);
            if (
                ($apply && $this->differs($after, $expected)) ||
                $this->evidence->row('sis_grades', $gradeId->value) !== $gradeRow ||
                $this->evidence->anchor($published) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function differs(array $before, array $wanted): bool
    {
        return $this->comparison->changed([self::TABLE => ['before' => $before, 'wanted' => $wanted]]);
    }
}
