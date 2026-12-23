<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\RoomService;

final readonly class RoomQueryHandler implements QueryHandler
{
    public function __construct(private RoomService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RoomQuery|Query $query): array
    {
        /** @var RoomQuery $query */
        $m = $query;
        return $this->service->view($m->id);
    }
}
