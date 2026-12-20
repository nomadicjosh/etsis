<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingPeriodReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingPeriodReviewQuery|Query $query): array
    {
        /** @var AccountingPeriodReviewQuery $query */
        return $this->ledger->reviewPeriod(
            $query->currency,
            $query->label,
            $query->startsOn,
            $query->endsOn,
            $query->reason,
        );
    }
}
