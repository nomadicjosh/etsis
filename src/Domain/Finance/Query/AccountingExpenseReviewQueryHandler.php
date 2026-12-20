<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingExpenseReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingExpenseReviewQuery|Query $query): array
    {
        /** @var AccountingExpenseReviewQuery $query */
        return $this->ledger->reviewExpense(
            $query->currency,
            $query->amountMinor,
            $query->asset,
            $query->reference,
            $query->postedOn,
            $query->reason,
        );
    }
}
