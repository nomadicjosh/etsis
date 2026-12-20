<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\LedgerService;

final readonly class JournalReversedQueryHandler implements QueryHandler
{
    public function __construct(
        private LedgerService $ledger,
    ) {
    }

    public function handle(JournalReversedQuery|Query $query): bool
    {
        /** @var JournalReversedQuery $query */
        return $this->ledger->journalReversed($query->journal);
    }
}
