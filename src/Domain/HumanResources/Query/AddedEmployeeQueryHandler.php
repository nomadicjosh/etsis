<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class AddedEmployeeQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(AddedEmployeeQuery|Query $query): array
    {
        /** @var AddedEmployeeQuery $query */
        $id = $this->service->addedEmployee($query->person, $query->jobTitle, $query->id);
        return ['id' => $id->value,
            'institutional_id' => $this->service->employeeProfile($id)->person->institutionalId->value];
    }
}
