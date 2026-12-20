<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingReconciliationQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingReconciliationQuery|Query $query): array
    {
        /** @var AccountingReconciliationQuery $query */
        return $this->ledger->reconcile($query->period, $query->continuation);
    }
}
