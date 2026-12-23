<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\RoomService;
use Domain\Scheduling\TimeSlot;

final readonly class RoomAgendaQueryHandler implements QueryHandler
{
    public function __construct(private RoomService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RoomAgendaQuery|Query $query): array
    {
        /** @var RoomAgendaQuery $query */
        $m = $query;
        return $this->service->agenda($m->id, new TimeSlot($m->startsAt, $m->endsAt), $m->after);
    }
}
