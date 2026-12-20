<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class ChangedFinancialReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ChangedFinancialReviewQuery|Query $query): array
    {
        /** @var ChangedFinancialReviewQuery $query */
        return $this->reviews->changed(
            $query->id,
            $query->operation,
            $query->version,
            $query->action,
            $query->note,
            $query->postings,
        );
    }
}
