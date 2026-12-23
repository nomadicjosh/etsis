<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingHosts;

final readonly class OnlineMeetingHostsQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingHosts $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OnlineMeetingHostsQuery|Query $query): array
    {
        /** @var OnlineMeetingHostsQuery $query */
        $m = $query;
        return $this->service->view($m->person);
    }
}
