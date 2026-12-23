<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingConnections;

final readonly class OnlineMeetingConnectionsQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingConnections $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OnlineMeetingConnectionsQuery|Query $query): array
    {
        /** @var OnlineMeetingConnectionsQuery $query */
        $m = $query;
        return $this->service->listing();
    }
}
