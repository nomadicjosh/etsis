<?php

declare(strict_types=1);

namespace Domain\HumanResources\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\HumanResources\Service\PrimaryPositionService;

final readonly class PrimaryPositionHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private PrimaryPositionService $service,
    ) {
    }

    public function handle(PrimaryPositionHistoryQuery|Query $query): array
    {
        /** @var PrimaryPositionHistoryQuery $query */
        return $this->service->history($query->employee, $query->after, $query->through);
    }
}
