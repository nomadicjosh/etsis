<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PrimaryPositionService;

final readonly class ReviewPrimaryPositionQueryHandler implements QueryHandler
{
    public function __construct(
        private PrimaryPositionService $service,
    ) {
    }

    public function handle(ReviewPrimaryPositionQuery|Query $query): array
    {
        /** @var ReviewPrimaryPositionQuery $query */
        return $this->service->review(
            $query->employee,
            $query->operation,
            $query->version,
            $query->position,
            $query->positionVersion,
            $query->reason
        );
    }
}
