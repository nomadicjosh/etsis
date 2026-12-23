<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\TimesheetService;
use Domain\Scheduling\TimeSlot;

final readonly class SubmittedTimeQueryHandler implements QueryHandler
{
    public function __construct(
        private TimesheetService $service,
    ) {
    }

    public function handle(SubmittedTimeQuery|Query $query): array
    {
        /** @var SubmittedTimeQuery $query */
        $entry = $this->service->submitted(
            $query->employee,
            new TimeSlot($query->startsAt, $query->endsAt),
            $query->operation,
            $query->position,
            $query->positionVersion
        );
        return ['id' => $entry->id->value, 'status' => $entry->status];
    }
}
