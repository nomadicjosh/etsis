<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingFeeMappingReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingFeeMappingReviewQuery|Query $query): array
    {
        /** @var AccountingFeeMappingReviewQuery $query */
        return $this->ledger->reviewServiceFees($query->currency, $query->mapping, $query->reason);
    }
}
