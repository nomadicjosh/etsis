<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class OfferingPlanQueryHandler implements QueryHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(OfferingPlanQuery|Query $query): array
    {
        /** @var OfferingPlanQuery $query */
        return $this->offerings->saved($query->operation);
    }
}
