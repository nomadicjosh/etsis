<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Catalog\Service\PublishedCourseReader;
use Domain\Catalog\ValueObject\CoursePublicationId;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Rebuild awarded course fields without changing enrollment, grade, or the retained publication. */
final readonly class SqlInstitutionalCourseRecovery
{
    private const string CREDIT = 'sis_academic_credits';
    private const string BINDING = 'sis_credit_course_versions';
    private const array COURSE_FIELDS = ['course_id' => true, 'course_code' => true, 'course_title' => true];

    private SqlProjectionRecoveryEvidence $evidence;
    private SqlProjectionRowRepair $rows;
    private SqlInstitutionalSourceRecovery $source;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        InstitutionalCreditLedger $credits,
        EnrollmentLedger $enrollments,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
        $this->rows = new SqlProjectionRowRepair($sql, $this->evidence);
        $this->source = new SqlInstitutionalSourceRecovery($sql, $history, $credits, $enrollments);
    }

    public function run(EntityId $credit, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget): string {
            $receipts = [];
            $input = $this->source->prepare(
                $credit,
                $apply,
                $budget,
                $receipts,
                checkingCredit: false,
            );
            if ($input['status'] !== null) {
                return $input['status'];
            }
            $root = $input['academic'];
            $facts = $root->credit();
            $version = $facts['course_version_id'];
            $binding = $input['binding'];
            $before = $binding['academic_credit'];
            if ($before === null || $facts['status'] === 'D') {
                return 'unsupported_scope';
            }
            $wanted = array_diff_key($facts, ['course_version_id' => true]) + ['basis' => 'standard'];
            $newCourse = array_intersect_key($wanted, self::COURSE_FIELDS);
            if (
                ($binding['posting_term'] === null) !== ($root->postingTerm() === null) ||
                $this->rows->changed([self::CREDIT => [
                    'before' => array_diff_key($before, self::COURSE_FIELDS),
                    'wanted' => array_diff_key($wanted, self::COURSE_FIELDS),
                ]])
            ) {
                throw new CorruptHistoryException();
            }
            if ($version === null) {
                if (
                    $binding['course_version'] !== null ||
                    array_replace($before, $newCourse) !== $before
                ) {
                    throw new CorruptHistoryException();
                }
                $stamp = $this->evidence->verifyReceipts($receipts, $budget);
                $this->verifyBoundary($credit, $input, $receipts, $stamp, $budget);
                return 'unrecorded';
            }

            $course = new EntityId($facts['course_id']);
            $versionId = new EntityId($version);
            $stream = new StreamReference(new CoursePublicationId($course->value), 'course_publication');
            $anchor = $this->evidence->anchor($stream);
            $publication = new PublishedCourseReader($this->history)->version($course, $versionId, $budget);
            $definition = $publication->definition;
            $catalog = new SqlCourseVersionProjection($this->sql);
            if (
                $definition->code !== $facts['course_code'] ||
                ($definition->text->transcriptTitle ?? $definition->title) !== $facts['course_title'] ||
                $catalog->get($versionId)->describe() !== $publication->describe() ||
                isset($receipts[$version])
            ) {
                throw new CorruptHistoryException();
            }
            $receipts[$version] = ['stream' => $anchor['id'], 'count' => 1];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);

            $wantedBinding = ['id' => $credit->value, 'course_version_id' => $version];
            $plan = [self::BINDING => ['before' => $binding['course_version'], 'wanted' => $wantedBinding]];
            $courseChanged = array_replace($before, $newCourse) !== $before;
            $changed = $courseChanged || $this->rows->changed($plan);

            $this->source->verifyBoundary($credit, $input);
            if ($apply && $changed) {
                if ($courseChanged && $this->sql->update(self::CREDIT, $newCourse, ['id' => $credit->value]) !== 1) {
                    throw new ConcurrentModificationException();
                }
                if ($this->rows->changed($plan)) {
                    $this->rows->apply($plan);
                }
                $input['binding']['academic_credit'] = array_replace($before, $newCourse);
                $input['binding']['course_version'] = $wantedBinding;
            }

            $this->verifyBoundary($credit, $input, $receipts, $stamp, $budget);
            if (
                $this->evidence->anchor($stream) !== $anchor ||
                $catalog->get($versionId)->describe() !== $publication->describe() ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function verifyBoundary(
        EntityId $credit,
        array $input,
        array $receipts,
        array $stamp,
        HistoryReadBudget $budget,
    ): void {
        $this->source->verifyBoundary($credit, $input);
        if ($this->evidence->receiptStamp($receipts, $budget) !== $stamp) {
            throw new ConcurrentModificationException();
        }
        $budget->checkTime();
    }
}
