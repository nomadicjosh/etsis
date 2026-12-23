<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PrimaryPositionSchedulingService;

final readonly class ReviewPrimaryPositionScheduleQueryHandler implements QueryHandler
{
    public function __construct(
        private PrimaryPositionSchedulingService $service,
    ) {
    }

    public function handle(ReviewPrimaryPositionScheduleQuery|Query $query): array
    {
        /** @var ReviewPrimaryPositionScheduleQuery $query */
        return $this->service->review(
            $query->employee,
            $query->operation,
            $query->version,
            $query->action,
            $query->position,
            $query->positionVersion,
            $query->effectiveOn,
            $query->reason
        );
    }
}
