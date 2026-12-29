<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingCorrectionReviewService;

final readonly class StandingCorrectionReviewsQueryHandler implements QueryHandler
{
    public function __construct(private StandingCorrectionReviewService $reviews)
    {
    }

    public function handle(StandingCorrectionReviewsQuery|Query $query): array
    {
        /** @var StandingCorrectionReviewsQuery $query */
        return $this->reviews->page($query->status, $query->offset);
    }
}
