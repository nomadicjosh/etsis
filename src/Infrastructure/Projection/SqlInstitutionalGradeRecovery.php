<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Event\InstitutionalCreditWasDropped;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Catalog\Service\PublishedCourseReader;
use Domain\Catalog\ValueObject\CoursePublicationId;
use Domain\Gradebook\Service\AcademicGradeCatalog;
use Domain\Gradebook\ValueObject\GradingScaleId;
use Domain\Registration\Event\EnrollmentWasClosed;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Restore selected grade fields or a missing credit from verified institutional history. */
final readonly class SqlInstitutionalGradeRecovery
{
    private const string TABLE = 'sis_academic_credits';
    private const string COURSE = 'sis_credit_course_versions';
    private const string POSTING = 'sis_credit_posting_terms';
    private const array FIELDS = ['grade_id' => true, 'completed_milli' => true, 'grade_points_milli' => true];

    private SqlProjectionRecoveryEvidence $evidence;
    private SqlInstitutionalSourceRecovery $source;
    private SqlProjectionRowRepair $comparison;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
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

    public function run(
        EntityId $credit,
        bool $apply,
        int $limit,
        bool $creditUnits = false,
        bool $missingCredit = false,
        bool $ungraded = false,
    ): string {
        if ($limit < 1 || $limit > 2000 || (int) $creditUnits + (int) $missingCredit + (int) $ungraded > 1) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use (
            $credit,
            $apply,
            $window,
            $budget,
            $creditUnits,
            $missingCredit,
            $ungraded,
        ): string {
            $receipts = [];
            $withdrawal = null;
            $input = $this->source->prepare(
                $credit,
                $apply,
                $budget,
                $receipts,
                observe: ($missingCredit || $ungraded) ? static function (StoredEvent $event) use (&$withdrawal): void {
                    if ($event->event instanceof InstitutionalCreditWasDropped) {
                        $withdrawal = $event;
                    }
                } : null,
                checkingCredit: false,
                checkingPostingTerm: !$missingCredit,
            );
            if ($input['status'] !== null) {
                return $input['status'];
            }
            $root = $input['academic'];
            $facts = $root->credit();
            $grade = $root->grade();
            $binding = $input['binding'];
            $before = $binding['academic_credit'];
            if (
                (!$missingCredit && $before === null) || $facts['status'] === 'D' ||
                ($ungraded && $grade !== null) ||
                ($grade === null && (
                    (!$missingCredit && !$ungraded) ||
                    !in_array($facts['status'], ['A', 'N', 'W'], true) ||
                    ($facts['basis'] ?? 'standard') !== 'standard'
                ))
            ) {
                return 'unsupported_scope';
            }
            if (
                ($creditUnits && !$root->hasRecordedAwardedUnitCorrection()) ||
                (($missingCredit || $ungraded) && $root->provenance() !== 'registration')
            ) {
                return 'unsupported_scope';
            }
            $writable = self::FIELDS + ($creditUnits ? ['attempted_milli' => true] : []);
            $expected = array_diff_key($facts, ['course_version_id' => true]) + ['basis' => 'standard'];
            $fields = array_intersect_key($expected, $writable);
            if (
                ($grade['id'] ?? null) !== $fields['grade_id'] ||
                ($grade === null && ($facts['completed_milli'] !== 0 || $facts['grade_points_milli'] !== 0)) ||
                (!$missingCredit && (
                    ($binding['course_version']['course_version_id'] ?? null) !== $facts['course_version_id'] ||
                    ($binding['posting_term'] === null) !== ($root->postingTerm() === null) ||
                    $this->differs(array_diff_key($before, $writable), array_diff_key($expected, $writable))
                ))
            ) {
                throw new CorruptHistoryException();
            }

            if ($grade === null && $facts['status'] === 'W') {
                $this->verifyUngradedWithdrawal($withdrawal, $input['streams'][1]);
            }
            $gradeSource = $grade === null ? null : $this->verifyGrade($grade, $budget, $receipts);
            if ($missingCredit) {
                $restore = $this->missingPlan($credit, $input, $expected, $budget, $receipts);
                $plan = $restore['plan'];
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);

            $changed = $missingCredit ? $plan !== [] : $this->differs($before, $expected);
            $this->source->verifyBoundary($credit, $input);
            if ($apply && $changed) {
                if ($missingCredit) {
                    $this->comparison->apply($plan);
                    foreach ([self::COURSE => 'course_version', self::POSTING => 'posting_term'] as $table => $key) {
                        if (isset($plan[$table])) {
                            $input['binding'][$key] = $plan[$table]['wanted'];
                        }
                    }
                } elseif ($this->sql->update(self::TABLE, $fields, ['id' => $credit->value]) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->evidence->row(self::TABLE, $credit->value);
            $this->source->verifyBoundary($credit, $input, $apply ? $after : null);
            if (
                ($apply && ($after === null || $this->differs($after, $expected))) ||
                ($missingCredit && !$this->matchesMissingSource($restore)) ||
                ($gradeSource !== null && (
                    $this->evidence->row('sis_grades', $gradeSource['row']['id']) !== $gradeSource['row'] ||
                    ($gradeSource['stream'] !== null &&
                        $this->evidence->anchor($gradeSource['stream']) !== $gradeSource['anchor'])
                )) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function verifyUngradedWithdrawal(?StoredEvent $withdrawal, StreamReference $enrollment): void
    {
        $closure = $this->history->latest($enrollment);
        if (
            !$withdrawal?->event instanceof InstitutionalCreditWasDropped ||
            !$closure?->event instanceof EnrollmentWasClosed ||
            $closure->event->payload()['status'] !== 'W' ||
            $closure->event->payload()['policy']['remove_current'] !== false ||
            $withdrawal->event->payload()['outcome']['delete_records'] !== false ||
            $withdrawal->event->payload()['outcome']['grade_id'] !== null ||
            $withdrawal->context->actor === null ||
            $withdrawal->context->actor->value !== $closure->context->actor?->value ||
            $withdrawal->context->correlation === null ||
            $withdrawal->context->correlation->value !== $closure->context->correlation?->value ||
            $withdrawal->context->effectiveAt === null ||
            $withdrawal->context->effectiveAt != $closure->context->effectiveAt
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function verifyGrade(array $grade, HistoryReadBudget $budget, array &$receipts): array
    {
        $gradeId = new EntityId($grade['id']);
        $gradeRow = $this->evidence->row('sis_grades', $gradeId->value) ?? throw new CorruptHistoryException();
        if ($grade['scale_id'] === null) {
            if (
                $gradeRow['scale_id'] !== null || $gradeRow['scale_version_id'] !== null ||
                (string) $gradeRow['points_milli'] !== (string) $grade['points_milli'] ||
                !in_array($gradeRow['passes'], [0, 1, '0', '1'], true) ||
                !in_array($gradeRow['counts_gpa'], [0, 1, '0', '1'], true) ||
                GradeSnapshot::fromRow($gradeRow)->facts !== GradeSnapshot::fromRow($grade)->facts
            ) {
                throw new CorruptHistoryException();
            }
            return ['row' => $gradeRow, 'stream' => null, 'anchor' => null];
        }
        $published = new StreamReference(new GradingScaleId($grade['scale_id']), 'grading_scale');
        $anchor = $this->evidence->anchor($published);
        $verifiedGrade = GradeSnapshot::fromRow($this->grades->snapshot($gradeId, $budget));
        if ($verifiedGrade->facts !== GradeSnapshot::fromRow($grade)->facts) {
            throw new CorruptHistoryException();
        }
        $version = $grade['scale_version_id'];
        if (isset($receipts[$version])) {
            throw new CorruptHistoryException();
        }
        $receipts[$version] = ['stream' => $anchor['id'], 'count' => 1];
        return ['row' => $gradeRow, 'stream' => $published, 'anchor' => $anchor];
    }

    private function missingPlan(
        EntityId $credit,
        array $input,
        array $expected,
        HistoryReadBudget $budget,
        array &$receipts,
    ): array {
        $binding = $input['binding'];
        $before = $binding['academic_credit'];
        $claims = $this->sql->rows(self::TABLE, ['source_id' => $expected['source_id']], 2);
        if (
            $claims !== ($before === null ? [] : [$before]) ||
            ($before !== null && $this->differs($before, $expected))
        ) {
            throw new CorruptHistoryException();
        }
        $plan = $before === null ? [self::TABLE => ['before' => null, 'wanted' => $expected]] : [];
        $root = $input['academic'];
        $version = $root->credit()['course_version_id'];
        $posting = $root->postingTerm();
        $scope = ['id' => $credit->value];
        $companions = [
            self::COURSE => ['course_version', $version === null ? null : $scope + ['course_version_id' => $version]],
            self::POSTING => ['posting_term', $posting === null ? null : $scope + $posting],
        ];
        foreach ($companions as $table => [$key, $wanted]) {
            $old = $binding[$key];
            if ($old === null && $wanted !== null && $before === null) {
                $plan[$table] = ['before' => null, 'wanted' => $wanted];
            } elseif ($old !== $wanted) {
                throw new CorruptHistoryException();
            }
        }

        $publication = $stream = $anchor = null;
        if ($version !== null) {
            $course = new EntityId($expected['course_id']);
            $versionId = new EntityId($version);
            $stream = new StreamReference(new CoursePublicationId($course->value), 'course_publication');
            $anchor = $this->evidence->anchor($stream);
            $publication = new PublishedCourseReader($this->history)->version($course, $versionId, $budget);
            $definition = $publication->definition;
            if (
                $definition->code !== $expected['course_code'] ||
                ($definition->text->transcriptTitle ?? $definition->title) !== $expected['course_title'] ||
                isset($receipts[$version]) ||
                new SqlCourseVersionProjection($this->sql)->get($versionId)->describe() !== $publication->describe()
            ) {
                throw new CorruptHistoryException();
            }
            $receipts[$version] = ['stream' => $anchor['id'], 'count' => 1];
        }
        $term = $this->evidence->row('sis_terms', $expected['term_id']) ?? throw new CorruptHistoryException();
        if ($posting !== null && $posting['term_id'] !== $expected['term_id']) {
            throw new CorruptHistoryException();
        }
        return [
            'plan' => $plan, 'publication' => $publication, 'stream' => $stream, 'anchor' => $anchor, 'term' => $term,
        ];
    }

    private function matchesMissingSource(array $restore): bool
    {
        $publication = $restore['publication'];
        if ($this->evidence->row('sis_terms', $restore['term']['id']) !== $restore['term']) {
            return false;
        }
        return $publication === null || (
            $this->evidence->anchor($restore['stream']) === $restore['anchor'] &&
            new SqlCourseVersionProjection($this->sql)->get($publication->versionId)->describe()
                === $publication->describe()
        );
    }

    private function differs(array $before, array $wanted): bool
    {
        return $this->comparison->changed([self::TABLE => ['before' => $before, 'wanted' => $wanted]]);
    }
}
