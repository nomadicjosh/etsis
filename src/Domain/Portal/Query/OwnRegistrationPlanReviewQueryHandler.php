<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnRegistrationPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnRegistrationPlanReviewQuery|Query $query): array
    {
        /** @var OwnRegistrationPlanReviewQuery $query */
        return $this->campus->reviewRegistrationPlan($query->selection);
    }
}
