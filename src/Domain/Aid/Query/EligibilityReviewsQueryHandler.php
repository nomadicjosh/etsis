<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityReviewsQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityReviewsQuery|Query $query): array
    {
        /** @var EligibilityReviewsQuery $q */
        $q = $query;
        return $this->service->index($q->student, $q->after, $q->mode);
    }
}
