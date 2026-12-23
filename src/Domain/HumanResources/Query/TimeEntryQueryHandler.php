<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class TimeEntryQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(TimeEntryQuery|Query $query): array
    {
        /** @var TimeEntryQuery $query */
        return $this->service->entryDetails($query->id);
    }
}
