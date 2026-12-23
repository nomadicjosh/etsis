<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PrimaryPositionService;

final readonly class PrimaryPositionQueryHandler implements QueryHandler
{
    public function __construct(
        private PrimaryPositionService $service,
    ) {
    }

    public function handle(PrimaryPositionQuery|Query $query): array
    {
        /** @var PrimaryPositionQuery $query */
        return $this->service->get($query->employee);
    }
}
