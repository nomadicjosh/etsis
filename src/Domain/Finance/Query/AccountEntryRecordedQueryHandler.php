<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentAccountService;

final readonly class AccountEntryRecordedQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(AccountEntryRecordedQuery|Query $query): bool
    {
        /** @var AccountEntryRecordedQuery $query */
        return $this->accounts->entryRecorded($query->account, $query->operation);
    }
}
