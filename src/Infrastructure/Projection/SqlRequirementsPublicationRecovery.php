<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\DegreeAudit\CourseGroupPublication;
use Domain\DegreeAudit\RequirementsPublication;
use Domain\DegreeAudit\ValueObject\CourseGroupPublicationId;
use Domain\DegreeAudit\ValueObject\RequirementsPublicationId;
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

final readonly class SqlRequirementsPublicationRecovery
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

    public function run(string $kind, EntityId $id, bool $apply, int $limit): string
    {
        [$root, $type, $tables] = match ($kind) {
            'group' => [
                CourseGroupPublication::root(new CourseGroupPublicationId($id->value)),
                'course_group_publication',
                ['sis_course_groups'],
            ],
            'curriculum' => [
                RequirementsPublication::root(new RequirementsPublicationId($id->value)),
                'degree_audit_requirements',
                ['sis_degree_audit_templates', 'sis_specialization_audit_templates'],
            ],
            default => throw new InvalidArgumentException(),
        };
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        $stream = new StreamReference($root->aggregateId(), $type);
        return $this->transactions->run(function () use ($root, $tables, $id, $stream, $apply, $window, $budget) {
            if ($this->sql->tableExists('event_store')) {
                throw new CorruptHistoryException();
            }
            $identity = $this->identity($tables, $id);
            if ($identity === []) {
                return 'not_found';
            }
            $table = array_key_first($identity);
            $row = $identity[$table];
            if ($apply) {
                $this->sql->lock($table, $id->value, 'id');
                if ($this->identity($tables, $id) !== $identity) {
                    throw new ConcurrentModificationException();
                }
            }
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id->value,
            ], 1);
            if ($heads === []) {
                $page = $budget->page($this->history, $stream);
                if (
                    $page->throughVersion !== 0 || $page->events !== [] ||
                    $row['published_version_id'] !== null || (string) $row['publication_position'] !== '0' ||
                    ($row['published_name'] ?? null) !== null
                ) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = [];
            $latest = null;
            $cursor = null;
            do {
                $page = $budget->page($this->history, $stream, $cursor);
                if ($page->throughVersion !== (int) $anchor['version']) {
                    throw new ConcurrentModificationException();
                }
                foreach ($page->events as $stored) {
                    $root->acceptHistorical($stored->event);
                    $latest = $stored->event->payload();
                    $version = $latest['version_id'];
                    if (
                        isset($receipts[$version]) || $stored->operation?->value !== $version ||
                        $stored->context->origin !== 'command' || $stored->context->actor === null ||
                        $stored->context->correlation?->value !== $version || $stored->context->reason === null
                    ) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            if ($latest === null || $root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }

            $routing = [];
            $fields = ['published_version_id' => $root->versionId(), 'publication_position' => $root->playhead()];
            if ($root instanceof RequirementsPublication) {
                $root->assertScope($row['program_id'], $row['academic_year_id'], $row['specialization_id'] ?? null);
                $routing = $this->routing($row);
            } else {
                $fields['published_name'] = $latest['definition']['name'];
            }
            $plan = [$table => ['before' => $row, 'wanted' => $fields + $row]];
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = $repair->changed($plan);
            if ($apply && $changed) {
                $repair->apply($plan);
            }
            if (
                array_keys($this->identity($tables, $id)) !== [$table] ||
                (!$apply && $this->evidence->row($table, $id->value) !== $row) ||
                ($root instanceof RequirementsPublication && $this->routing($row) !== $routing) ||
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

    private function identity(array $tables, EntityId $id): array
    {
        $rows = [];
        foreach ($tables as $table) {
            $row = $this->evidence->row($table, $id->value);
            if ($row !== null) {
                $rows[$table] = $row;
            }
        }
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows;
    }

    private function routing(array $row): array
    {
        $parents = [
            'sis_programs' => ['id' => $row['program_id']],
            'sis_academic_years' => ['id' => $row['academic_year_id']],
        ];
        if (isset($row['specialization_id'])) {
            $parents['sis_program_specializations'] = [
                'id' => $row['specialization_id'], 'program_id' => $row['program_id'],
            ];
        }
        foreach ($parents as $table => $criteria) {
            if (count($this->sql->rows($table, $criteria, 2)) !== 1) {
                throw new CorruptHistoryException();
            }
        }
        return $parents;
    }
}
