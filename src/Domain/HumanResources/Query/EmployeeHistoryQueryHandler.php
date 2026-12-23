<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class EmployeeHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(EmployeeHistoryQuery|Query $query): array
    {
        /** @var EmployeeHistoryQuery $query */
        return $this->service->historyPage($query->id, $query->after, $query->through);
    }
}
