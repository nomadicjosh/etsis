<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\EmploymentDatesService;

final readonly class EmploymentDatesQueryHandler implements QueryHandler
{
    public function __construct(
        private EmploymentDatesService $service,
    ) {
    }

    public function handle(EmploymentDatesQuery|Query $query): array
    {
        /** @var EmploymentDatesQuery $query */
        return $this->service->get($query->employee);
    }
}
