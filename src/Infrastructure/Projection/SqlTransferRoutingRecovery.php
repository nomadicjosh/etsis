<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\Catalog\Service\PublishedCourseReader;
use Domain\Catalog\ValueObject\CoursePublicationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferCreditLedger;
use Domain\Transfer\TransferCredit;
use Domain\Transfer\ValueObject\TransferCreditId;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlTransferRoutingRecovery
{
    private const string TABLE = 'sis_transfer_credit_streams';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private TransferCreditLedger $ledger,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(
        EntityId $award,
        bool $apply,
        int $limit,
        bool $repairFacts = false,
        bool $repairCourseBinding = false,
        bool $repairAttribution = false,
    ): string {
        if ((int) $repairFacts + (int) $repairCourseBinding + (int) $repairAttribution > 1) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use (
            $award,
            $apply,
            $window,
            $budget,
            $repairFacts,
            $repairCourseBinding,
            $repairAttribution,
        ): string {
            $id = $award->value;
            $before = $this->evidence->row(self::TABLE, $id);
            $aggregate = new TransferCreditId($id);
            $stream = new StreamReference($aggregate, 'transfer_credit');
            if ($before === null && $this->history->latest($stream) === null) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = TransferCredit::root($aggregate);
            $receipts = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->acceptHistorical($stored->event);
                    if (
                        $stored->operation?->value !== $root->decision() ||
                        $stored->context->actor === null || $stored->context->effectiveAt === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);

            $credit = $root->credit() ?? throw new CorruptHistoryException();
            if ($root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $expected = ['id' => $id, 'student_id' => $credit['student_id'], 'credit_id' => $credit['id']];
            if ($apply) {
                $this->sql->lock('sis_students', $credit['student_id'], 'id');
            }
            $source = $this->binding($expected);
            $facts = new SqlTransferFactRepair($this->sql, $this->history);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $plan = $repairFacts ? $facts->plan($root) : [];
            $version = $root->courseVersion();
            if ($repairCourseBinding) {
                $this->ledger->verifyAwardFacts($award, $root);
                if ($before === null || ($source['credit']['basis'] ?? null) !== 'standard') {
                    throw new CorruptHistoryException();
                }
                if ($version === null && $source['course_binding'] !== null) {
                    throw new CorruptHistoryException();
                }
                if ($version !== null) {
                    $plan['sis_credit_course_versions'] = [
                        'before' => $source['course_binding'],
                        'wanted' => ['id' => $credit['id'], 'course_version_id' => $version],
                    ];
                }
            } elseif (!$repairFacts) {
                $this->ledger->verifyAwardProjection($award, $root);
            }
            $attribution = new SqlWorkPursuitAttributionRepair($this->sql, $this->history);
            $preparedAttribution = null;
            if ($repairAttribution) {
                if ($before === null || ($source['credit']['basis'] ?? null) !== 'standard') {
                    throw new CorruptHistoryException();
                }
                $receiving = $root->source()['internal']['receiving_assignment_id'] ?? null;
                $preparedAttribution = $attribution->prepare(
                    WorkPursuitLedger::source($credit),
                    $budget,
                    $receipts,
                    initial: $receiving ?? $root->originalAssignmentId(),
                    restrictedTo: $receiving,
                );
                $plan = $preparedAttribution['plan'];
            }
            $changed = $before === null || $repair->changed($plan);
            $this->verifyRoute($before, $expected);
            $courseStream = $courseAnchor = null;
            $publication = null;
            if (isset($plan['sis_credit_course_versions'])) {
                $course = new EntityId($credit['course_id']);
                $courseStream = new StreamReference(new CoursePublicationId($course->value), 'course_publication');
                $courseAnchor = $this->evidence->anchor($courseStream);
                if ($version === null || isset($receipts[$version])) {
                    throw new CorruptHistoryException();
                }
                $versionId = new EntityId($version);
                $publication = new PublishedCourseReader($this->history)->version($course, $versionId, $budget);
                $retained = new SqlCourseVersionProjection($this->sql)->get($versionId);
                if ($retained->describe() !== $publication->describe()) {
                    throw new CorruptHistoryException();
                }
                $receipts[$version] = ['stream' => $courseAnchor['id'], 'count' => 1];
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            if ($this->evidence->row(self::TABLE, $id) !== $before || $this->binding($expected) !== $source) {
                throw new ConcurrentModificationException();
            }
            if ($apply && ($repairFacts || $repairCourseBinding || $repairAttribution)) {
                $repair->apply($plan);
                $this->ledger->verifyAwardProjection($award, $root);
            }
            if ($apply && $before === null) {
                $this->sql->insert(self::TABLE, $expected);
            }
            $after = $this->evidence->row(self::TABLE, $id);
            $this->verifyRoute($after, $expected);
            $sourceAfter = $this->binding($expected);
            $bindingAfterRepair = $plan['sis_credit_course_versions']['wanted'] ?? $source['course_binding'];
            $expectedAfterBinding = array_replace($source, ['course_binding' => $bindingAfterRepair]);
            if (
                ($apply ? $after === null : $after !== $before) ||
                (!$apply && $sourceAfter !== $source) ||
                ($apply && !$repairFacts && !$repairCourseBinding && $sourceAfter !== $source) ||
                ($apply && $repairCourseBinding && $sourceAfter !== $expectedAfterBinding) ||
                ($apply && $repairFacts && (
                    $repair->changed($facts->plan($root)) || $source['student'] !== $sourceAfter['student']
                )) ||
                $this->evidence->anchor($stream) !== $anchor ||
                ($courseStream !== null && $this->evidence->anchor($courseStream) !== $courseAnchor) ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $publication !== null &&
                new SqlCourseVersionProjection($this->sql)->get($publication->versionId)->describe()
                    !== $publication->describe()
            ) {
                throw new ConcurrentModificationException();
            }
            if ($preparedAttribution !== null) {
                $attribution->verifyBoundary($preparedAttribution, $credit['id'], $apply);
                if ($preparedAttribution['anchor'] === null) {
                    return 'unrecorded';
                }
            }
            $budget->checkTime();
            if ($repairCourseBinding && $version === null) {
                return 'unrecorded';
            }
            return !$changed ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function verifyRoute(?array $row, array $expected): void
    {
        $claims = $this->sql->rows(self::TABLE, ['credit_id' => $expected['credit_id']], 2);
        if (
            ($row !== null && (count($row) !== count($expected) || array_diff_assoc($expected, $row) !== [])) ||
            count($claims) !== ($row === null ? 0 : 1) ||
            ($row !== null && $claims[0] !== $row)
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function binding(array $route): array
    {
        $id = $route['id'];
        $credit = $route['credit_id'];
        return [
            'student' => $this->evidence->row('sis_students', $route['student_id'])
                ?? throw new CorruptHistoryException(),
            'credit' => $this->evidence->row('sis_academic_credits', $credit),
            'external_award' => $this->evidence->row('sis_transfer_awards', $id),
            'internal_award' => $this->evidence->row('sis_internal_transfer_awards', $id),
            'course_binding' => $this->evidence->row('sis_credit_course_versions', $credit),
        ];
    }
}
