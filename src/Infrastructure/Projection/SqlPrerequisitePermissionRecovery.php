<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Registration\PrerequisitePermission;
use Domain\Registration\Service\PrerequisitePermissionLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use JsonException;

final readonly class SqlPrerequisitePermissionRecovery
{
    private const string TABLE = 'sis_prerequisite_permissions';

    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $permission, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($permission, $apply, $window, $budget): string {
            $stream = PrerequisitePermissionLedger::stream($permission);
            $latest = $this->history->latest($stream);
            if ($latest === null) {
                if ($this->evidence->row(self::TABLE, $permission->value) !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unsupported_scope';
            }
            $scope = PrerequisitePermission::recordedState($latest)['scope'];
            $identity = $this->identity($scope);
            if ($apply) {
                $this->sql->lock('sis_students', $scope['student_id'], 'id');
                $this->sql->lock('sis_sections', $scope['section_id'], 'id');
                $this->sql->lock('sis_courses', $identity['section']['course_id'], 'id');
                if ($this->identity($scope) !== $identity) {
                    throw new ConcurrentModificationException();
                }
            }
            $anchor = $this->evidence->anchor($stream);
            if ($anchor['head_hash'] !== $latest->hash) {
                throw new ConcurrentModificationException();
            }
            $before = $this->row($permission, $scope);
            $root = PrerequisitePermission::root($stream->aggregateId);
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
                    if ($stored->operation?->value !== $root->state()['operation_id']) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $state = $root->state();
            if ($state['scope'] !== $scope || $root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $wanted = ['id' => $permission->value] + $scope + [
                'position' => $state['position'], 'operation_id' => $state['operation_id'],
                'approval' => $state['approval'] === null
                    ? null : json_encode($state['approval'], JSON_THROW_ON_ERROR),
            ];
            $comparison = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = !$this->matches($before, $wanted, $comparison);
            if ($apply && $changed) {
                $comparison->apply([self::TABLE => ['before' => $before, 'wanted' => $wanted]]);
            }
            $after = $this->row($permission, $scope);
            if (
                ($apply ? !$this->matches($after, $wanted, $comparison) : $after !== $before) ||
                $this->identity($scope) !== $identity ||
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

    /** The unique routing key is the pursuit and section, regardless of the claimed student. */
    private function row(EntityId $permission, array $scope): ?array
    {
        $row = $this->evidence->row(self::TABLE, $permission->value);
        $claims = $this->sql->rows(self::TABLE, [
            'pursuit_id' => $scope['pursuit_id'], 'section_id' => $scope['section_id'],
        ], 2);
        if (
            $claims !== ($row === null ? [] : [$row]) ||
            ($row !== null && (
                $row['student_id'] !== $scope['student_id'] ||
                $row['pursuit_id'] !== $scope['pursuit_id'] ||
                $row['section_id'] !== $scope['section_id']
            ))
        ) {
            throw new CorruptHistoryException();
        }
        return $row;
    }

    private function identity(array $scope): array
    {
        $student = $this->evidence->row('sis_students', $scope['student_id']) ?? throw new CorruptHistoryException();
        $pursuit = $this->evidence->row('sis_student_programs', $scope['pursuit_id'])
        ?? throw new CorruptHistoryException();
        $section = $this->evidence->row('sis_sections', $scope['section_id']) ?? throw new CorruptHistoryException();
        if ($pursuit['student_id'] !== $student['id']) {
            throw new CorruptHistoryException();
        }
        return ['student' => $student, 'pursuit' => $pursuit, 'section' => $section];
    }

    private function matches(?array $row, array $wanted, SqlProjectionRowRepair $comparison): bool
    {
        if (!$comparison->changed([self::TABLE => ['before' => $row, 'wanted' => $wanted]])) {
            return true;
        }
        if ($row === null || $row['approval'] === null || $wanted['approval'] === null) {
            return false;
        }
        try {
            $actual = json_decode($row['approval'], true, 8, JSON_THROW_ON_ERROR);
            $expected = json_decode($wanted['approval'], true, 8, JSON_THROW_ON_ERROR);
            if (
                !is_array($actual) ||
                ProtectedEventCodec::canonical($actual) !== ProtectedEventCodec::canonical($expected)
            ) {
                return false;
            }
        } catch (JsonException) {
            return false;
        }
        $row['approval'] = $wanted['approval'];
        return !$comparison->changed([self::TABLE => ['before' => $row, 'wanted' => $wanted]]);
    }
}
