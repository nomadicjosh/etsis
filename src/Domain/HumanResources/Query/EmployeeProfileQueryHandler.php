<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class EmployeeProfileQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(EmployeeProfileQuery|Query $query): array
    {
        /** @var EmployeeProfileQuery $query */
        return $this->service->employeeDetails($query->id);
    }
}
