<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class FinancialReviewAccountsQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(FinancialReviewAccountsQuery|Query $query): array
    {
        /** @var FinancialReviewAccountsQuery $query */
        return $this->reviews->accounts($query->id, $query->after);
    }
}
