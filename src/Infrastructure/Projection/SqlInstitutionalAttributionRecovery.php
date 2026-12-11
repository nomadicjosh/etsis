<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlInstitutionalAttributionRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $credit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget): string {
            $source = new SqlInstitutionalSourceRecovery(
                $this->sql,
                $this->history,
                $this->credits,
                $this->enrollments,
            );
            $receipts = [];
            $inputs = $source->prepare($credit, $apply, $budget, $receipts);
            if ($inputs['status'] !== null) {
                return $inputs['status'];
            }
            $facts = $inputs['academic']->credit() ?? throw new CorruptHistoryException();
            $firstEnrollment = $inputs['first_enrollment'];
            $attribution = new SqlWorkPursuitAttributionRepair($this->sql, $this->history);
            $initial = $firstEnrollment?->event->metaParam('prerequisite_evidence')['assignment_id'] ?? null;
            $prepared = $attribution->prepare(WorkPursuitLedger::source($facts), $budget, $receipts, initial: $initial);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($prepared['plan']);
            $source->verifyBoundary($credit, $inputs);
            if ($apply && $changed) {
                $repair->apply($prepared['plan']);
            }
            $attribution->verifyBoundary($prepared, $credit->value, $apply);
            $source->verifyBoundary($credit, $inputs);
            if (
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            if ($prepared['anchor'] === null) {
                return 'unrecorded';
            }
            return !$changed ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }
}
