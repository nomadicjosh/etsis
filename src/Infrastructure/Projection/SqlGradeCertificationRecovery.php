<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Gradebook\GradeCertificationHistory;
use Domain\Gradebook\ValueObject\GradeCertificationId;
use Domain\Gradebook\ValueObject\GradeCertificationSummary;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlGradeCertificationViews;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlGradeCertificationRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private RegistrationRepository $registration,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $section, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($section, $apply, $window, $budget): string {
            $id = $section->value;
            $binding = $this->evidence->row('sis_sections', $id);
            if ($binding === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->registration->lockSection($section);
            }
            $before = $this->rows($section);
            $scope = new GradeCertificationId($id);
            $stream = new StreamReference($scope, 'class_grade_certifications');
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 2);
            if ($heads === [] && $before === []) {
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $root = GradeCertificationHistory::root($scope);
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
                    $payload = $stored->event->payload();
                    if ($stored->operation?->value !== $payload['operation_id']) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($root->playhead() < 1 || $root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $expected = [];
            foreach ($root->records() as $record) {
                $budget->checkTime();
                $row = GradeCertificationSummary::fromRecord($record);
                $expected[$row['id']] = $row;
            }
            if (array_diff_key($before, $expected) !== []) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changes = [];
            foreach ($expected as $operation => $row) {
                $budget->checkTime();
                $existing = $before[$operation] ?? null;
                if (
                    $existing === null &&
                    $this->evidence->row(SqlGradeCertificationViews::TABLE, $operation) !== null
                ) {
                    throw new CorruptHistoryException();
                }
                if (!GradeCertificationSummary::matches($existing, $row)) {
                    $changes[$operation] = ['before' => $existing, 'wanted' => $row];
                }
            }
            if ($this->rows($section) !== $before || $this->evidence->row('sis_sections', $id) !== $binding) {
                throw new ConcurrentModificationException();
            }
            if ($apply) {
                $writer = new SqlProjectionRowRepair($this->sql, $this->evidence);
                foreach ($changes as $change) {
                    $budget->checkTime();
                    $writer->apply([SqlGradeCertificationViews::TABLE => $change]);
                }
            }
            $after = $this->rows($section);
            if (
                (!$apply && $after !== $before) ||
                ($apply && count($after) !== count($expected)) ||
                $this->evidence->row('sis_sections', $id) !== $binding ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply) {
                foreach ($expected as $operation => $row) {
                    $budget->checkTime();
                    if (!GradeCertificationSummary::matches($after[$operation] ?? null, $row)) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            $budget->checkTime();
            return $changes === [] ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function rows(EntityId $section): array
    {
        $rows = $this->sql->rows(SqlGradeCertificationViews::TABLE, ['section_id' => $section->value], 1000);
        if (count($rows) === 1000) {
            throw new HistoryReadLimitException();
        }
        $indexed = array_column($rows, null, 'id');
        ksort($indexed);
        return $indexed;
    }
}
