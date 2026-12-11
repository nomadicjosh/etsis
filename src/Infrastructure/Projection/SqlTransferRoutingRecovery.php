<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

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
use Infrastructure\Persistence\SqlRecords;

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

    public function run(EntityId $award, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($award, $apply, $window, $budget): string {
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
            $this->ledger->verifyAwardProjection($award, $root);
            $this->verifyRoute($before, $expected);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            if ($this->evidence->row(self::TABLE, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $before === null) {
                $this->sql->insert(self::TABLE, $expected);
            }
            $after = $this->evidence->row(self::TABLE, $id);
            $this->verifyRoute($after, $expected);
            if (
                ($apply ? $after === null : $after !== $before) ||
                $this->binding($expected) !== $source ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $before !== null ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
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
            $this->evidence->row('sis_students', $route['student_id']) ?? throw new CorruptHistoryException(),
            $this->evidence->row('sis_academic_credits', $credit),
            $this->evidence->row('sis_transfer_awards', $id),
            $this->evidence->row('sis_internal_transfer_awards', $id),
            $this->evidence->row('sis_credit_course_versions', $credit),
        ];
    }
}
