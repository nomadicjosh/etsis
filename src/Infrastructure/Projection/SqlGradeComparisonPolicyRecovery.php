<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Gradebook\GradeComparisonPolicy;
use Domain\Gradebook\ValueObject\GradeComparisonPolicyId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlGradeComparisonPolicyRecovery
{
    private const string TABLE = 'sis_grade_comparison_policy_state';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($apply, $window, $budget): string {
            $id = GradeComparisonPolicy::ID;
            $before = $this->evidence->row(self::TABLE, $id);
            if ($apply && $before !== null) {
                $this->sql->lock(self::TABLE, $id, 'version');
            }
            $scope = new GradeComparisonPolicyId($id);
            $stream = new StreamReference($scope, 'grade_comparison_policy');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type,
            ], 2);
            if ($heads === []) {
                if ($before === null || (string) $before['version'] !== '0') {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            if (count($heads) !== 1 || $heads[0]['aggregate_id'] !== $id) {
                throw new CorruptHistoryException();
            }
            $anchor = $this->evidence->anchor($stream);
            $root = GradeComparisonPolicy::root($scope);
            $receipts = [];
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->accept($stored);
                    if (
                        $stored->operation?->value !== $stored->event->payload()['publication_id'] ||
                        $stored->context->effectiveAt === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $version = $root->playhead();
            if ($version < 1 || $version > 2000 || $version !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $plan = [self::TABLE => ['before' => $before, 'wanted' => ['id' => $id, 'version' => $version]]];
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($this->evidence->row(self::TABLE, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->evidence->row(self::TABLE, $id);
            if (
                ($apply ? ($after === null || (string) $after['version'] !== (string) $version) : $after !== $before) ||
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
}
