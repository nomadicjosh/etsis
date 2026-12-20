<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingClosingReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingClosingReviewQuery|Query $query): array
    {
        /** @var AccountingClosingReviewQuery $query */
        return $this->ledger->reviewClosing($query->period, $query->reopen, $query->reconciliation, $query->reason);
    }
}
