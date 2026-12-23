<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\OpeningPositionService;

final readonly class ReviewOpeningTotalsQueryHandler implements QueryHandler
{
    public function __construct(
        private OpeningPositionService $service,
    ) {
    }

    public function handle(ReviewOpeningTotalsQuery|Query $query): array
    {
        /** @var ReviewOpeningTotalsQuery $query */
        return $this->service->reviewTotals(
            $query->currency,
            $query->expectedDebits,
            $query->expectedCredits,
            $query->reference,
            $query->sourceReviewed,
            $query->reason
        );
    }
}
