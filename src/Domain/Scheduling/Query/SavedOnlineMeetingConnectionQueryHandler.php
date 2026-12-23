<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingConnections;

final readonly class SavedOnlineMeetingConnectionQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingConnections $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SavedOnlineMeetingConnectionQuery|Query $query): array
    {
        /** @var SavedOnlineMeetingConnectionQuery $query */
        $m = $query;
        return $this->service->saved($m->operation);
    }
}
