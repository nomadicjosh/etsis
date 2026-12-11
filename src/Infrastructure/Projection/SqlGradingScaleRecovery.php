<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Gradebook\GradingScale;
use Domain\Gradebook\Service\GradingScaleService;
use Domain\Gradebook\ValueObject\GradingScaleId;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Restore selected publication projections only. Legacy grade rows are not publication evidence. */
final readonly class SqlGradingScaleRecovery
{
    private const string SCALES = 'sis_grading_scales';
    private const string GRADES = 'sis_grades';
    private const int MAX_GRADES = 999;

    private SqlProjectionRecoveryEvidence $evidence;
    private SqlProjectionRowRepair $repair;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
        $this->repair = new SqlProjectionRowRepair($sql, $this->evidence);
    }

    public function run(?EntityId $program, bool $apply, int $limit): string
    {
        if ($program?->value === GradingScaleService::GLOBAL_ID || $limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($program, $apply, $window, $budget): string {
            $id = $program?->value ?? GradingScaleService::GLOBAL_ID;
            $scope = $program?->value ?? 'global';
            if ($program !== null) {
                if ($apply) {
                    $this->sql->lock('sis_programs', $id, 'id');
                }
                $this->sql->one('sis_programs', ['id' => $id]);
            }
            $before = $this->scale($id, $scope, $program?->value);
            if ($apply && $program === null && $before !== null) {
                $this->sql->lock(self::SCALES, $id, 'position');
            }
            $stream = new StreamReference(new GradingScaleId($id), 'grading_scale');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 1);
            if ($heads === []) {
                if ($before !== null || $this->gradeRows($id) !== []) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            [$root, $grades, $receipts, $versions] = $this->publications($id, $stream, $anchor, $budget);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wantedScale = ['id' => $id, 'scope_key' => $scope, 'program_id' => $program?->value,
                'version_id' => $root->versionId(), 'position' => $root->playhead()];
            $scalePlan = [self::SCALES => ['before' => $before, 'wanted' => $wantedScale]];
            $gradePlans = $this->gradePlans($id, $grades, $versions, $budget);

            $changed = $this->repair->changed($scalePlan);
            foreach ($gradePlans as $plan) {
                $changed = $this->repair->changed($plan) || $changed;
            }
            if ($apply && $changed) {
                $this->repair->apply($scalePlan);
                foreach ($gradePlans as $plan) {
                    $budget->checkTime();
                    $this->repair->apply($plan);
                }
            }
            $after = $this->scale($id, $scope, $program?->value);
            $afterPlans = $this->gradePlans($id, $grades, $versions, $budget);
            $stable = $apply ? !$this->repair->changed([self::SCALES => [
                'before' => $after, 'wanted' => $wantedScale,
            ]]) : $after === $before;
            foreach ($afterPlans as $key => $plan) {
                $stable = $stable && ($apply ? !$this->repair->changed($plan) : $plan === $gradePlans[$key]);
            }
            if (
                !$stable ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function scale(string $id, string $scope, ?string $program): ?array
    {
        $row = $this->evidence->row(self::SCALES, $id);
        $scoped = $this->sql->rows(self::SCALES, ['scope_key' => $scope], 2);
        if ($scoped !== ($row === null ? [] : [$row]) || ($row !== null && $row['program_id'] !== $program)) {
            throw new CorruptHistoryException();
        }
        return $row;
    }

    private function publications(
        string $id,
        StreamReference $stream,
        array $anchor,
        HistoryReadBudget $budget,
    ): array {
        $root = GradingScale::root($stream->aggregateId);
        $grades = $receipts = $versions = [];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $budget->checkTime();
                $root->acceptHistorical($stored->event);
                $payload = $stored->event->payload();
                $version = new EntityId($payload['version_id']);
                if (
                    isset($versions[$version->value]) ||
                    $stored->operation?->value !== $version->value ||
                    $stored->context->origin !== 'command' ||
                    $stored->context->actor === null ||
                    $stored->context->effectiveAt === null ||
                    $stored->context->reason === null ||
                    $stored->context->correlation?->value !== $version->value
                ) {
                    throw new CorruptHistoryException();
                }
                $versions[$version->value] = true;
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                foreach ($payload['definition']['grades'] ?? [] as $ordinal => $grade) {
                    if (count($grades) >= self::MAX_GRADES) {
                        throw new HistoryReadLimitException();
                    }
                    $gradeId = PublishedGradeId::forVersion($version, $grade['code'])->value;
                    if (isset($grades[$gradeId])) {
                        throw new CorruptHistoryException();
                    }
                    $grades[$gradeId] = [
                        'id' => $gradeId, 'scale_id' => $id, 'scale_version_id' => $version->value,
                        'ordinal' => $ordinal,
                    ] + array_map(static fn (mixed $v): mixed => is_bool($v) ? (int) $v : $v, $grade);
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->versionId() === null || $root->playhead() !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return [$root, $grades, $receipts, array_keys($versions)];
    }

    private function gradeRows(string $scale): array
    {
        $rows = $this->sql->rows(self::GRADES, ['scale_id' => $scale], self::MAX_GRADES + 1);
        if (count($rows) > self::MAX_GRADES) {
            throw new HistoryReadLimitException();
        }
        return $rows;
    }

    private function gradePlans(string $scale, array $grades, array $versions, HistoryReadBudget $budget): array
    {
        $actual = array_column($this->gradeRows($scale), null, 'id');
        if (array_diff_key($actual, $grades) !== []) {
            throw new CorruptHistoryException();
        }
        // A retained version belongs to this scale even if a row points to the wrong scale or no scale.
        foreach (array_chunk($versions, 100) as $chunk) {
            $budget->checkTime();
            $marks = implode(', ', array_fill(0, count($chunk), '?'));
            $rows = $this->sql->fetch(
                "SELECT id, scale_id FROM sis_grades WHERE scale_version_id IN ($marks)",
                $chunk,
                self::MAX_GRADES + 1,
            );
            foreach ($rows as $row) {
                if ($row['scale_id'] !== $scale || !isset($actual[$row['id']])) {
                    throw new CorruptHistoryException();
                }
            }
        }
        $plans = [];
        foreach ($grades as $id => $wanted) {
            $budget->checkTime();
            $old = $actual[$id] ?? null;
            // Do not move a grade from another publication or take over an existing identity.
            if (
                ($old !== null && ($old['scale_version_id'] !== $wanted['scale_version_id'] ||
                    $old['code'] !== $wanted['code'])) ||
                ($old === null && $this->evidence->row(self::GRADES, $id) !== null)
            ) {
                throw new CorruptHistoryException();
            }
            $plans[$id] = [self::GRADES => ['before' => $old, 'wanted' => $wanted]];
        }
        return $plans;
    }
}
