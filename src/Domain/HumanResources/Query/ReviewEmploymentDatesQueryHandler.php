<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\EmploymentDatesService;

final readonly class ReviewEmploymentDatesQueryHandler implements QueryHandler
{
    public function __construct(
        private EmploymentDatesService $service,
    ) {
    }

    public function handle(ReviewEmploymentDatesQuery|Query $query): array
    {
        /** @var ReviewEmploymentDatesQuery $query */
        return $this->service->review(
            $query->employee,
            $query->period,
            $query->version,
            $query->from,
            $query->through,
            $query->voided,
            $query->reason
        );
    }
}
