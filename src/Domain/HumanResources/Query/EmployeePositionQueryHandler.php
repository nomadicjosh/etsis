<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PositionService;

final readonly class EmployeePositionQueryHandler implements QueryHandler
{
    public function __construct(
        private PositionService $service,
    ) {
    }

    public function handle(EmployeePositionQuery|Query $query): array
    {
        /** @var EmployeePositionQuery $query */
        return $this->service->get($query->employee, $query->id);
    }
}
