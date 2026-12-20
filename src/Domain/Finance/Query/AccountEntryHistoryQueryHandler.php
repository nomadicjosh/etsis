<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\AccountEntryHistory;

final readonly class AccountEntryHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountEntryHistory $history,
    ) {
    }

    public function handle(AccountEntryHistoryQuery|Query $query): array
    {
        /** @var AccountEntryHistoryQuery $query */
        return $this->history->page($query->account, $query->operation, $query->after, $query->throughPosition);
    }
}
