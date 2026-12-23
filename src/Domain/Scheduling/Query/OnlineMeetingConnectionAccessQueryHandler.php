<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingConnections;

final readonly class OnlineMeetingConnectionAccessQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingConnections $service)
    {
    }

    public function handle(OnlineMeetingConnectionAccessQuery|Query $query): null
    {
        /** @var OnlineMeetingConnectionAccessQuery $query */
        $m = $query;
        $this->service->authorize();
        return null;
    }
}
