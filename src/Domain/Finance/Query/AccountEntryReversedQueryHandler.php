<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentAccountService;

final readonly class AccountEntryReversedQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(AccountEntryReversedQuery|Query $query): bool
    {
        /** @var AccountEntryReversedQuery $query */
        return $this->accounts->entryReversed($query->account, $query->operation);
    }
}
