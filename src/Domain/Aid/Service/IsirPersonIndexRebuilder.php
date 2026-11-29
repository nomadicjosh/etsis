<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;

/** Trusted operator repair of support rows from genuine verified history; never creates business events. */
final readonly class IsirPersonIndexRebuilder
{
    public function __construct(
        private IsirLedger $ledger,
        private AccessRepository $roles,
        private UnitOfWork $transactions
    ) {
    }

    public function rebuild(?EntityId $after = null): array
    {
        return $this->transactions->run(function () use ($after): array {
            $this->roles->lock();
            $rows = $this->ledger->records->page($after);
            $budget = IsirCoordination::budget();
            $count = 0;
            foreach (array_slice($rows, 0, 20) as $row) {
                $id = new EntityId($row['id']);
                $r = $this->ledger->load($id, $budget, false) ?? throw new CorruptHistoryException();
                $this->ledger->records->indexPeople($id, IsirLedger::people($r['history']));
                ++$count;
            }
            $budget->checkTime();
            return ['status' => count($rows) > 20 ? 'more' : 'complete', 'applications' => $count,
                'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
        });
    }
}
