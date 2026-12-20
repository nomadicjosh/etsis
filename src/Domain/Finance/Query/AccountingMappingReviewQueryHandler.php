<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class AccountingMappingReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(AccountingMappingReviewQuery|Query $query): array
    {
        /** @var AccountingMappingReviewQuery $query */
        return $this->ledger->reviewMapping(
            $query->currency,
            $query->timezone,
            $query->receivableCode,
            $query->receivableTitle,
            $query->charge,
            $query->payment,
            $query->refund,
            $query->sources,
            $query->methods,
            $query->reason,
        );
    }
}
