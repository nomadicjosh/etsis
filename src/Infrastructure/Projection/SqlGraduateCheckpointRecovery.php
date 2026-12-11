<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Registration\GraduateCourseApprovals;
use Domain\Registration\GraduateRegistrationPolicy;
use Domain\Registration\Service\GraduateApprovalLedger;
use Domain\Registration\ValueObject\GraduateRegistrationPolicyId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlGraduateCheckpointRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(?EntityId $pursuit, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($pursuit, $apply, $window, $budget): string {
            $id = $pursuit?->value ?? GraduateRegistrationPolicy::ID;
            $table = $pursuit === null ? 'sis_graduate_registration_policy_state' : 'sis_graduate_course_approvals';
            $identity = $pursuit === null ? null : $this->identity($pursuit);
            if ($identity !== null && $apply) {
                $this->sql->lock('sis_students', $identity['student']['id'], 'id');
                if ($identity !== $this->identity($pursuit)) {
                    throw new ConcurrentModificationException();
                }
            }
            $before = $this->evidence->row($table, $id);
            if ($pursuit === null && $apply && $before !== null) {
                $this->sql->lock($table, $id, 'version');
            }
            $stream = $pursuit === null
                ? new StreamReference(new GraduateRegistrationPolicyId($id), 'graduate_registration_policy')
                : GraduateApprovalLedger::stream($pursuit);
            $key = ['stream_type' => $stream->type] + ($pursuit === null ? [] : ['aggregate_id' => $id]);
            $heads = $this->sql->rows('sis_history_streams', $key, 2);
            if ($heads === []) {
                if ($pursuit === null ? (string) ($before['version'] ?? '') !== '0' : $before !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            if (count($heads) !== 1 || $heads[0]['aggregate_id'] !== $id) {
                throw new CorruptHistoryException();
            }
            $anchor = $this->evidence->anchor($stream);
            $root = $pursuit === null ? GraduateRegistrationPolicy::root($stream->aggregateId)
                : GraduateCourseApprovals::root($stream->aggregateId);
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
                    $operation = $pursuit === null ? $payload['publication_id'] : $payload['operation_id'];
                    if (
                        $stored->operation?->value !== $operation || $stored->context->effectiveAt === null ||
                        ($identity !== null && (
                            $payload['scope']['student_id'] !== $identity['student']['id'] ||
                            $payload['scope']['program_id'] !== $identity['pursuit']['program_id']
                        ))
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
            $plan = [$table => ['before' => $before, 'wanted' => ['id' => $id, 'version' => $version]]];
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($this->evidence->row($table, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            $after = $this->evidence->row($table, $id);
            if (
                ($apply ? ($after === null || (string) $after['version'] !== (string) $version) : $after !== $before) ||
                ($pursuit !== null && $this->identity($pursuit) !== $identity) ||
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

    private function identity(EntityId $pursuit): array
    {
        $row = $this->evidence->row('sis_student_programs', $pursuit->value) ?? throw new CorruptHistoryException();
        $student = $this->evidence->row('sis_students', $row['student_id']) ?? throw new CorruptHistoryException();
        $person = $this->evidence->row('sis_persons', $student['person_id']) ?? throw new CorruptHistoryException();
        return ['pursuit' => $row, 'student' => $student, 'person' => $person];
    }
}
