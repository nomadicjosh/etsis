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
use Domain\Student\EnrollmentLoadPolicy;
use Domain\Student\Repository\EnrollmentLoadPolicyRepository;
use Domain\Student\ValueObject\EnrollmentLoadPolicyId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlEnrollmentLoadPolicyRecovery
{
    private const string TABLE = 'sis_enrollment_load_policies';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private EnrollmentLoadPolicyRepository $policies,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(?EntityId $program, bool $apply, int $limit): string
    {
        $scope = EnrollmentLoadPolicyId::scope($program);
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($scope, $program, $apply, $window, $budget): string {
            $id = (string) $scope;
            $global = $this->evidence->row(self::TABLE, EnrollmentLoadPolicyId::GLOBAL);
            if ($program !== null && ($global === null || $global['program_id'] !== null)) {
                throw new CorruptHistoryException();
            }
            if ($apply && $global !== null) {
                // Match the publisher's lock order. If the global row is missing, normal publishers cannot lock it.
                $this->policies->lockScope($program);
            }
            $before = $this->evidence->row(self::TABLE, $id);
            $this->assertRoute($id, $program, $before);
            $programRow = $this->program($program);
            $stream = new StreamReference($scope, 'enrollment_load_policy');
            $root = EnrollmentLoadPolicy::root($scope);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 2);
            if ($heads === []) {
                if ($program === null && $before === null) {
                    throw new CorruptHistoryException();
                }
                if (!$this->matches($program, $root->state())) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $cursor = null;
            $receipts = [];
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $budget->checkTime();
                    $root->accept($stored);
                    if ($stored->operation?->value !== $root->state()['operation_id']) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $expected = $root->state();
            if ($expected['position'] < 1 || $expected['position'] !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $changed = !$this->matches($program, $expected);
            if ($this->evidence->row(self::TABLE, $id) !== $before || $this->program($program) !== $programRow) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $this->policies->project($program, $expected);
            }
            $after = $this->evidence->row(self::TABLE, $id);
            $this->assertRoute($id, $program, $after);
            if (
                ($apply ? ($after === null || !$this->matches($program, $expected)) : $after !== $before) ||
                $this->program($program) !== $programRow ||
                ($program !== null && $this->evidence->row(self::TABLE, EnrollmentLoadPolicyId::GLOBAL) !== $global) ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $this->maintenance->status()->revision() !== $window->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function assertRoute(string $id, ?EntityId $program, ?array $row): void
    {
        $routes = $this->sql->fetch(
            'SELECT id FROM sis_enrollment_load_policies WHERE program_id '
            . ($program === null ? 'IS NULL' : '= ?'),
            $program === null ? [] : [$program->value],
            2,
        );
        if (
            ($row !== null && $row['program_id'] !== $program?->value) ||
            count($routes) !== ($row === null ? 0 : 1) ||
            ($row !== null && $routes[0]['id'] !== $id)
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function program(?EntityId $program): ?array
    {
        if ($program === null) {
            return null;
        }
        return $this->evidence->row('sis_programs', $program->value) ?? throw new CorruptHistoryException();
    }

    private function matches(?EntityId $program, array $expected): bool
    {
        try {
            return $this->policies->current($program) === $expected;
        } catch (CorruptHistoryException) {
            return false;
        }
    }
}
