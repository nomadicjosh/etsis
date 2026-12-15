<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

use Domain\Shared\EventSourcing\HistoryInventory;
use Infrastructure\Persistence\OrderedRowInventory;
use Infrastructure\Persistence\SqlRecords;

/** Ordered streaming fingerprint. Fixed identifiers, keyset reads, no unbounded result or payload output. */
final readonly class SqlHistoryInventory implements HistoryInventory
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function __debugInfo(): array
    {
        return ['inventory' => '[private journal storage]'];
    }

    public function fingerprint(int $rowLimit): array
    {
        return (new OrderedRowInventory($this->sql))->fingerprint([
            'streams' => 'sis_history_streams',
            'events' => 'sis_history_events',
            'operations' => 'sis_history_operations',
        ], $rowLimit);
    }
}
