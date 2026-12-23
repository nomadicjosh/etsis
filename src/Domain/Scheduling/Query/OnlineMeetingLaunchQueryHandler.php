<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\OnlineMeetingJoin;

final readonly class OnlineMeetingLaunchQueryHandler implements QueryHandler
{
    public function __construct(private OnlineMeetingJoin $service)
    {
    }

    public function handle(OnlineMeetingLaunchQuery|Query $query): string
    {
        /** @var OnlineMeetingLaunchQuery $query */
        $m = $query;
        return $this->service->launch($m->term, $m->occurrence);
    }
}
