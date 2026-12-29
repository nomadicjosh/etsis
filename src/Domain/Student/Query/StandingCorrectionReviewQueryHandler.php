<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingCorrectionReviewService;

final readonly class StandingCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private StandingCorrectionReviewService $reviews)
    {
    }

    public function handle(StandingCorrectionReviewQuery|Query $query): array
    {
        /** @var StandingCorrectionReviewQuery $query */
        return $this->reviews->view($query->review);
    }
}
