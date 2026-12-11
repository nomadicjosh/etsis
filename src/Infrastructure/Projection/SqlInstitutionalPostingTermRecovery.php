<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

/** Restore a recorded academic placement, never the original enrollment or a current catalog label. */
final readonly class SqlInstitutionalPostingTermRecovery
{
    private const string CREDIT = 'sis_academic_credits';
    private const string PLACEMENT = 'sis_credit_posting_terms';

    private SqlProjectionRecoveryEvidence $evidence;
    private SqlProjectionRowRepair $rows;
    private SqlInstitutionalSourceRecovery $source;

    public function __construct(
        private SqlRecords $sql,
        HistoricalEventStore $history,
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
                checkingPostingTerm: false,
            );
            if ($input['status'] !== null) {
                return $input['status'];
            }
            $root = $input['academic'];
            $facts = $root->credit();
            $placement = $root->postingTerm();
            $binding = $input['binding'];
            $before = $binding['academic_credit'];
            if ($before === null || $facts['status'] === 'D') {
                return 'unsupported_scope';
            }
            $wanted = array_diff_key($facts, ['course_version_id' => true]) + ['basis' => 'standard'];
            if (
                ($binding['course_version']['course_version_id'] ?? null) !== $facts['course_version_id'] ||
                $this->rows->changed([self::CREDIT => [
                    'before' => array_diff_key($before, ['term_id' => true]),
                    'wanted' => array_diff_key($wanted, ['term_id' => true]),
                ]])
            ) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            if ($placement === null) {
                if ($binding['posting_term'] !== null || $before['term_id'] !== $wanted['term_id']) {
                    throw new CorruptHistoryException();
                }
                $this->verifyBoundary($credit, $input, $receipts, $stamp, $budget);
                return 'unrecorded';
            }
            if ($placement['term_id'] !== $wanted['term_id']) {
                throw new CorruptHistoryException();
            }
            $term = $this->evidence->row('sis_terms', $placement['term_id']) ?? throw new CorruptHistoryException();
            $expectedPlacement = ['id' => $credit->value] + $placement;
            $plan = [self::PLACEMENT => ['before' => $binding['posting_term'], 'wanted' => $expectedPlacement]];
            $termChanged = $before['term_id'] !== $wanted['term_id'];
            $changed = $termChanged || $this->rows->changed($plan);

            $this->source->verifyBoundary($credit, $input);
            if ($apply && $changed) {
                if (
                    $termChanged &&
                    $this->sql->update(self::CREDIT, ['term_id' => $wanted['term_id']], ['id' => $credit->value]) !== 1
                ) {
                    throw new ConcurrentModificationException();
                }
                $this->rows->apply($plan);
                $before['term_id'] = $wanted['term_id'];
                $input['binding']['academic_credit'] = $before;
                $input['binding']['posting_term'] = $expectedPlacement;
            }

            $this->verifyBoundary($credit, $input, $receipts, $stamp, $budget);
            if (
                $this->evidence->row('sis_terms', $placement['term_id']) !== $term ||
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
