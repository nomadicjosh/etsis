<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class FinancialReviewChangeReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(FinancialReviewChangeReceiptQuery|Query $query): array
    {
        /** @var FinancialReviewChangeReceiptQuery $query */
        return $this->reviews->receipt(
            $query->id,
            $query->operation,
            $query->version,
            $query->action,
            $query->note,
            $query->postings,
        );
    }
}
