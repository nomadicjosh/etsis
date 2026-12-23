<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;

final readonly class TimeEntriesQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(TimeEntriesQuery|Query $query): array
    {
        /** @var TimeEntriesQuery $query */
        return $this->service->entries($query->id, $query->after);
    }
}
