<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class FinancialReviewsQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(FinancialReviewsQuery|Query $query): array
    {
        /** @var FinancialReviewsQuery $query */
        return $this->reviews->page($query->status, $query->after);
    }
}
