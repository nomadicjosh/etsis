<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingOverviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingOverviewQuery|Query $query): array
    {
        /** @var AccountingOverviewQuery $query */
        return $this->ledger->overview($query->currency, $query->after);
    }
}
