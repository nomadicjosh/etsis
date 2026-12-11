<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Registration\DropPolicyPublication;
use Domain\Registration\ValueObject\DropPolicyPublicationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use JsonException;

final readonly class SqlDropPolicyRecovery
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

    public function run(EntityId $scope, bool $section, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($scope, $section, $apply, $window, $budget): string {
            if ($section && $apply) {
                $this->sql->lock('sis_sections', $scope->value, 'id');
            }
            $offering = $section
                ? ($this->evidence->row('sis_sections', $scope->value) ?? throw new CorruptHistoryException())
                : null;
            $termId = $offering['term_id'] ?? $scope->value;
            if ($apply) {
                $this->sql->lock('sis_terms', $termId, 'id');
            }
            $term = $this->evidence->row('sis_terms', $termId) ?? throw new CorruptHistoryException();
            $table = $section ? 'sis_section_drop_policies' : 'sis_term_drop_policies';
            $key = [$section ? 'section_id' : 'term_id' => $scope->value];
            $before = $this->row($table, $key);
            $stream = new StreamReference(
                new DropPolicyPublicationId($scope->value, $section),
                $section ? 'section_drop_policy' : 'term_drop_policy',
            );
            $head = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $scope->value,
            ], 1);
            if ($head === []) {
                if (($before['publication_id'] ?? null) !== null) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            $receipts = [];
            $root = DropPolicyPublication::root($stream->aggregateId);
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
                    if (
                        $stored->operation?->value !== $payload['publication_id'] ||
                        $stored->context->correlation?->value !== $payload['publication_id'] ||
                        $stored->context->origin !== 'command' || $stored->context->reason === null ||
                        $stored->context->actor === null || $stored->context->effectiveAt === null ||
                        $payload['definition']['term_id'] !== $termId
                    ) {
                        throw new CorruptHistoryException();
                    }
                    SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
                }
                $cursor = $page->nextCursor;
            } while ($cursor !== null);
            $current = $root->current() ?? throw new CorruptHistoryException();
            if ($root->playhead() !== (int) $anchor['version']) {
                throw new CorruptHistoryException();
            }
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $definition = $current['definition'];
            $wanted = [
                'version' => $current['version'], 'publication_id' => $current['publication_id'],
                'windows' => json_encode($definition['windows'], JSON_THROW_ON_ERROR),
                'calendar_snapshot' => json_encode(
                    array_diff_key($definition, ['windows' => true]),
                    JSON_THROW_ON_ERROR,
                ),
            ];
            $changed = !$this->matches($before, $wanted);
            if ($this->row($table, $key) !== $before) {
                throw new ConcurrentModificationException();
            }
            $id = $before['id'] ?? null;
            if ($apply && $changed) {
                if ($before === null) {
                    $id = EntityId::generate()->value;
                    $this->sql->insert($table, ['id' => $id] + $key + $wanted);
                } elseif ($this->sql->update($table, $wanted, ['id' => $id] + $key) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->row($table, $key);
            $stable = $apply ? $this->matches($after, $wanted) && $after['id'] === $id : $before === $after;
            if (
                !$stable ||
                ($section && $this->evidence->row('sis_sections', $scope->value) !== $offering) ||
                $this->evidence->row('sis_terms', $termId) !== $term ||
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

    private function matches(?array $row, array $wanted): bool
    {
        if (
            $row === null || $row['publication_id'] !== $wanted['publication_id'] ||
            (string) $row['version'] !== (string) $wanted['version']
        ) {
            return false;
        }
        foreach (['windows', 'calendar_snapshot'] as $key) {
            try {
                $actual = json_decode($row[$key] ?? 'null', true, 16, JSON_THROW_ON_ERROR);
                $expected = json_decode($wanted[$key], true, 16, JSON_THROW_ON_ERROR);
                if (
                    !is_array($actual) ||
                    ProtectedEventCodec::canonical($actual) !== ProtectedEventCodec::canonical($expected)
                ) {
                    return false;
                }
            } catch (JsonException) {
                return false;
            }
        }
        return true;
    }

    private function row(string $table, array $key): ?array
    {
        $rows = $this->sql->rows($table, $key, 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }
}
