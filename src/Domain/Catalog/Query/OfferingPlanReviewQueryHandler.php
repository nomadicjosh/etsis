<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class OfferingPlanReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(OfferingPlanReviewQuery|Query $query): array
    {
        /** @var OfferingPlanReviewQuery $query */
        return $this->offerings->review($query->plan);
    }
}
