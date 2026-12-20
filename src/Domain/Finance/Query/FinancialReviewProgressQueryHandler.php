<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\FinancialReviewService;

final readonly class FinancialReviewProgressQueryHandler implements QueryHandler
{
    public function __construct(
        private FinancialReviewService $reviews,
    ) {
    }

    /** @return array<string,mixed>|null */
    public function handle(FinancialReviewProgressQuery|Query $query): ?array
    {
        /** @var FinancialReviewProgressQuery $query */
        return $this->reviews->progress($query->student, $query->hiatus);
    }
}
