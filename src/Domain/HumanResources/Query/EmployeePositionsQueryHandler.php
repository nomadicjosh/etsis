<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PositionService;

final readonly class EmployeePositionsQueryHandler implements QueryHandler
{
    public function __construct(
        private PositionService $service,
    ) {
    }

    public function handle(EmployeePositionsQuery|Query $query): array
    {
        /** @var EmployeePositionsQuery $query */
        return $this->service->page($query->employee, $query->after);
    }
}
