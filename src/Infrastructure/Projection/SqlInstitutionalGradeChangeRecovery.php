<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException;
use Domain\AcademicRecord\Event\GradeChangeWasRequested;
use Domain\AcademicRecord\Event\GradeChangeWasResolved;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\Repository\SqlGradeChangeRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use JsonException;
use TypeError;

final readonly class SqlInstitutionalGradeChangeRecovery
{
    private const string TABLE = 'sis_grade_change_requests';
    private const int MAX_REQUESTS = 500;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private InstitutionalCreditLedger $credits,
        private EnrollmentLedger $enrollments,
        private SqlGradeChangeRepository $requests,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(EntityId $credit, bool $apply, int $limit): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($credit, $apply, $window, $budget): string {
            $evidence = new SqlProjectionRecoveryEvidence($this->sql, $this->history);
            $source = new SqlInstitutionalSourceRecovery(
                $this->sql,
                $this->history,
                $this->credits,
                $this->enrollments,
            );
            $receipts = $ids = [];
            $inputs = $source->prepare(
                $credit,
                $apply,
                $budget,
                $receipts,
                checkingRequests: false,
                observe: static function (StoredEvent $stored) use (&$ids): void {
                    $event = $stored->event;
                    if (!$event instanceof GradeChangeWasRequested && !$event instanceof GradeChangeWasResolved) {
                        return;
                    }
                    $p = $event->payload();
                    if (
                        $stored->context->origin !== 'command' ||
                        $stored->context->actor?->value !== $p['actor_id'] ||
                        $stored->context->effectiveAt === null ||
                        $stored->context->correlation?->value !== $p['decision_id'] ||
                        $stored->operation?->value !== $p['decision_id']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    if ($event instanceof GradeChangeWasRequested) {
                        if (
                            isset($ids[$p['decision_id']]) ||
                            $stored->context->causation?->value !== $p['previous_decision_id'] ||
                            $stored->context->reason !== $p['reason']
                        ) {
                            throw new CorruptHistoryException();
                        }
                        $ids[$p['decision_id']] = true;
                        if (count($ids) > self::MAX_REQUESTS) {
                            throw new HistoryReadLimitException();
                        }
                    } elseif (
                        !isset($ids[$p['request_id']]) || $stored->context->causation?->value !== $p['request_id']
                    ) {
                        throw new CorruptHistoryException();
                    }
                },
            );
            if ($inputs['status'] !== null) {
                return $inputs['status'];
            }
            $stamp = $evidence->verifyReceipts($receipts, $budget);
            $before = $this->inventory($credit);
            if (array_diff_key($before, $ids) !== []) {
                throw new CorruptHistoryException();
            }

            $expected = $changes = [];
            foreach (array_keys($ids) as $id) {
                $budget->checkTime();
                $wanted = InstitutionalCreditLedger::gradeChangeProjection(
                    $inputs['academic'],
                    new EntityId($id),
                );
                $row = $before[$id] ?? null;
                if (
                    $row === null && $this->sql->fetch(
                        'SELECT id FROM sis_grade_change_requests WHERE id = ?',
                        [$id],
                        1,
                    ) !== []
                ) {
                    throw new CorruptHistoryException();
                }
                if ($row !== null) {
                    foreach (['student_id', 'credit_id', 'section_id', 'enrollment_id'] as $field) {
                        if ($row[$field] !== $wanted[$field]) {
                            throw new CorruptHistoryException();
                        }
                    }
                }
                $expected[$id] = $wanted;
                if (!$this->matches($row, $wanted)) {
                    $changes[$id] = ['before' => $row, 'wanted' => $wanted];
                }
            }
            $source->verifyBoundary($credit, $inputs);
            if ($this->inventory($credit) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply) {
                $writer = new SqlProjectionRowRepair($this->sql, $evidence);
                foreach ($changes as $id => $item) {
                    $budget->checkTime();
                    $item['wanted'] = $this->requests->protectProjection($item['wanted']);
                    $writer->apply([self::TABLE => $item]);
                    $before[$id] = $evidence->row(self::TABLE, $id) ?? throw new ConcurrentModificationException();
                }
                ksort($before);
            }
            $after = $this->inventory($credit);
            if (
                $after !== $before || $evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            if ($apply) {
                foreach ($expected as $id => $wanted) {
                    $budget->checkTime();
                    if (!$this->matches($after[$id] ?? null, $wanted)) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            $source->verifyBoundary($credit, $inputs);
            $budget->checkTime();
            if ($ids === []) {
                return 'unrecorded';
            }
            return $changes === [] ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }

    private function inventory(EntityId $credit): array
    {
        $length = in_array($this->sql->driver(), ['sqlsrv', 'dblib'], true)
        ? 'DATALENGTH(details)' : 'LENGTH(details)';
        $total = $this->sql->fetch(
            'SELECT COUNT(*) AS row_count, SUM(' . $length . ') AS byte_count'
            . ' FROM sis_grade_change_requests WHERE credit_id = ?',
            [$credit->value],
        )[0];
        if ((int) $total['row_count'] > self::MAX_REQUESTS || (int) $total['byte_count'] > 8_388_608) {
            throw new HistoryReadLimitException();
        }
        $rows = $this->sql->rows(self::TABLE, ['credit_id' => $credit->value], self::MAX_REQUESTS + 1);
        if (count($rows) !== (int) $total['row_count']) {
            throw new ConcurrentModificationException();
        }
        $indexed = array_column($rows, null, 'id');
        ksort($indexed);
        return $indexed;
    }

    private function matches(?array $row, array $wanted): bool
    {
        if ($row === null) {
            return false;
        }
        try {
            return ProtectedEventCodec::canonical($this->requests->decodeProjection($row))
            === ProtectedEventCodec::canonical($wanted);
        } catch (
            CorruptHistoryException | WrongKeyOrModifiedCiphertextException | JsonException |
            InvalidArgumentException | TypeError
        ) {
            return false;
        }
    }
}
