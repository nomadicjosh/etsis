<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BuildingService;

final readonly class BuildingQueryHandler implements QueryHandler
{
    public function __construct(private BuildingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BuildingQuery|Query $query): array
    {
        /** @var BuildingQuery $query */
        $m = $query;
        return $this->service->view($m->id);
    }
}
