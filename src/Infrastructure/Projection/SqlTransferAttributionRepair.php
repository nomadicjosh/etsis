<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\AcademicRecord\Service\WorkPursuitLedger;
use Domain\AcademicRecord\ValueObject\WorkPursuitId;
use Domain\AcademicRecord\WorkPursuit;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\TransferCredit;
use Infrastructure\Persistence\Repository\SqlWorkPursuitRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlTransferAttributionRepair
{
    public const string TABLE = 'sis_work_pursuit_scopes';
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(private SqlRecords $sql, private HistoricalEventStore $history)
    {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    /**
     * @param array<string, array{stream: string, count: int}> $receipts
     * @return array{stream: StreamReference, anchor: ?array, pursuits: array, plan: array}
     */
    public function prepare(TransferCredit $transfer, HistoryReadBudget $budget, array &$receipts): array
    {
        $credit = $transfer->credit() ?? throw new CorruptHistoryException();
        $source = WorkPursuitLedger::source($credit);
        $id = $source['credit_id'];
        $student = $source['student_id'];
        $before = $this->evidence->row(self::TABLE, $id);
        if ($before !== null && $before['student_id'] !== $student) {
            throw new CorruptHistoryException();
        }
        $scope = new WorkPursuitId($id);
        $stream = new StreamReference($scope, 'work_pursuit');
        $heads = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => $id,
        ], 2);
        $receiving = $transfer->source()['internal']['receiving_assignment_id'] ?? null;
        $initial = $receiving ?? $transfer->originalAssignmentId();
        if ($heads === []) {
            if ($before !== null || $initial !== null) {
                throw new CorruptHistoryException();
            }
            return ['stream' => $stream, 'anchor' => null, 'pursuits' => [], 'plan' => []];
        }
        $anchor = $this->evidence->anchor($stream);
        $root = WorkPursuit::root($scope);
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $budget->checkTime();
                $root->acceptHistorical($stored->event);
                $payload = $stored->event->payload();
                $decision = $root->decision();
                $correlation = $stored->context->correlation;
                $bulkApproval = $payload['action'] === 'approve_reuse' && $correlation !== null &&
                PublishedGradeId::forVersion($correlation, 'work.reuse.' . $id)->value === $decision;
                if (
                    $stored->operation?->value !== $decision || isset($receipts[$decision]) ||
                    ($correlation?->value !== $decision && !$bulkApproval) || $stored->context->origin !== 'command' ||
                    $stored->context->actor === null || $stored->context->effectiveAt === null ||
                    $stored->context->reason === null ||
                    WorkPursuitLedger::fingerprint($payload['source']) !== WorkPursuitLedger::fingerprint($source) ||
                    ($root->playhead() === 1 && $initial !== null && $payload['assignment_id'] !== $initial) ||
                    ($receiving !== null && $payload['assignment_id'] !== $receiving)
                ) {
                    throw new CorruptHistoryException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        $projection = $root->projection() ?? throw new CorruptHistoryException();
        if ($root->playhead() !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        $pursuits = [];
        foreach ([$projection['owner_assignment_id'], ...array_keys($projection['reuse'])] as $target) {
            $pursuit = $this->evidence->row('sis_student_programs', $target);
            if (($pursuit['student_id'] ?? null) !== $student) {
                throw new CorruptHistoryException();
            }
            $pursuits[$target] = $pursuit;
        }
        if ($root->playhead() === 1) {
            // The creator projects its in-memory source before the journal's canonical key ordering.
            $projection['source'] = $source;
        }
        $expected = [
            'id' => $id, 'student_id' => $student, 'version' => $root->playhead(),
            'projection_json' => json_encode($projection, JSON_THROW_ON_ERROR),
        ];
        try {
            if (
                $before !== null &&
                WorkPursuitLedger::fingerprint(new SqlWorkPursuitRepository($this->sql)->projection(new EntityId($id)))
                    === WorkPursuitLedger::fingerprint($projection)
            ) {
                $expected['projection_json'] = $before['projection_json'];
            }
        } catch (CorruptHistoryException) {
            // A damaged disposable row is not a source of protected facts.
        }
        return [
            'stream' => $stream, 'anchor' => $anchor, 'pursuits' => $pursuits,
            'plan' => [self::TABLE => ['before' => $before, 'wanted' => $expected]],
        ];
    }

    public function verifyBoundary(array $prepared, string $credit, bool $applied): void
    {
        $anchor = $prepared['anchor'];
        $stream = $prepared['stream'];
        $row = $this->evidence->row(self::TABLE, $credit);
        if ($anchor === null) {
            if (
                $row !== null || $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $credit,
                ], 1) !== []
            ) {
                throw new ConcurrentModificationException();
            }
            return;
        }

        $plan = $prepared['plan'][self::TABLE];
        if ($applied && $row !== null) {
            $row['version'] = (int) $row['version'];
            ksort($row);
            $expected = $plan['wanted'];
            ksort($expected);
        } else {
            $expected = $applied ? $plan['wanted'] : $plan['before'];
        }
        if ($row !== $expected || $this->evidence->anchor($stream) !== $anchor) {
            throw new ConcurrentModificationException();
        }
        foreach ($prepared['pursuits'] as $id => $pursuit) {
            if ($this->evidence->row('sis_student_programs', $id) !== $pursuit) {
                throw new ConcurrentModificationException();
            }
        }
    }
}
