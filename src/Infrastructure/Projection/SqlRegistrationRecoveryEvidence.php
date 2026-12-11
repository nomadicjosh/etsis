<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\EventSourcing\HistoryVerificationStage;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\SqlStreamPositionBoundary;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRegistrationRecoveryEvidence
{
    public function __construct(private SqlRecords $sql, private HistoricalEventStore $history)
    {
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    public static function registerReceipt(array &$receipts, StoredEvent $event, string $stream): void
    {
        $id = $event->operation?->value ?? throw new CorruptHistoryException();
        $receipts[$id] ??= ['stream' => $stream, 'count' => 0];
        if ($receipts[$id]['stream'] !== $stream) {
            throw new CorruptHistoryException();
        }
        ++$receipts[$id]['count'];
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    public function verifyReceipts(array $receipts, HistoryReadBudget $budget): array
    {
        try {
            $stamp = $this->receiptStamp($receipts, $budget);
            foreach ($receipts as $id => $receipt) {
                $budget->checkTime();
                if ($this->history->verifyOperation(new EntityId($id)) !== $receipt['count']) {
                    throw new CorruptHistoryException();
                }
            }
            if ($stamp !== $this->receiptStamp($receipts, $budget)) {
                throw new ConcurrentModificationException('The receipt evidence changed.');
            }
            return $stamp;
        } catch (CorruptHistoryException $failure) {
            throw new HistoryVerificationFailedException(
                kind: $failure->kind,
                stage: HistoryVerificationStage::OperationReceipt,
            );
        }
    }

    /** @param array<string, array{stream: string, count: int}> $receipts */
    public function receiptStamp(array $receipts, HistoryReadBudget $budget): array
    {
        $stamp = [];
        foreach ($receipts as $id => $receipt) {
            $budget->checkTime();
            $row = $this->row('sis_history_operations', $id);
            if (($row['stream_id'] ?? null) !== $receipt['stream']) {
                throw new CorruptHistoryException();
            }
            $stamp[$id] = hash('sha256', $row['sealed_receipt']);
        }
        return $stamp;
    }

    public function anchor(StreamReference $stream): array
    {
        $rows = $this->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type, 'aggregate_id' => (string) $stream->aggregateId,
        ], 2);
        if (count($rows) !== 1 || $this->history->latest($stream)?->hash !== $rows[0]['head_hash']) {
            throw new CorruptHistoryException();
        }
        SqlStreamPositionBoundary::assertCommitted($this->sql, new EntityId($rows[0]['id']));
        return $rows[0];
    }

    public function row(string $table, string $id): ?array
    {
        $rows = $this->sql->rows($table, ['id' => $id], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }
}
