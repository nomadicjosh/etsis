<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\RoomService;

final readonly class RoomTimetableQueryHandler implements QueryHandler
{
    public function __construct(private RoomService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RoomTimetableQuery|Query $query): array
    {
        /** @var RoomTimetableQuery $query */
        $m = $query;
        return $this->service->timetable($m->id, $m->date, $m->view);
    }
}
