<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;
use Domain\Scheduling\TimeSlot;

final readonly class WorkPositionsQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(WorkPositionsQuery|Query $query): array
    {
        /** @var WorkPositionsQuery $query */
        return $this->service->workPositions($query->employee, new TimeSlot($query->startsAt, $query->endsAt));
    }
}
