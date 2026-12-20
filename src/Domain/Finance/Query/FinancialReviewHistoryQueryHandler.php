<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class FinancialReviewHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(FinancialReviewHistoryQuery|Query $query): array
    {
        /** @var FinancialReviewHistoryQuery $query */
        return $this->reviews->history($query->id, $query->after);
    }
}
