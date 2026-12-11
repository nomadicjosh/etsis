<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\GradeChangePolicy;
use Domain\AcademicRecord\Repository\GradeChangeRepository;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlGradeChangePolicyRecovery
{
    private const string TABLE = 'sis_grade_change_policy';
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
            $id = GradeChangeRepository::POLICY_ID;
            $before = $this->evidence->row(self::TABLE, $id);
            if ($apply && $before !== null) {
                $this->sql->lock(self::TABLE, $id, 'revision');
            }
            $stream = GradeChangePolicy::stream();
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type,
            ], 2);
            if ($heads === []) {
                return $before === null ? 'unsupported_scope' : 'unrecorded';
            }
            if (count($heads) !== 1 || $heads[0]['aggregate_id'] !== $id) {
                throw new CorruptHistoryException();
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = [];
            $root = GradeChangePolicy::restore(
                $this->history,
                $budget,
                static function (StoredEvent $event) use (&$receipts, $anchor): void {
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $event, $anchor['id']);
                },
            );
            if ($root->policy() === null || $root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = ['id' => $id] + $root->policy();
            $plan = [self::TABLE => ['before' => $before, 'wanted' => $wanted]];
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($this->evidence->row(self::TABLE, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->evidence->row(self::TABLE, $id);
            $stable = $apply ? !$repair->changed([self::TABLE => ['before' => $after, 'wanted' => $wanted]])
                : $after === $before;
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
}
