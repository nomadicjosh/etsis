<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ReviewEligibilityYearQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ReviewEligibilityYearQuery|Query $query): array
    {
        /** @var ReviewEligibilityYearQuery $q */
        $q = $query;
        return $this->service->reviewYear($q->student, $q->input, $q->reason);
    }
}
