<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class TimesheetWeekQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(TimesheetWeekQuery|Query $query): array
    {
        /** @var TimesheetWeekQuery $query */
        return $this->service->week($query->id, $query->week);
    }
}
